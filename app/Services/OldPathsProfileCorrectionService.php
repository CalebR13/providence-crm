<?php

namespace App\Services;

use App\Exceptions\ProfileRevisionConflictException;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\IntegrationCredential;
use App\Models\OldPathsProfileCorrectionProposal;
use App\Models\OldPathsProfileCorrectionReceipt;
use App\Models\OldPathsRegistrationReceipt;
use App\Models\Person;
use App\Models\User;
use App\Support\PhoneNumber;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OldPathsProfileCorrectionService
{
    private const ROOT_KEYS = ['schema', 'message_id', 'aggregate_id', 'aggregate_revision', 'occurred_at', 'old_paths_event_id', 'integrated_occurrence_id', 'type', 'data'];

    private const DATA_KEYS = ['bridge_person_id', 'observed_profile_revision', 'source_record_id', 'actor', 'changes', 'reason'];

    public function __construct(private readonly ProfileMutationService $profiles) {}

    public function validate(array $payload): array
    {
        $errors = [];
        $this->exactKeys($payload, self::ROOT_KEYS, 'message', $errors);
        if (($payload['schema'] ?? null) !== 'old-paths-bridge.profile-correction.v1') {
            $errors[] = 'schema must be old-paths-bridge.profile-correction.v1.';
        }
        if (($payload['type'] ?? null) !== 'profile-correction.proposed') {
            $errors[] = 'type must be profile-correction.proposed.';
        }
        foreach (['message_id', 'aggregate_id', 'old_paths_event_id', 'integrated_occurrence_id'] as $field) {
            if (! $this->isUuid($payload[$field] ?? null)) {
                $errors[] = "{$field} must be a lowercase UUID.";
            }
        }
        if (! is_int($payload['aggregate_revision'] ?? null) || $payload['aggregate_revision'] < 1) {
            $errors[] = 'aggregate_revision must be a positive integer.';
        }
        if (! $this->isUtc($payload['occurred_at'] ?? null)) {
            $errors[] = 'occurred_at must be an RFC 3339 UTC timestamp.';
        }

        $data = $payload['data'] ?? null;
        if (! is_array($data) || array_is_list($data)) {
            return [...$errors, 'data must be an object.'];
        }
        $this->exactKeys($data, self::DATA_KEYS, 'data', $errors);
        foreach (['bridge_person_id', 'source_record_id'] as $field) {
            if (! $this->isUuid($data[$field] ?? null)) {
                $errors[] = "data.{$field} must be a lowercase UUID.";
            }
        }
        if (! is_int($data['observed_profile_revision'] ?? null) || $data['observed_profile_revision'] < 1) {
            $errors[] = 'data.observed_profile_revision must be a positive integer.';
        }
        $actor = $data['actor'] ?? null;
        if (! is_array($actor) || array_is_list($actor)) {
            $errors[] = 'data.actor must be an object.';
        } else {
            $this->exactKeys($actor, ['type', 'reference_id'], 'data.actor', $errors);
            if (! in_array($actor['type'] ?? null, ['staff', 'guest_capability'], true)) {
                $errors[] = 'data.actor.type must be staff or guest_capability.';
            }
            if (! $this->isUuid($actor['reference_id'] ?? null)) {
                $errors[] = 'data.actor.reference_id must be a lowercase UUID.';
            }
        }
        $change = $data['changes'] ?? null;
        if (! is_array($change) || array_is_list($change)) {
            $errors[] = 'data.changes must be an object.';
        } else {
            $this->exactKeys($change, ['field', 'from', 'to'], 'data.changes', $errors);
            $field = $change['field'] ?? null;
            if (! in_array($field, ProfileMutationService::FIELDS, true)) {
                $errors[] = 'data.changes.field is not allowed.';
            } else {
                $this->validateValue($field, $change['from'] ?? null, 'from', true, $errors);
                $this->validateValue($field, $change['to'] ?? null, 'to', false, $errors);
                if ($this->profiles->normalize($field, $change['from'] ?? null) === $this->profiles->normalize($field, $change['to'] ?? null)) {
                    $errors[] = 'data.changes must describe a semantic value change.';
                }
            }
        }
        $reason = is_string($data['reason'] ?? null) ? $this->sanitizeReason($data['reason']) : null;
        if ($reason === null || $reason === '' || mb_strlen($reason) > 500) {
            $errors[] = 'data.reason must be sanitized plain text of 1 through 500 characters.';
        }

        return array_values(array_unique($errors));
    }

    public function validationDetailCode(array $payload): ?string
    {
        $field = $payload['data']['changes']['field'] ?? null;

        return is_string($field) && ! in_array($field, ProfileMutationService::FIELDS, true)
            ? 'forbidden_field'
            : null;
    }

    public function process(array $payload, IntegrationCredential $credential, string $requestId): array
    {
        $payload = $this->normalizedPayload($payload);
        $canonical = OldPathsRegistrationProjectionService::canonicalJson($payload);
        $digest = hash('sha256', $canonical);
        $proposalDigest = hash('sha256', OldPathsRegistrationProjectionService::canonicalJson($this->proposalIdentity($payload)));

        return DB::transaction(function () use ($payload, $credential, $requestId, $canonical, $digest, $proposalDigest): array {
            $existing = OldPathsProfileCorrectionReceipt::query()->where('message_id', $payload['message_id'])->lockForUpdate()->first();
            if (! $existing && OldPathsRegistrationReceipt::query()->where('message_id', $payload['message_id'])->exists()) {
                return ['status' => 409, 'error' => 'message_conflict', 'data' => []];
            }
            if ($existing && ! hash_equals($existing->body_digest, $digest)) {
                return ['status' => 409, 'error' => 'message_conflict', 'data' => ['highest_applied_revision' => $existing->highest_applied_revision]];
            }
            if ($existing?->proposal_public_uuid) {
                return ['status' => 200, 'data' => $this->receiptData($existing, 'duplicate')];
            }

            $highest = OldPathsProfileCorrectionProposal::query()->where('aggregate_id', $payload['aggregate_id'])->max('aggregate_revision');
            $base = compact('canonical', 'digest', 'credential', 'requestId', 'existing');
            $occurrence = EventYear::query()->where('public_uuid', $payload['integrated_occurrence_id'])->where('old_paths_exposed', true)->first();
            if (! $occurrence) {
                return $this->failure($payload, $base, 'occurrence_required', 409, $highest, ['integrated_occurrence_id' => $payload['integrated_occurrence_id']]);
            }
            $person = Person::query()->where('public_uuid', $payload['data']['bridge_person_id'])->first();
            if (! $person || ! EventSpeaker::query()->where('event_year_id', $occurrence->id)->where('person_id', $person->id)->where('status', 'confirmed')->exists()) {
                return $this->failure($payload, $base, 'validation_failed', 422, $highest, [
                    'detail_code' => 'unknown_person',
                    'integrated_occurrence_id' => $payload['integrated_occurrence_id'],
                    'bridge_person_id' => $payload['data']['bridge_person_id'],
                ], 'unknown_person');
            }
            if ($highest !== null && $payload['aggregate_revision'] < $highest) {
                return $this->failure($payload, $base, 'stale_revision', 409, $highest);
            }
            if ($highest !== null && $payload['aggregate_revision'] === $highest) {
                $same = OldPathsProfileCorrectionProposal::query()->where('aggregate_id', $payload['aggregate_id'])->where('aggregate_revision', $highest)->firstOrFail();
                if (! hash_equals($same->proposal_digest, $proposalDigest)) {
                    return $this->failure($payload, $base, 'revision_conflict', 409, $highest);
                }
                $receipt = $this->receipt($payload, $base, 'duplicate', 200, $highest, $same->public_uuid);

                return ['status' => 200, 'data' => $this->receiptData($receipt)];
            }

            $receipt = $this->receipt($payload, $base, 'review_required', 202, $payload['aggregate_revision']);
            $change = $payload['data']['changes'];
            $proposalId = (string) Str::uuid();
            OldPathsProfileCorrectionProposal::query()->create([
                'public_uuid' => $proposalId,
                'receipt_id' => $receipt->id,
                'aggregate_id' => $payload['aggregate_id'],
                'aggregate_revision' => $payload['aggregate_revision'],
                'proposal_digest' => $proposalDigest,
                'event_year_id' => $occurrence->id,
                'occurrence_public_uuid' => $occurrence->public_uuid,
                'person_id' => $person->id,
                'person_public_uuid' => $person->public_uuid,
                'observed_profile_revision' => $payload['data']['observed_profile_revision'],
                'source_record_id' => $payload['data']['source_record_id'],
                'actor_type' => $payload['data']['actor']['type'],
                'actor_reference_id' => $payload['data']['actor']['reference_id'],
                'field' => $change['field'],
                'from_value' => $this->profiles->normalize($change['field'], $change['from']),
                'to_value' => $this->profiles->normalize($change['field'], $change['to']),
                'reason' => $payload['data']['reason'],
                'status' => 'pending',
            ]);
            DB::table('old_paths_profile_correction_receipts')->where('id', $receipt->id)->update(['proposal_public_uuid' => $proposalId]);
            $receipt->refresh();

            return ['status' => 202, 'data' => $this->receiptData($receipt)];
        }, 3);
    }

    public function review(OldPathsProfileCorrectionProposal $proposal, User $reviewer, string $decision, string $reason): void
    {
        DB::transaction(function () use ($proposal, $reviewer, $decision, $reason): void {
            $proposal = OldPathsProfileCorrectionProposal::query()->lockForUpdate()->findOrFail($proposal->id);
            if ($proposal->status !== 'pending') {
                throw new ProfileRevisionConflictException('already_reviewed', 'This proposal has already been reviewed.');
            }
            $person = Person::query()->with('guestSpeakerProfile')->lockForUpdate()->findOrFail($proposal->person_id);
            $prior = null;
            $current = (int) $person->profile_revision;
            $resulting = null;
            if ($decision === 'accepted') {
                if ($current !== $proposal->observed_profile_revision || $this->profiles->current($person, $proposal->field) !== $proposal->from_value) {
                    throw new ProfileRevisionConflictException('profile_revision_conflict', 'The profile revision or current field value changed. No mutation was applied.');
                }
                $prior = $current;
                $resulting = $this->profiles->apply($person, $proposal->field, $proposal->to_value);
            }
            $reviewedAt = now();
            DB::table('old_paths_profile_correction_review_actions')->insert([
                'public_uuid' => (string) Str::uuid(),
                'proposal_id' => $proposal->id,
                'reviewer_id' => $reviewer->id,
                'reviewer_public_uuid' => $reviewer->public_uuid,
                'decision' => $decision,
                'field' => $proposal->field,
                'reason' => $this->sanitizeReason($reason),
                'prior_profile_revision' => $prior,
                'current_profile_revision' => $current,
                'resulting_profile_revision' => $resulting,
                'reviewed_at' => $reviewedAt,
                'created_at' => $reviewedAt,
            ]);
            $proposal->update(['status' => $decision, 'reviewed_at' => $reviewedAt]);
        }, 3);
    }

    public function outcome(OldPathsProfileCorrectionProposal $proposal, ?string $result = null, ?OldPathsProfileCorrectionReceipt $receipt = null): array
    {
        $proposal->loadMissing(['reviewAction', 'receipt', 'person']);
        $receipt ??= $proposal->receipt;
        $action = $proposal->reviewAction;
        $current = $action?->current_profile_revision ?? $proposal->person?->profile_revision ?? $proposal->observed_profile_revision;

        return [
            'result' => $result ?? ($proposal->status === 'pending' ? 'review_required' : $proposal->status),
            'proposal_id' => $proposal->public_uuid,
            'message_id' => $receipt->message_id,
            'source_record_id' => $proposal->source_record_id,
            'bridge_person_id' => $proposal->person_public_uuid,
            'integrated_occurrence_id' => $proposal->occurrence_public_uuid,
            'aggregate_revision' => $proposal->aggregate_revision,
            'field' => $proposal->field,
            'observed_profile_revision' => $proposal->observed_profile_revision,
            'current_profile_revision' => $current,
            'prior_profile_revision' => $action?->prior_profile_revision,
            'resulting_profile_revision' => $action?->resulting_profile_revision,
            'status' => $proposal->status,
            'field_decision' => $action?->decision,
            'reviewed_at' => $proposal->reviewed_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'reviewer_id' => $action?->reviewer_public_uuid,
            'review_reason' => $action?->reason,
        ];
    }

    private function receipt(array $payload, array $base, string $result, int $status, ?int $highest, ?string $proposalId = null, ?string $failure = null, ?array $evidence = null): OldPathsProfileCorrectionReceipt
    {
        $values = [
            'public_uuid' => (string) Str::uuid(), 'message_id' => $payload['message_id'], 'canonical_body' => $base['canonical'],
            'body_digest' => $base['digest'], 'aggregate_id' => $payload['aggregate_id'], 'aggregate_revision' => $payload['aggregate_revision'],
            'occurrence_public_uuid' => $payload['integrated_occurrence_id'], 'person_public_uuid' => $payload['data']['bridge_person_id'],
            'proposal_public_uuid' => $proposalId, 'processing_result' => $result, 'response_status' => $status,
            'highest_applied_revision' => $highest, 'failure_code' => $failure, 'failure_evidence' => $evidence,
            'first_request_id' => $base['requestId'], 'integration_credential_id' => $base['credential']->id,
        ];
        $receipt = $base['existing'];
        if ($receipt) {
            DB::table('old_paths_profile_correction_receipts')->where('id', $receipt->id)->update(collect($values)->except(['public_uuid', 'message_id', 'canonical_body', 'body_digest', 'aggregate_id', 'aggregate_revision', 'occurrence_public_uuid', 'person_public_uuid', 'first_request_id', 'integration_credential_id'])->map(fn ($value, $key) => $key === 'failure_evidence' && $value !== null ? json_encode($value, JSON_THROW_ON_ERROR) : $value)->all());
            $receipt->refresh();
        } else {
            $receipt = OldPathsProfileCorrectionReceipt::query()->create($values);
        }
        $receipt->attempts()->create([
            'integration_credential_id' => $base['credential']->id, 'request_id' => $base['requestId'], 'processing_result' => $result,
            'response_status' => $status, 'highest_applied_revision' => $highest, 'failure_code' => $failure, 'failure_evidence' => $evidence,
        ]);

        return $receipt;
    }

    private function failure(array $payload, array $base, string $code, int $status, ?int $highest, ?array $evidence = null, ?string $failureCode = null): array
    {
        $receipt = $this->receipt($payload, $base, $code, $status, $highest, null, $failureCode ?? $code, $evidence);

        $data = $this->receiptData($receipt);
        if (isset($evidence['detail_code'])) {
            $data['detail_code'] = $evidence['detail_code'];
        }

        return ['status' => $status, 'error' => $code, 'data' => $data];
    }

    private function receiptData(OldPathsProfileCorrectionReceipt $receipt, ?string $result = null): array
    {
        if ($receipt->proposal_public_uuid) {
            $proposal = OldPathsProfileCorrectionProposal::query()->where('public_uuid', $receipt->proposal_public_uuid)->firstOrFail();

            return ['receipt_id' => $receipt->public_uuid] + $this->outcome($proposal, $result ?? $receipt->processing_result, $receipt);
        }

        return array_filter([
            'receipt_id' => $receipt->public_uuid,
            'message_id' => $receipt->message_id,
            'aggregate_revision' => $receipt->aggregate_revision,
            'highest_applied_revision' => $receipt->highest_applied_revision,
            'failure_code' => $receipt->failure_code,
            'failure_evidence' => $receipt->failure_evidence,
        ], fn (mixed $value): bool => $value !== null);
    }

    private function proposalIdentity(array $payload): array
    {
        return collect($payload)->except(['message_id', 'occurred_at'])->all();
    }

    private function validateValue(string $field, mixed $value, string $side, bool $nullable, array &$errors): void
    {
        if ($value === null) {
            return;
        }
        $normalized = is_string($value) ? $this->profiles->normalize($field, $value) : null;
        $max = $field === 'biography' ? 10000 : 255;
        if (! is_string($value) || mb_strlen((string) $normalized) > $max || (in_array($field, ['first_name', 'last_name'], true) && $normalized === '')) {
            $errors[] = "data.changes.{$side} is invalid for {$field}.";
        } elseif ($field === 'email' && filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = "data.changes.{$side} must be a valid email address.";
        } elseif ($field === 'phone' && PhoneNumber::comparisonKey($normalized) === null) {
            $errors[] = "data.changes.{$side} must be a valid phone value.";
        }
    }

    private function exactKeys(array $value, array $allowed, string $path, array &$errors): void
    {
        if ($unknown = array_diff(array_keys($value), $allowed)) {
            $errors[] = $path.' contains unknown fields: '.implode(', ', $unknown).'.';
        }
        if ($missing = array_diff($allowed, array_keys($value))) {
            $errors[] = $path.' is missing required fields: '.implode(', ', $missing).'.';
        }
    }

    private function isUuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $value) === 1;
    }

    private function isUtc(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z$/', $value) !== 1) {
            return false;
        }
        try {
            return (new DateTimeImmutable($value))->getOffset() === 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private function sanitizeReason(string $reason): string
    {
        return trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', strip_tags($reason)) ?? '');
    }

    private function normalizedPayload(array $payload): array
    {
        $field = $payload['data']['changes']['field'];
        $payload['data']['changes']['from'] = $this->profiles->normalize($field, $payload['data']['changes']['from']);
        $payload['data']['changes']['to'] = $this->profiles->normalize($field, $payload['data']['changes']['to']);
        $payload['data']['reason'] = $this->sanitizeReason($payload['data']['reason']);

        return $payload;
    }
}

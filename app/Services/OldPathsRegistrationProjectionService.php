<?php

namespace App\Services;

use App\Models\EventYear;
use App\Models\IntegrationCredential;
use App\Models\OldPathsProfileCorrectionReceipt;
use App\Models\OldPathsRegistrationProjection;
use App\Models\OldPathsRegistrationProjectionHistory;
use App\Models\OldPathsRegistrationReceipt;
use App\Models\Person;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OldPathsRegistrationProjectionService
{
    private const ROOT_KEYS = ['schema', 'message_id', 'aggregate_id', 'aggregate_revision', 'occurred_at', 'old_paths_event_id', 'integrated_occurrence_id', 'type', 'data'];

    private const DATA_KEYS = ['status', 'counts', 'linked_members'];

    private const COUNT_KEYS = ['adult_total', 'men', 'ladies', 'unspecified_adults', 'teens', 'children', 'nursery', 'unknown_age', 'attending_total', 'member_total'];

    private const MEMBER_KEYS = ['member_id', 'bridge_person_id', 'roles'];

    private const ROLES = ['delegate', 'featured_guest'];

    public function validate(array $payload): array
    {
        $errors = [];
        $this->exactKeys($payload, self::ROOT_KEYS, 'message', $errors);

        if (($payload['schema'] ?? null) !== 'old-paths-bridge.registration.v1') {
            $errors[] = 'schema must be old-paths-bridge.registration.v1.';
        }
        if (($payload['type'] ?? null) !== 'registration.projected') {
            $errors[] = 'type must be registration.projected.';
        }
        foreach (['message_id', 'aggregate_id', 'old_paths_event_id', 'integrated_occurrence_id'] as $field) {
            if (! $this->isLowercaseUuid($payload[$field] ?? null)) {
                $errors[] = "{$field} must be a lowercase UUID.";
            }
        }
        if (! is_int($payload['aggregate_revision'] ?? null) || $payload['aggregate_revision'] < 1) {
            $errors[] = 'aggregate_revision must be a positive integer.';
        }
        if (! $this->isUtcRfc3339($payload['occurred_at'] ?? null)) {
            $errors[] = 'occurred_at must be an RFC 3339 UTC timestamp.';
        }

        $data = $payload['data'] ?? null;
        if (! is_array($data) || array_is_list($data)) {
            $errors[] = 'data must be an object.';

            return $errors;
        }
        $this->exactKeys($data, self::DATA_KEYS, 'data', $errors);
        if (! in_array($data['status'] ?? null, ['active', 'cancelled'], true)) {
            $errors[] = 'data.status must be active or cancelled.';
        }

        $counts = $data['counts'] ?? null;
        if (! is_array($counts) || array_is_list($counts)) {
            $errors[] = 'data.counts must be an object.';
        } else {
            $this->exactKeys($counts, self::COUNT_KEYS, 'data.counts', $errors);
            foreach (self::COUNT_KEYS as $key) {
                if (! is_int($counts[$key] ?? null) || $counts[$key] < 0) {
                    $errors[] = "data.counts.{$key} must be a non-negative integer.";
                }
            }
            if ($this->validCounts($counts)) {
                if ($counts['adult_total'] !== $counts['men'] + $counts['ladies'] + $counts['unspecified_adults']) {
                    $errors[] = 'adult_total must equal men plus ladies plus unspecified_adults.';
                }
                if ($counts['attending_total'] !== $counts['adult_total'] + $counts['teens'] + $counts['children'] + $counts['nursery'] + $counts['unknown_age']) {
                    $errors[] = 'attending_total must equal all demographic attendance buckets.';
                }
                if ($counts['member_total'] > $counts['attending_total']) {
                    $errors[] = 'member_total cannot exceed attending_total.';
                }
            }
        }

        $members = $data['linked_members'] ?? null;
        if (! is_array($members) || ! array_is_list($members)) {
            $errors[] = 'data.linked_members must be an array.';
        } else {
            if (is_array($counts) && isset($counts['member_total']) && is_int($counts['member_total']) && count($members) > $counts['member_total']) {
                $errors[] = 'linked_members cannot contain more rows than member_total.';
            }
            $memberIds = [];
            $personIds = [];
            foreach ($members as $index => $member) {
                if (! is_array($member) || array_is_list($member)) {
                    $errors[] = "data.linked_members.{$index} must be an object.";

                    continue;
                }
                $this->exactKeys($member, self::MEMBER_KEYS, "data.linked_members.{$index}", $errors);
                foreach (['member_id', 'bridge_person_id'] as $field) {
                    if (! $this->isLowercaseUuid($member[$field] ?? null)) {
                        $errors[] = "data.linked_members.{$index}.{$field} must be a lowercase UUID.";
                    }
                }
                if (isset($member['member_id']) && in_array($member['member_id'], $memberIds, true)) {
                    $errors[] = 'linked member_id values must be unique.';
                }
                if (isset($member['bridge_person_id']) && in_array($member['bridge_person_id'], $personIds, true)) {
                    $errors[] = 'linked bridge_person_id values must be unique.';
                }
                $memberIds[] = $member['member_id'] ?? null;
                $personIds[] = $member['bridge_person_id'] ?? null;

                $roles = $member['roles'] ?? null;
                if (! is_array($roles) || ! array_is_list($roles) || $roles === []
                    || collect($roles)->contains(fn (mixed $role): bool => ! is_string($role))
                    || count($roles) !== count(array_unique($roles, SORT_STRING))
                    || $roles !== collect($roles)->sort()->values()->all()
                    || array_diff($roles, self::ROLES) !== []) {
                    $errors[] = "data.linked_members.{$index}.roles must be a sorted, unique, non-empty list of allowed roles.";
                }
            }
        }

        return array_values(array_unique($errors));
    }

    public function process(array $payload, IntegrationCredential $credential, string $requestId): array
    {
        $canonicalBody = self::canonicalJson($payload);
        $bodyDigest = hash('sha256', $canonicalBody);
        $projection = $this->projection($payload);
        $projectionDigest = hash('sha256', self::canonicalJson($projection));

        return DB::transaction(function () use ($payload, $credential, $requestId, $canonicalBody, $bodyDigest, $projection, $projectionDigest): array {
            $existing = OldPathsRegistrationReceipt::query()->where('message_id', $payload['message_id'])->lockForUpdate()->first();
            if (! $existing && OldPathsProfileCorrectionReceipt::query()->where('message_id', $payload['message_id'])->exists()) {
                return $this->unrecordedConflict('message_conflict', null);
            }
            if ($existing) {
                if (! hash_equals($existing->body_digest, $bodyDigest)) {
                    return $this->unrecordedConflict('message_conflict', $existing->highest_applied_revision);
                }

                if (in_array($existing->processing_result, ['applied', 'duplicate'], true)) {
                    return $this->replay($existing);
                }
            }

            $current = OldPathsRegistrationProjection::query()
                ->where('aggregate_id', $payload['aggregate_id'])
                ->lockForUpdate()
                ->first();
            $highest = $current?->highest_applied_revision;
            $base = compact('canonicalBody', 'bodyDigest', 'credential', 'requestId', 'existing');

            $occurrence = EventYear::query()
                ->where('public_uuid', $payload['integrated_occurrence_id'])
                ->where('old_paths_exposed', true)
                ->first();
            if (! $occurrence) {
                $receipt = $this->receipt($payload, $base, 'occurrence_required', 409, $highest, false, 'occurrence_required', [
                    'integrated_occurrence_id' => $payload['integrated_occurrence_id'],
                ]);

                return $this->error('occurrence_required', 409, $receipt);
            }

            $personIds = collect($payload['data']['linked_members'])->pluck('bridge_person_id')->all();
            $people = Person::query()->whereIn('public_uuid', $personIds)->get()->keyBy('public_uuid');
            $unknownPeople = array_values(array_diff($personIds, $people->keys()->all()));
            if ($unknownPeople !== []) {
                sort($unknownPeople);
                $receipt = $this->receipt($payload, $base, 'validation_failed', 422, $highest, false, 'unknown_linked_people', [
                    'unknown_bridge_person_ids' => $unknownPeople,
                ]);

                return $this->error('validation_failed', 422, $receipt);
            }

            if ($current && ($current->occurrence_public_uuid !== $payload['integrated_occurrence_id']
                || $current->old_paths_event_id !== $payload['old_paths_event_id'])) {
                $receipt = $this->receipt($payload, $base, 'revision_conflict', 409, $highest, false, 'aggregate_identity_conflict');

                return $this->error('revision_conflict', 409, $receipt);
            }

            if ($highest !== null && $payload['aggregate_revision'] < $highest) {
                $receipt = $this->receipt($payload, $base, 'stale_revision', 409, $highest, false, 'stale_revision');

                return $this->error('stale_revision', 409, $receipt);
            }

            if ($highest !== null && $payload['aggregate_revision'] === $highest) {
                $history = OldPathsRegistrationProjectionHistory::query()
                    ->where('aggregate_id', $payload['aggregate_id'])
                    ->where('aggregate_revision', $highest)
                    ->firstOrFail();
                if (! hash_equals($history->projection_digest, $projectionDigest)) {
                    $receipt = $this->receipt($payload, $base, 'revision_conflict', 409, $highest, false, 'revision_conflict');

                    return $this->error('revision_conflict', 409, $receipt);
                }

                $receipt = $this->receipt($payload, $base, 'duplicate', 200, $highest);

                return $this->success($receipt);
            }

            $gapFrom = match (true) {
                $highest !== null && $payload['aggregate_revision'] > $highest + 1 => $highest + 1,
                $highest === null && $payload['aggregate_revision'] > 1 => 1,
                default => null,
            };
            $gapTo = $gapFrom !== null ? $payload['aggregate_revision'] - 1 : null;
            $receipt = $this->receipt($payload, $base, 'applied', 201, $payload['aggregate_revision'], false, null, null, $gapFrom, $gapTo);
            $history = OldPathsRegistrationProjectionHistory::query()->create([
                'receipt_id' => $receipt->id,
                'aggregate_id' => $payload['aggregate_id'],
                'aggregate_revision' => $payload['aggregate_revision'],
                'old_paths_event_id' => $payload['old_paths_event_id'],
                'event_year_id' => $occurrence->id,
                'occurrence_public_uuid' => $occurrence->public_uuid,
                'projection_digest' => $projectionDigest,
                'projection' => $projection,
                'applied_at' => now(),
            ]);
            $current = OldPathsRegistrationProjection::query()->updateOrCreate(
                ['aggregate_id' => $payload['aggregate_id']],
                [
                    'old_paths_event_id' => $payload['old_paths_event_id'],
                    'event_year_id' => $occurrence->id,
                    'occurrence_public_uuid' => $occurrence->public_uuid,
                    'highest_applied_revision' => $payload['aggregate_revision'],
                    'latest_history_id' => $history->id,
                    'status' => $payload['data']['status'],
                    'counts' => $payload['data']['counts'],
                ],
            );
            $current->linkedMembers()->delete();
            foreach ($payload['data']['linked_members'] as $member) {
                $current->linkedMembers()->create([
                    'member_id' => $member['member_id'],
                    'person_id' => $people[$member['bridge_person_id']]->id,
                    'person_public_uuid' => $member['bridge_person_id'],
                    'roles' => $member['roles'],
                ]);
            }

            return $this->success($receipt);
        }, 3);
    }

    public static function canonicalJson(array $value): string
    {
        $sort = function (mixed $item) use (&$sort): mixed {
            if (! is_array($item)) {
                return $item;
            }
            if (array_is_list($item)) {
                return array_map($sort, $item);
            }
            ksort($item, SORT_STRING);

            return array_map($sort, $item);
        };

        return json_encode($sort($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function receipt(
        array $payload,
        array $base,
        string $result,
        int $status,
        ?int $highest,
        bool $retryable = false,
        ?string $failureCode = null,
        ?array $failureEvidence = null,
        ?int $gapFrom = null,
        ?int $gapTo = null,
    ): OldPathsRegistrationReceipt {
        $values = [
            'public_uuid' => (string) Str::uuid(),
            'message_id' => $payload['message_id'],
            'canonical_body' => $base['canonicalBody'],
            'body_digest' => $base['bodyDigest'],
            'aggregate_id' => $payload['aggregate_id'],
            'aggregate_revision' => $payload['aggregate_revision'],
            'old_paths_event_id' => $payload['old_paths_event_id'],
            'occurrence_public_uuid' => $payload['integrated_occurrence_id'],
            'processing_result' => $result,
            'response_status' => $status,
            'highest_applied_revision' => $highest,
            'retryable' => $retryable,
            'failure_code' => $failureCode,
            'failure_evidence' => $failureEvidence,
            'gap_from_revision' => $gapFrom,
            'gap_to_revision' => $gapTo,
            'first_request_id' => $base['requestId'],
            'integration_credential_id' => $base['credential']->id,
            'affected_stable_ids' => $this->affectedIds($payload),
        ];

        /** @var OldPathsRegistrationReceipt|null $receipt */
        $receipt = $base['existing'];
        if ($receipt) {
            DB::table('old_paths_registration_receipts')->where('id', $receipt->id)->update([
                'processing_result' => $result,
                'response_status' => $status,
                'highest_applied_revision' => $highest,
                'retryable' => $retryable,
                'failure_code' => $failureCode,
                'failure_evidence' => $failureEvidence === null ? null : json_encode($failureEvidence, JSON_THROW_ON_ERROR),
                'gap_from_revision' => $gapFrom,
                'gap_to_revision' => $gapTo,
                'affected_stable_ids' => json_encode($values['affected_stable_ids'], JSON_THROW_ON_ERROR),
            ]);
            $receipt->refresh();
        } else {
            $receipt = OldPathsRegistrationReceipt::query()->create($values);
        }

        $receipt->attempts()->create([
            'integration_credential_id' => $base['credential']->id,
            'request_id' => $base['requestId'],
            'processing_result' => $result,
            'response_status' => $status,
            'highest_applied_revision' => $highest,
            'retryable' => $retryable,
            'failure_code' => $failureCode,
            'failure_evidence' => $failureEvidence,
            'gap_from_revision' => $gapFrom,
            'gap_to_revision' => $gapTo,
        ]);

        return $receipt;
    }

    private function success(OldPathsRegistrationReceipt $receipt, ?string $result = null): array
    {
        return ['status' => $result === 'duplicate' ? 200 : $receipt->response_status, 'data' => $this->receiptData($receipt, $result)];
    }

    private function replay(OldPathsRegistrationReceipt $receipt): array
    {
        if (in_array($receipt->processing_result, ['applied', 'duplicate'], true)) {
            return $this->success($receipt, 'duplicate');
        }

        return $this->error($receipt->processing_result, $receipt->response_status, $receipt);
    }

    private function error(string $code, int $status, OldPathsRegistrationReceipt $receipt): array
    {
        return ['status' => $status, 'error' => $code, 'data' => $this->receiptData($receipt)];
    }

    private function unrecordedConflict(string $code, ?int $highest): array
    {
        return ['status' => 409, 'error' => $code, 'data' => ['highest_applied_revision' => $highest]];
    }

    private function receiptData(OldPathsRegistrationReceipt $receipt, ?string $result = null): array
    {
        return [
            'result' => $result ?? $receipt->processing_result,
            'receipt_id' => $receipt->public_uuid,
            'message_id' => $receipt->message_id,
            'aggregate_id' => $receipt->aggregate_id,
            'aggregate_revision' => $receipt->aggregate_revision,
            'highest_applied_revision' => $receipt->highest_applied_revision,
            'revision_gap' => $receipt->gap_from_revision === null ? null : [
                'from_revision' => $receipt->gap_from_revision,
                'to_revision' => $receipt->gap_to_revision,
            ],
            'original_result' => $receipt->processing_result,
            'original_http_status' => $receipt->response_status,
            'retryable' => $receipt->retryable,
            'failure_code' => $receipt->failure_code,
            'failure_evidence' => $receipt->failure_evidence,
            'first_request_id' => $receipt->first_request_id,
            'affected_stable_ids' => $receipt->affected_stable_ids,
        ];
    }

    private function projection(array $payload): array
    {
        $data = $payload['data'];
        usort($data['linked_members'], fn (array $left, array $right): int => $left['member_id'] <=> $right['member_id']);

        return [
            'schema' => $payload['schema'],
            'aggregate_id' => $payload['aggregate_id'],
            'aggregate_revision' => $payload['aggregate_revision'],
            'old_paths_event_id' => $payload['old_paths_event_id'],
            'integrated_occurrence_id' => $payload['integrated_occurrence_id'],
            'type' => $payload['type'],
            'data' => $data,
        ];
    }

    private function affectedIds(array $payload): array
    {
        $ids = [$payload['aggregate_id'], $payload['old_paths_event_id'], $payload['integrated_occurrence_id']];
        foreach ($payload['data']['linked_members'] as $member) {
            $ids[] = $member['member_id'];
            $ids[] = $member['bridge_person_id'];
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    private function exactKeys(array $value, array $allowed, string $path, array &$errors): void
    {
        $actual = array_keys($value);
        $unknown = array_diff($actual, $allowed);
        $missing = array_diff($allowed, $actual);
        if ($unknown !== []) {
            $errors[] = $path.' contains unknown fields: '.implode(', ', $unknown).'.';
        }
        if ($missing !== []) {
            $errors[] = $path.' is missing required fields: '.implode(', ', $missing).'.';
        }
    }

    private function isLowercaseUuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $value) === 1;
    }

    private function isUtcRfc3339(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z$/', $value) !== 1) {
            return false;
        }

        try {
            $date = new DateTimeImmutable($value);
            $errors = DateTimeImmutable::getLastErrors();

            return $date->getOffset() === 0
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
        } catch (\Throwable) {
            return false;
        }
    }

    private function validCounts(array $counts): bool
    {
        foreach (self::COUNT_KEYS as $key) {
            if (! is_int($counts[$key] ?? null) || $counts[$key] < 0) {
                return false;
            }
        }

        return true;
    }
}

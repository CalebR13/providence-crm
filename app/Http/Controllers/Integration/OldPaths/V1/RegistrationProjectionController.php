<?php

namespace App\Http\Controllers\Integration\OldPaths\V1;

use App\Http\Controllers\Controller;
use App\Models\IntegrationApiAudit;
use App\Models\IntegrationCredential;
use App\Models\OldPathsRegistrationProjection;
use App\Models\OldPathsRegistrationReceipt;
use App\Services\OldPathsRegistrationProjectionService;
use App\Support\IntegrationApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

class RegistrationProjectionController extends Controller
{
    private const WRITE_SCOPE = 'old-paths:registrations:write';

    private const READ_SCOPE = 'old-paths:receipts:read';

    public function __construct(private readonly OldPathsRegistrationProjectionService $projections) {}

    public function store(Request $request): JsonResponse
    {
        if ($request->query->all() !== [] || ! $request->isJson()) {
            return $this->validationError($request, ['Content-Type must be application/json and query parameters are not accepted.']);
        }

        try {
            $payload = json_decode($request->getContent(), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->validationError($request, ['The request body must be valid JSON.']);
        }
        if (! is_array($payload) || array_is_list($payload)) {
            return $this->validationError($request, ['The request body must be a JSON object.']);
        }

        $errors = $this->projections->validate($payload);
        if ($errors !== []) {
            return $this->validationError($request, $errors, $payload);
        }

        /** @var IntegrationCredential $credential */
        $credential = $request->attributes->get('integration_credential');
        try {
            $outcome = $this->projections->process(
                $payload,
                $credential,
                IntegrationApiResponse::requestId($request),
            );
        } catch (Throwable $exception) {
            Log::error('Old Paths registration projection processing failed.', [
                'request_id' => IntegrationApiResponse::requestId($request),
                'message_id' => $payload['message_id'],
                'aggregate_id' => $payload['aggregate_id'],
                'exception_class' => $exception::class,
            ]);
            $this->audit($request, 'old_paths.registrations.temporarily_unavailable', self::WRITE_SCOPE, $payload);

            return IntegrationApiResponse::error(
                $request,
                503,
                'temporarily_unavailable',
                'The registration projection is temporarily unavailable.',
            );
        }

        $this->audit(
            $request,
            'old_paths.registrations.'.($outcome['error'] ?? $outcome['data']['result']),
            self::WRITE_SCOPE,
            $payload,
            $this->auditBeforeRevision($outcome, $payload),
        );

        if (isset($outcome['error'])) {
            return IntegrationApiResponse::error(
                $request,
                $outcome['status'],
                $outcome['error'],
                $this->errorMessage($outcome['error']),
                $outcome['data'],
            );
        }

        return IntegrationApiResponse::success($request, $outcome['data'], $outcome['status']);
    }

    public function receipt(Request $request, string $messageId): JsonResponse
    {
        if (! $this->isLowercaseUuid($messageId)) {
            return $this->readPathValidationError($request, 'message_id', $messageId);
        }
        if ($request->query->all() !== []) {
            return $this->readValidationError($request, $messageId, null);
        }

        $receipt = OldPathsRegistrationReceipt::query()->where('message_id', $messageId)->first();
        if (! $receipt) {
            $this->audit($request, 'old_paths.registration_receipts.not_found', self::READ_SCOPE, ['message_id' => $messageId]);

            return IntegrationApiResponse::error($request, 404, 'receipt_not_found', 'The message receipt was not found.');
        }

        $this->audit($request, 'old_paths.registration_receipts.show', self::READ_SCOPE, [
            'message_id' => $receipt->message_id,
            'aggregate_id' => $receipt->aggregate_id,
            'aggregate_revision' => $receipt->aggregate_revision,
            'integrated_occurrence_id' => $receipt->occurrence_public_uuid,
            'data' => ['linked_members' => []],
        ], $receipt->highest_applied_revision, $receipt->affected_stable_ids);

        return IntegrationApiResponse::success($request, [
            'receipt_id' => $receipt->public_uuid,
            'message_id' => $receipt->message_id,
            'aggregate_id' => $receipt->aggregate_id,
            'aggregate_revision' => $receipt->aggregate_revision,
            'integrated_occurrence_id' => $receipt->occurrence_public_uuid,
            'processing_result' => $receipt->processing_result,
            'highest_applied_revision' => $receipt->highest_applied_revision,
            'revision_gap' => $receipt->gap_from_revision === null ? null : [
                'from_revision' => $receipt->gap_from_revision,
                'to_revision' => $receipt->gap_to_revision,
            ],
            'retryable' => $receipt->retryable,
            'failure_code' => $receipt->failure_code,
            'failure_evidence' => $receipt->failure_evidence,
            'first_request_id' => $receipt->first_request_id,
            'affected_stable_ids' => $receipt->affected_stable_ids,
        ]);
    }

    public function show(Request $request, string $aggregateId): JsonResponse
    {
        if (! $this->isLowercaseUuid($aggregateId)) {
            return $this->readPathValidationError($request, 'aggregate_id', $aggregateId);
        }
        if ($request->query->all() !== []) {
            return $this->readValidationError($request, null, $aggregateId);
        }

        $projection = OldPathsRegistrationProjection::query()
            ->with('linkedMembers')
            ->where('aggregate_id', $aggregateId)
            ->first();
        if (! $projection) {
            $this->audit($request, 'old_paths.registration_projections.not_found', self::READ_SCOPE, ['aggregate_id' => $aggregateId]);

            return IntegrationApiResponse::error($request, 404, 'projection_not_found', 'The registration projection was not found.');
        }

        $affected = [$projection->aggregate_id, $projection->old_paths_event_id, $projection->occurrence_public_uuid];
        foreach ($projection->linkedMembers as $member) {
            $affected[] = $member->member_id;
            $affected[] = $member->person_public_uuid;
        }
        $this->audit($request, 'old_paths.registration_projections.show', self::READ_SCOPE, [
            'aggregate_id' => $projection->aggregate_id,
            'aggregate_revision' => $projection->highest_applied_revision,
            'integrated_occurrence_id' => $projection->occurrence_public_uuid,
            'data' => ['linked_members' => []],
        ], $projection->highest_applied_revision, $affected);

        return IntegrationApiResponse::success($request, [
            'aggregate_id' => $projection->aggregate_id,
            'old_paths_event_id' => $projection->old_paths_event_id,
            'integrated_occurrence_id' => $projection->occurrence_public_uuid,
            'highest_applied_revision' => $projection->highest_applied_revision,
            'status' => $projection->status,
            'counts' => $projection->counts,
            'linked_members' => $projection->linkedMembers
                ->sortBy('member_id')
                ->values()
                ->map(fn ($member): array => [
                    'member_id' => $member->member_id,
                    'bridge_person_id' => $member->person_public_uuid,
                    'roles' => $member->roles,
                ])->all(),
        ]);
    }

    private function validationError(Request $request, array $errors, array $payload = []): JsonResponse
    {
        $this->audit($request, 'old_paths.registrations.validation_failed', self::WRITE_SCOPE, $payload);

        return IntegrationApiResponse::error(
            $request,
            422,
            'validation_failed',
            'The registration projection is invalid.',
            ['errors' => $errors],
        );
    }

    private function readValidationError(Request $request, ?string $messageId, ?string $aggregateId): JsonResponse
    {
        $this->audit($request, 'old_paths.registration_reads.validation_failed', self::READ_SCOPE, array_filter([
            'message_id' => $messageId,
            'aggregate_id' => $aggregateId,
        ]));

        return IntegrationApiResponse::error($request, 422, 'validation_failed', 'Query parameters are not accepted.');
    }

    private function readPathValidationError(Request $request, string $field, string $value): JsonResponse
    {
        $this->audit($request, 'old_paths.registration_reads.validation_failed', self::READ_SCOPE, [$field => $value]);

        return IntegrationApiResponse::error($request, 422, 'validation_failed', "{$field} must be a lowercase UUID.");
    }

    private function audit(
        Request $request,
        string $action,
        string $scope,
        array $payload,
        ?int $highestRevision = null,
        ?array $affectedIds = null,
    ): void {
        /** @var IntegrationCredential $credential */
        $credential = $request->attributes->get('integration_credential');
        $occurrenceId = $this->safeUuid($payload['integrated_occurrence_id'] ?? null);
        $affectedIds ??= $this->safeAffectedIds($payload);

        IntegrationApiAudit::query()->create([
            'integration_credential_id' => $credential->id,
            'request_id' => IntegrationApiResponse::requestId($request),
            'action' => $action,
            'scope' => $scope,
            'occurrence_public_uuids' => $occurrenceId === null ? [] : [$occurrenceId],
            'resource_public_uuids' => array_values(array_unique($affectedIds)),
            'message_id' => $this->safeUuid($payload['message_id'] ?? null),
            'aggregate_id' => $this->safeUuid($payload['aggregate_id'] ?? null),
            'before_revision' => $highestRevision === null ? null : (string) $highestRevision,
            'after_revision' => is_int($payload['aggregate_revision'] ?? null) ? (string) $payload['aggregate_revision'] : null,
        ]);
    }

    private function safeAffectedIds(array $payload): array
    {
        $ids = [];
        foreach (['aggregate_id', 'old_paths_event_id', 'integrated_occurrence_id'] as $field) {
            if ($id = $this->safeUuid($payload[$field] ?? null)) {
                $ids[] = $id;
            }
        }
        $members = $payload['data']['linked_members'] ?? [];
        if (is_array($members)) {
            foreach ($members as $member) {
                if (! is_array($member)) {
                    continue;
                }
                foreach (['member_id', 'bridge_person_id'] as $field) {
                    if ($id = $this->safeUuid($member[$field] ?? null)) {
                        $ids[] = $id;
                    }
                }
            }
        }

        return $ids;
    }

    private function errorMessage(string $code): string
    {
        return match ($code) {
            'occurrence_required' => 'The integrated occurrence is not exposed to Old Paths.',
            'stale_revision' => 'A newer registration projection is already applied.',
            'message_conflict' => 'The message ID was already used with a different body.',
            'revision_conflict' => 'This aggregate revision conflicts with the retained projection.',
            default => 'The registration projection is invalid.',
        };
    }

    private function auditBeforeRevision(array $outcome, array $payload): ?int
    {
        $highest = $outcome['data']['highest_applied_revision'] ?? null;
        if (($outcome['data']['result'] ?? null) !== 'applied') {
            return $highest;
        }

        $gapFrom = $outcome['data']['revision_gap']['from_revision'] ?? null;
        if ($gapFrom === 1 || $payload['aggregate_revision'] === 1) {
            return null;
        }

        return $gapFrom !== null ? $gapFrom - 1 : $payload['aggregate_revision'] - 1;
    }

    private function isLowercaseUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $value) === 1;
    }

    private function safeUuid(mixed $value): ?string
    {
        return is_string($value) && $this->isLowercaseUuid($value) ? $value : null;
    }
}

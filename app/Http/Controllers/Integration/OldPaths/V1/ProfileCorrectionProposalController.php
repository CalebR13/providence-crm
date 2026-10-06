<?php

namespace App\Http\Controllers\Integration\OldPaths\V1;

use App\Http\Controllers\Controller;
use App\Models\IntegrationApiAudit;
use App\Models\IntegrationCredential;
use App\Models\OldPathsProfileCorrectionProposal;
use App\Services\OldPathsProfileCorrectionService;
use App\Support\IntegrationApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

class ProfileCorrectionProposalController extends Controller
{
    private const WRITE_SCOPE = 'old-paths:profile-corrections:write';

    private const READ_SCOPE = 'old-paths:receipts:read';

    public function __construct(private readonly OldPathsProfileCorrectionService $corrections) {}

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
        if ($errors = $this->corrections->validate($payload)) {
            return $this->validationError($request, $errors, $payload, $this->corrections->validationDetailCode($payload));
        }

        /** @var IntegrationCredential $credential */
        $credential = $request->attributes->get('integration_credential');
        try {
            $outcome = $this->corrections->process($payload, $credential, IntegrationApiResponse::requestId($request));
        } catch (Throwable $exception) {
            Log::error('Old Paths profile correction processing failed.', [
                'request_id' => IntegrationApiResponse::requestId($request),
                'message_id' => $payload['message_id'],
                'aggregate_id' => $payload['aggregate_id'],
                'exception_class' => $exception::class,
            ]);
            $this->audit($request, 'old_paths.profile_corrections.temporarily_unavailable', self::WRITE_SCOPE, $payload);

            return IntegrationApiResponse::error($request, 503, 'temporarily_unavailable', 'The profile correction proposal is temporarily unavailable.');
        }
        $this->audit(
            $request,
            'old_paths.profile_corrections.'.($outcome['error'] ?? $outcome['data']['result']),
            self::WRITE_SCOPE,
            array_replace_recursive($payload, $outcome['data']),
        );
        if (isset($outcome['error'])) {
            return IntegrationApiResponse::error($request, $outcome['status'], $outcome['error'], $this->message($outcome['error']), $outcome['data']);
        }

        return IntegrationApiResponse::success($request, $outcome['data'], $outcome['status']);
    }

    public function show(Request $request, string $proposalId): JsonResponse
    {
        if (! $this->isUuid($proposalId) || $request->query->all() !== []) {
            $this->audit($request, 'old_paths.profile_corrections.validation_failed', self::READ_SCOPE, ['proposal_id' => $proposalId]);

            return IntegrationApiResponse::error($request, 422, 'validation_failed', 'proposalId must be a lowercase UUID and query parameters are not accepted.');
        }
        $proposal = OldPathsProfileCorrectionProposal::query()->where('public_uuid', $proposalId)->first();
        if (! $proposal) {
            $this->audit($request, 'old_paths.profile_corrections.not_found', self::READ_SCOPE, ['proposal_id' => $proposalId]);

            return IntegrationApiResponse::error($request, 404, 'proposal_not_found', 'The profile correction proposal was not found.');
        }
        $outcome = $this->corrections->outcome($proposal);
        $this->audit($request, 'old_paths.profile_corrections.show', self::READ_SCOPE, [
            'proposal_id' => $proposal->public_uuid, 'aggregate_id' => $proposal->aggregate_id,
            'integrated_occurrence_id' => $proposal->occurrence_public_uuid, 'bridge_person_id' => $proposal->person_public_uuid,
            'message_id' => $proposal->receipt->message_id, 'source_record_id' => $proposal->source_record_id,
            'observed_profile_revision' => $proposal->observed_profile_revision,
            'current_profile_revision' => $outcome['current_profile_revision'],
        ]);

        return IntegrationApiResponse::success($request, $outcome);
    }

    private function validationError(Request $request, array $errors, array $payload = [], ?string $detailCode = null): JsonResponse
    {
        $this->audit($request, 'old_paths.profile_corrections.validation_failed', self::WRITE_SCOPE, $payload);

        return IntegrationApiResponse::error($request, 422, 'validation_failed', 'The profile correction proposal is invalid.', array_filter([
            'detail_code' => $detailCode,
            'errors' => $errors,
        ], fn (mixed $value): bool => $value !== null));
    }

    private function audit(Request $request, string $action, string $scope, array $payload): void
    {
        /** @var IntegrationCredential $credential */
        $credential = $request->attributes->get('integration_credential');
        $ids = collect([
            $payload['proposal_id'] ?? null,
            $payload['aggregate_id'] ?? null,
            $payload['data']['source_record_id'] ?? $payload['source_record_id'] ?? null,
            $payload['data']['bridge_person_id'] ?? $payload['bridge_person_id'] ?? null,
        ])->filter(fn ($id) => $this->isUuid($id))->values()->all();
        IntegrationApiAudit::query()->create([
            'integration_credential_id' => $credential->id,
            'request_id' => IntegrationApiResponse::requestId($request),
            'action' => $action,
            'scope' => $scope,
            'occurrence_public_uuids' => $this->isUuid($payload['integrated_occurrence_id'] ?? null) ? [$payload['integrated_occurrence_id']] : [],
            'resource_public_uuids' => $ids,
            'message_id' => $this->isUuid($payload['message_id'] ?? null) ? $payload['message_id'] : null,
            'aggregate_id' => $this->isUuid($payload['aggregate_id'] ?? null) ? $payload['aggregate_id'] : null,
            'before_revision' => is_int($payload['data']['observed_profile_revision'] ?? $payload['observed_profile_revision'] ?? null)
                ? (string) ($payload['data']['observed_profile_revision'] ?? $payload['observed_profile_revision'])
                : null,
            'after_revision' => is_int($payload['current_profile_revision'] ?? null) ? (string) $payload['current_profile_revision'] : null,
        ]);
    }

    private function isUuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $value) === 1;
    }

    private function message(string $code): string
    {
        return match ($code) {
            'occurrence_required' => 'The integrated occurrence is not exposed to Old Paths.',
            'validation_failed' => 'The person is unknown or is not approved for the integrated occurrence.',
            'message_conflict' => 'The message ID was already used with a different body.',
            'stale_revision' => 'A newer profile correction proposal revision is already retained.',
            'revision_conflict' => 'This aggregate revision conflicts with the retained proposal.',
            default => 'The profile correction proposal could not be processed.',
        };
    }
}

<?php

namespace App\Http\Controllers\Integration\OldPaths\V1;

use App\Exceptions\OldPathsSpeakerCursorException;
use App\Http\Controllers\Controller;
use App\Models\EventYear;
use App\Models\IntegrationApiAudit;
use App\Models\IntegrationCredential;
use App\Services\OldPathsSpeakerFeedService;
use App\Support\IntegrationApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class SpeakerFeedController extends Controller
{
    private const SCOPE = 'old-paths:speakers:read';

    public function __construct(private readonly OldPathsSpeakerFeedService $feeds) {}

    public function show(Request $request, string $stableId): JsonResponse
    {
        $occurrence = EventYear::query()
            ->where('old_paths_exposed', true)
            ->where('public_uuid', $stableId)
            ->first();

        if (! $occurrence) {
            $this->audit($request, 'old_paths.speakers.not_found', [$stableId], []);

            return IntegrationApiResponse::error(
                $request,
                404,
                'occurrence_not_found',
                'The integrated occurrence was not found.',
                contractVersion: $this->contractVersion(),
            );
        }

        $validation = $this->validateQuery($request);
        if ($validation) {
            $this->audit($request, 'old_paths.speakers.validation_failed', [$occurrence->public_uuid], []);

            return $validation;
        }

        if ($request->query->has('cursor') && ! is_string($request->query('cursor'))) {
            $this->audit($request, 'old_paths.speakers.cursor_rejected', [$occurrence->public_uuid], []);

            return $this->cursorError($request);
        }

        $cursor = $request->query('cursor');
        $pageSize = $request->query->has('per_page') ? (int) $request->query('per_page') : null;

        try {
            $page = $this->feeds->page($occurrence, is_string($cursor) ? $cursor : null, $pageSize);
        } catch (OldPathsSpeakerCursorException) {
            $this->audit($request, 'old_paths.speakers.cursor_rejected', [$occurrence->public_uuid], []);

            return $this->cursorError($request);
        } catch (Throwable $exception) {
            Log::error('Old Paths speaker feed generation failed.', [
                'request_id' => IntegrationApiResponse::requestId($request),
                'occurrence_id' => $occurrence->public_uuid,
                'exception_class' => $exception::class,
            ]);
            $this->audit($request, 'old_paths.speakers.generation_failed', [$occurrence->public_uuid], []);

            return IntegrationApiResponse::error(
                $request,
                503,
                'temporarily_unavailable',
                'The speaker feed is temporarily unavailable.',
                contractVersion: $this->contractVersion(),
            );
        }

        $snapshot = $page['snapshot'];
        $this->audit(
            $request,
            'old_paths.speakers.page',
            [$occurrence->public_uuid],
            $page['resource_ids'],
            (string) $snapshot->feed_revision,
        );

        return IntegrationApiResponse::success(
            $request,
            $page['feed'],
            contractVersion: $this->contractVersion(),
        );
    }

    private function validateQuery(Request $request): ?JsonResponse
    {
        if (array_diff(array_keys($request->query->all()), ['cursor', 'per_page']) !== []) {
            return $this->validationError($request, 'Only cursor and per_page query parameters are accepted.');
        }

        if ($request->query->has('per_page')) {
            $pageSize = $request->query('per_page');
            if (! is_string($pageSize) || ! ctype_digit($pageSize) || (int) $pageSize < 1
                || (int) $pageSize > (int) config('integrations.old_paths.maximum_page_size')) {
                return $this->validationError($request, 'per_page must be a positive integer no greater than 100.');
            }
        }

        return null;
    }

    private function validationError(Request $request, string $message): JsonResponse
    {
        return IntegrationApiResponse::error(
            $request,
            422,
            'validation_failed',
            $message,
            contractVersion: $this->contractVersion(),
        );
    }

    private function cursorError(Request $request): JsonResponse
    {
        return IntegrationApiResponse::error(
            $request,
            409,
            'feed_revision_expired',
            'The speaker feed cursor is invalid or expired. Start a new complete feed read.',
            contractVersion: $this->contractVersion(),
        );
    }

    private function audit(Request $request, string $action, array $occurrenceIds, array $resourceIds, ?string $feedRevision = null): void
    {
        /** @var IntegrationCredential $credential */
        $credential = $request->attributes->get('integration_credential');

        IntegrationApiAudit::query()->create([
            'integration_credential_id' => $credential->id,
            'request_id' => IntegrationApiResponse::requestId($request),
            'action' => $action,
            'scope' => self::SCOPE,
            'occurrence_public_uuids' => array_values($occurrenceIds),
            'resource_public_uuids' => array_values($resourceIds),
            'after_revision' => $feedRevision,
        ]);
    }

    private function contractVersion(): string
    {
        return (string) config('integrations.old_paths.contract_version');
    }
}

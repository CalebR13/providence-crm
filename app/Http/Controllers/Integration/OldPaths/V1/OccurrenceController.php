<?php

namespace App\Http\Controllers\Integration\OldPaths\V1;

use App\Http\Controllers\Controller;
use App\Models\EventYear;
use App\Models\IntegrationApiAudit;
use App\Models\IntegrationCredential;
use App\Support\IntegrationApiResponse;
use App\Support\LocalDateTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OccurrenceController extends Controller
{
    private const SCOPE = 'old-paths:occurrences:read';

    public function index(Request $request): JsonResponse
    {
        if ($request->query->all() !== []) {
            return $this->invalidRequest($request);
        }

        $occurrences = EventYear::query()
            ->with('event:id,public_uuid,name,default_location')
            ->where('old_paths_exposed', true)
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        $this->audit(
            $request,
            'old_paths.occurrences.list',
            $occurrences->pluck('public_uuid')->all(),
            $occurrences->pluck('event.public_uuid')->filter()->unique()->values()->all(),
        );

        return IntegrationApiResponse::success(
            $request,
            $occurrences->map(fn (EventYear $occurrence): array => $this->project($occurrence))->all(),
            contractVersion: $this->contractVersion(),
        );
    }

    public function show(Request $request, string $stableId): JsonResponse
    {
        if ($request->query->all() !== []) {
            return $this->invalidRequest($request, [$stableId]);
        }

        $occurrence = EventYear::query()
            ->with('event:id,public_uuid,name,default_location')
            ->where('old_paths_exposed', true)
            ->where('public_uuid', $stableId)
            ->first();

        if (! $occurrence) {
            $this->audit($request, 'old_paths.occurrences.not_found', [$stableId], [$stableId]);

            return IntegrationApiResponse::error(
                $request,
                404,
                'occurrence_not_found',
                'The integrated occurrence was not found.',
                contractVersion: $this->contractVersion(),
            );
        }

        $this->audit(
            $request,
            'old_paths.occurrences.show',
            [$occurrence->public_uuid],
            [$occurrence->event->public_uuid],
        );

        return IntegrationApiResponse::success(
            $request,
            $this->project($occurrence),
            contractVersion: $this->contractVersion(),
        );
    }

    private function project(EventYear $occurrence): array
    {
        return [
            'schema' => config('integrations.old_paths.occurrence_schema'),
            'id' => $occurrence->public_uuid,
            'revision' => $occurrence->revision,
            'series' => [
                'id' => $occurrence->event->public_uuid,
                'name' => $occurrence->event->name,
            ],
            'name' => $occurrence->display_name,
            'starts_on' => LocalDateTime::formatStoredDate($occurrence->starts_at, 'Y-m-d'),
            'ends_on' => LocalDateTime::formatStoredDate($occurrence->ends_at, 'Y-m-d'),
            'timezone' => LocalDateTime::timezone(),
            'location' => $occurrence->location ?: $occurrence->event->default_location,
        ];
    }

    private function audit(Request $request, string $action, array $occurrenceIds, array $resourceIds): void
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
        ]);
    }

    private function invalidRequest(Request $request, array $occurrenceIds = []): JsonResponse
    {
        $this->audit($request, 'old_paths.occurrences.validation_failed', $occurrenceIds, []);

        return IntegrationApiResponse::error(
            $request,
            422,
            'validation_failed',
            'This endpoint does not accept query parameters.',
            contractVersion: $this->contractVersion(),
        );
    }

    private function contractVersion(): string
    {
        return (string) config('integrations.old_paths.contract_version');
    }
}

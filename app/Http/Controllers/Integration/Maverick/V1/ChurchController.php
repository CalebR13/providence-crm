<?php

namespace App\Http\Controllers\Integration\Maverick\V1;

use App\Exceptions\ChurchIntegrationException;
use App\Http\Controllers\Controller;
use App\Services\ChurchIntegrationService;
use App\Support\IntegrationApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

class ChurchController extends Controller
{
    public function search(Request $request, ChurchIntegrationService $service): JsonResponse
    {
        $input = $request->query();
        if (is_string($input['q'] ?? null)) {
            $input['q'] = trim($input['q']);
        }

        $validator = Validator::make($input, [
            'q' => ['required', 'string', 'min:2', 'max:'.ChurchIntegrationService::MAX_SEARCH_QUERY_LENGTH],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.ChurchIntegrationService::MAX_SEARCH_RESULTS],
        ]);
        $unexpected = array_values(array_diff(array_keys($request->query()), ['q', 'limit']));
        $validationFailed = $validator->fails();
        foreach ($unexpected as $key) {
            $validator->errors()->add($key, 'This field is not permitted by the contract.');
        }

        $search = null;
        if (! $validationFailed) {
            $search = $service->normalizeSearchQuery($input['q']);
            if ($search['token_count'] === 0) {
                $validator->errors()->add('q', 'The query must contain searchable letters or numbers.');
            } elseif ($search['token_count'] > ChurchIntegrationService::MAX_SEARCH_TOKENS) {
                $validator->errors()->add('q', 'The query may contain at most '.ChurchIntegrationService::MAX_SEARCH_TOKENS.' search terms.');
            }
        }

        if ($validationFailed || $unexpected !== [] || $validator->errors()->isNotEmpty()) {
            return IntegrationApiResponse::error(
                $request,
                422,
                'validation_failed',
                'Request validation failed.',
                $validator->errors()->toArray()
            );
        }

        $validated = $validator->validated();

        return IntegrationApiResponse::success(
            $request,
            $service->search($search, (int) ($validated['limit'] ?? ChurchIntegrationService::MAX_SEARCH_RESULTS))
        );
    }

    public function index(Request $request, ChurchIntegrationService $service): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'updated_after' => ['sometimes', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.config('integrations.maverick_academic_people.maximum_page_size')],
            'cursor' => ['sometimes', 'string', 'max:2048'],
            'student_statuses' => ['sometimes', 'array', 'min:1', 'max:5'],
            'student_statuses.*' => ['required', 'string', 'distinct', Rule::in(ChurchIntegrationService::STUDENT_STATUSES)],
        ]);
        $unexpected = array_values(array_diff(array_keys($request->query()), ['updated_after', 'per_page', 'cursor', 'student_statuses']));
        $validationFailed = $validator->fails();
        foreach ($unexpected as $key) {
            $validator->errors()->add($key, 'This field is not permitted by the contract.');
        }

        if ($validationFailed || $unexpected !== []) {
            return IntegrationApiResponse::error(
                $request,
                422,
                'validation_failed',
                'Request validation failed.',
                $validator->errors()->toArray()
            );
        }

        try {
            $page = $service->paginate($validator->validated());
        } catch (UnexpectedValueException) {
            return IntegrationApiResponse::error(
                $request,
                422,
                'invalid_cursor',
                'The pagination cursor is invalid or no longer usable.'
            );
        }

        return IntegrationApiResponse::success(
            $request,
            $page['items'],
            meta: [
                'pagination' => [
                    'per_page' => $page['per_page'],
                    'next_cursor' => $page['next_cursor'],
                    'has_more' => $page['has_more'],
                    'snapshot_through' => $page['snapshot_through'],
                ],
            ]
        );
    }

    public function show(Request $request, string $publicUuid, ChurchIntegrationService $service): JsonResponse
    {
        try {
            $resource = $service->show($publicUuid);
        } catch (ChurchIntegrationException $exception) {
            return IntegrationApiResponse::error(
                $request,
                $exception->status,
                $exception->apiCode,
                $exception->getMessage()
            );
        }

        $response = IntegrationApiResponse::success($request, $resource);
        $response->headers->set('ETag', '"'.$resource['source_revision'].'"');

        return $response;
    }
}

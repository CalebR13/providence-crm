<?php

namespace App\Http\Controllers\Integration\Maverick\V1;

use App\Exceptions\AcademicPeopleIntegrationException;
use App\Http\Controllers\Controller;
use App\Services\AcademicPeopleIntegrationService;
use App\Services\IntegrationIdempotencyService;
use App\Services\PersonMatchIntegrationService;
use App\Support\IntegrationApiResponse;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

class AcademicPeopleController extends Controller
{
    private const STUDENT_STATUSES = ['application_submitted', 'current_student', 'alumni', 'former_student', 'unknown'];

    private const PERSON_FIELDS = [
        'first_name',
        'legal_first_name',
        'last_name',
        'email',
        'phone',
        'gender',
        'birthday',
        'address_street',
        'address_city',
        'address_state',
        'address_zip',
        'home_church_public_uuid',
    ];

    private const ACADEMIC_FIELDS = ['pbc_grad_year', 'major_studied'];

    private const MATCH_FIELDS = ['first_name', 'last_name', 'email', 'phone', 'birthday', 'home_church_public_uuid'];

    public function index(Request $request, AcademicPeopleIntegrationService $service): JsonResponse
    {
        $validated = $this->validate($request, [
            'population' => ['sometimes', Rule::in(['all', 'onboarding'])],
            'state' => ['sometimes', Rule::in(['active', 'inactive', 'merged', 'all'])],
            'student_status' => ['sometimes', Rule::in(self::STUDENT_STATUSES)],
            'updated_after' => ['sometimes', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.config('integrations.maverick_academic_people.maximum_page_size')],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ], ['population', 'state', 'student_status', 'updated_after', 'per_page', 'cursor'], query: true);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        if (($validated['population'] ?? null) === 'onboarding'
            && isset($validated['student_status'])
            && $validated['student_status'] !== 'application_submitted') {
            return IntegrationApiResponse::error(
                $request,
                422,
                'validation_failed',
                'Request validation failed.',
                ['student_status' => ['Onboarding population only permits application_submitted status.']]
            );
        }

        try {
            $page = $service->paginate($validated);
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
                ],
            ]
        );
    }

    public function show(Request $request, string $publicUuid, AcademicPeopleIntegrationService $service): JsonResponse
    {
        return $this->respond($request, function () use ($request, $publicUuid, $service): JsonResponse {
            $resource = $service->show($publicUuid);

            return $this->resourceResponse($request, $resource);
        });
    }

    public function store(
        Request $request,
        AcademicPeopleIntegrationService $service,
        IntegrationIdempotencyService $idempotency
    ): JsonResponse {
        $validated = $this->validateWrite($request, create: true);
        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        return $this->respond($request, fn (): JsonResponse => $idempotency->handle(
            $request,
            'academic_people.create',
            function () use ($request, $service, $validated): JsonResponse {
                $resource = $service->create($validated, $request);

                return $this->resourceResponse($request, $resource, 201);
            }
        ));
    }

    public function matches(Request $request, PersonMatchIntegrationService $service): JsonResponse
    {
        $validated = $this->validate($request, [
            'contract_version' => ['required', Rule::in([$this->contractVersion()])],
            'person' => ['required', 'array:'.implode(',', self::MATCH_FIELDS)],
            'person.first_name' => ['required', 'string', 'not_regex:/^\s*$/', 'max:100'],
            'person.last_name' => ['required', 'string', 'not_regex:/^\s*$/', 'max:100'],
            'person.email' => ['sometimes', 'nullable', 'email:rfc', 'max:255'],
            'person.phone' => ['sometimes', 'nullable', 'string', 'max:50', $this->phoneRule()],
            'person.birthday' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'person.home_church_public_uuid' => ['sometimes', 'nullable', 'uuid', 'exists:churches,public_uuid'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.PersonMatchIntegrationService::MAX_LIMIT],
        ], ['contract_version', 'person', 'limit']);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        return IntegrationApiResponse::success(
            $request,
            $service->match($validated['person'], (int) ($validated['limit'] ?? PersonMatchIntegrationService::DEFAULT_LIMIT))
        );
    }

    public function attach(
        Request $request,
        string $publicUuid,
        AcademicPeopleIntegrationService $service,
        IntegrationIdempotencyService $idempotency
    ): JsonResponse {
        $validated = $this->validate($request, [
            'contract_version' => ['required', Rule::in([$this->contractVersion()])],
            'maverick_origin_id' => ['required', 'uuid'],
            'academic_profile' => ['sometimes', 'array:'.implode(',', self::ACADEMIC_FIELDS)],
            'academic_profile.pbc_grad_year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:'.(now()->year + 10)],
            'academic_profile.major_studied' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], ['contract_version', 'maverick_origin_id', 'academic_profile']);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        return $this->respond($request, fn (): JsonResponse => $idempotency->handle(
            $request,
            'academic_people.attach:'.$publicUuid,
            function () use ($request, $publicUuid, $service, $validated): JsonResponse {
                $resource = $service->attach($publicUuid, $validated, $request);

                return $this->resourceResponse($request, $resource);
            }
        ));
    }

    public function update(Request $request, string $publicUuid, AcademicPeopleIntegrationService $service): JsonResponse
    {
        $validated = $this->validateWrite($request, create: false);
        if ($validated instanceof JsonResponse) {
            return $validated;
        }
        if (! isset($validated['person']) && ! isset($validated['academic_profile'])) {
            return IntegrationApiResponse::error(
                $request,
                422,
                'validation_failed',
                'Request validation failed.',
                ['payload' => ['At least one person or academic_profile field is required.']]
            );
        }

        $revision = $this->expectedRevision($request);
        if ($revision instanceof JsonResponse) {
            return $revision;
        }

        return $this->respond($request, function () use ($request, $publicUuid, $revision, $validated, $service): JsonResponse {
            $resource = $service->patch($publicUuid, $revision, $validated, $request);

            return $this->resourceResponse($request, $resource);
        });
    }

    public function promote(Request $request, string $publicUuid, AcademicPeopleIntegrationService $service): JsonResponse
    {
        return $this->transition($request, $publicUuid, 'current_student', $service, []);
    }

    public function alumni(Request $request, string $publicUuid, AcademicPeopleIntegrationService $service): JsonResponse
    {
        $year = now()->year + 10;
        $validated = $this->validate($request, [
            'contract_version' => ['required', Rule::in([$this->contractVersion()])],
            'pbc_grad_year' => ['required', 'integer', 'min:1900', 'max:'.$year],
        ], ['contract_version', 'pbc_grad_year']);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        return $this->transition($request, $publicUuid, 'alumni', $service, $validated);
    }

    public function former(Request $request, string $publicUuid, AcademicPeopleIntegrationService $service): JsonResponse
    {
        $validated = $this->validate($request, [
            'contract_version' => ['required', Rule::in([$this->contractVersion()])],
            'completion_status' => ['required', Rule::in(['walked', 'withdrew', 'transferred', 'dismissed'])],
        ], ['contract_version', 'completion_status']);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        return $this->transition($request, $publicUuid, 'former_student', $service, $validated);
    }

    private function transition(
        Request $request,
        string $publicUuid,
        string $transition,
        AcademicPeopleIntegrationService $service,
        array $validated
    ): JsonResponse {
        if ($transition === 'current_student') {
            $validated = $this->validate($request, [
                'contract_version' => ['required', Rule::in([$this->contractVersion()])],
            ], ['contract_version']);

            if ($validated instanceof JsonResponse) {
                return $validated;
            }
        }

        $revision = $this->expectedRevision($request);
        if ($revision instanceof JsonResponse) {
            return $revision;
        }

        return $this->respond($request, function () use ($request, $publicUuid, $transition, $revision, $validated, $service): JsonResponse {
            $resource = $service->transition($publicUuid, $transition, $revision, $validated, $request);

            return $this->resourceResponse($request, $resource);
        });
    }

    private function validateWrite(Request $request, bool $create): array|JsonResponse
    {
        $personPresence = $create ? 'required' : 'sometimes';
        $academicPresence = $create ? 'present' : 'sometimes';
        $rules = [
            'contract_version' => ['required', Rule::in([$this->contractVersion()])],
            'person' => [$personPresence, 'array:'.implode(',', self::PERSON_FIELDS), ...($create ? [] : ['min:1'])],
            'person.first_name' => [$create ? 'required' : 'sometimes', 'string', 'not_regex:/^\s*$/', 'max:100'],
            'person.last_name' => [$create ? 'required' : 'sometimes', 'string', 'not_regex:/^\s*$/', 'max:100'],
            'person.legal_first_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'person.email' => ['sometimes', 'nullable', 'email:rfc', 'max:255'],
            'person.phone' => ['sometimes', 'nullable', 'string', 'max:50', $this->phoneRule()],
            'person.gender' => ['sometimes', 'nullable', Rule::in(['male', 'female'])],
            'person.birthday' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'person.address_street' => ['sometimes', 'nullable', 'string', 'max:255'],
            'person.address_city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'person.address_state' => ['sometimes', 'nullable', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'person.address_zip' => ['sometimes', 'nullable', 'string', 'max:20'],
            'person.home_church_public_uuid' => ['sometimes', 'nullable', 'uuid', 'exists:churches,public_uuid'],
            'academic_profile' => [$academicPresence, 'array:'.implode(',', self::ACADEMIC_FIELDS), ...($create ? [] : ['min:1'])],
            'academic_profile.pbc_grad_year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:'.(now()->year + 10)],
            'academic_profile.major_studied' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];

        if ($create) {
            $rules['maverick_origin_id'] = ['required', 'uuid'];
        }

        return $this->validate(
            $request,
            $rules,
            $create
                ? ['contract_version', 'maverick_origin_id', 'person', 'academic_profile']
                : ['contract_version', 'person', 'academic_profile']
        );
    }

    private function phoneRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value)) {
                return;
            }

            $valid = PhoneNumber::isInternational($value)
                ? PhoneNumber::isValidInternationalNumber($value)
                : PhoneNumber::isValidUsNumber($value);

            if (! $valid) {
                $fail('The phone must be a valid 10-digit US number or 7-15 digit international number.');
            }
        };
    }

    private function validate(Request $request, array $rules, array $allowedRootKeys, bool $query = false): array|JsonResponse
    {
        $input = $query ? $request->query() : $request->all();
        $validator = Validator::make($input, $rules);
        $unexpected = array_values(array_diff(array_keys($input), $allowedRootKeys));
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

        return $validator->validated();
    }

    private function expectedRevision(Request $request): string|JsonResponse
    {
        $header = $request->header('If-Match');
        if (! is_string($header) || trim($header) === '') {
            return IntegrationApiResponse::error(
                $request,
                428,
                'revision_required',
                'If-Match with the current source_revision is required.'
            );
        }

        $revision = trim($header);
        if (str_starts_with($revision, 'W/')) {
            return IntegrationApiResponse::error($request, 400, 'invalid_revision', 'Weak ETags are not accepted.');
        }

        if (str_starts_with($revision, '"') && str_ends_with($revision, '"')) {
            $revision = substr($revision, 1, -1);
        }

        if (! preg_match('/^sha256:[a-f0-9]{64}$/', $revision)) {
            return IntegrationApiResponse::error($request, 400, 'invalid_revision', 'If-Match is not a valid source revision.');
        }

        return $revision;
    }

    private function respond(Request $request, callable $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (AcademicPeopleIntegrationException $exception) {
            return IntegrationApiResponse::error(
                $request,
                $exception->status,
                $exception->apiCode,
                $exception->getMessage(),
                $exception->details
            );
        }
    }

    private function resourceResponse(Request $request, array $resource, int $status = 200): JsonResponse
    {
        $response = IntegrationApiResponse::success($request, $resource, $status);
        $response->headers->set('ETag', '"'.$resource['source_revision'].'"');

        return $response;
    }

    private function contractVersion(): string
    {
        return (string) config('integrations.maverick_academic_people.contract_version');
    }
}

<?php

namespace App\Services;

use App\Exceptions\ChurchIntegrationException;
use App\Models\Church;
use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use UnexpectedValueException;

class ChurchIntegrationService
{
    public const MAX_SEARCH_QUERY_LENGTH = 100;

    public const MAX_SEARCH_RESULTS = 20;

    public const MAX_SEARCH_TOKENS = 5;

    public const STUDENT_STATUSES = [
        'application_submitted',
        'current_student',
        'alumni',
        'former_student',
        'unknown',
    ];

    private const KNOWN_STUDENT_STATUSES = [
        'application_submitted',
        'current_student',
        'alumni',
        'former_student',
    ];

    private const US_STATE_CODES = [
        'AL', 'AK', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'FL', 'GA',
        'HI', 'ID', 'IL', 'IN', 'IA', 'KS', 'KY', 'LA', 'ME', 'MD',
        'MA', 'MI', 'MN', 'MS', 'MO', 'MT', 'NE', 'NV', 'NH', 'NJ',
        'NM', 'NY', 'NC', 'ND', 'OH', 'OK', 'OR', 'PA', 'RI', 'SC',
        'SD', 'TN', 'TX', 'UT', 'VT', 'VA', 'WA', 'WV', 'WI', 'WY',
        'DC',
    ];

    public function normalizeSearchQuery(string $query): array
    {
        $tokens = collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($query)) ?: [])
            ->map(fn (string $token) => trim($token))
            ->filter(fn (string $token) => $token !== '')
            ->values()
            ->all();
        $tokenCount = count($tokens);
        $state = null;
        $lastToken = end($tokens);

        if (is_string($lastToken) && in_array(strtoupper($lastToken), self::US_STATE_CODES, true)) {
            $state = strtoupper(array_pop($tokens));
        }

        return [
            'tokens' => $tokens,
            'token_count' => $tokenCount,
            'state' => $state,
        ];
    }

    public function search(array $search, int $limit): array
    {
        return Church::query()
            ->when($search['state'], fn (Builder $query, string $state) => $query->where('churches.address_state', $state))
            ->when($search['tokens'] !== [], function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    foreach ($search['tokens'] as $token) {
                        $like = '%'.$token.'%';
                        $query->where(function (Builder $match) use ($like): void {
                            $match->where('churches.name', 'like', $like)
                                ->orWhere('churches.address_city', 'like', $like)
                                ->orWhere('churches.address_state', 'like', $like)
                                ->orWhere('churches.address_zip', 'like', $like)
                                ->orWhereHas('seniorPastor', function (Builder $pastor) use ($like): void {
                                    $pastor->where('first_name', 'like', $like)
                                        ->orWhere('last_name', 'like', $like);
                                });
                        });
                    }
                });
            })
            ->with('seniorPastor:id,public_uuid,first_name,last_name')
            ->orderBy('churches.name')
            ->orderBy('churches.id')
            ->limit($limit)
            ->get()
            ->map(fn (Church $church) => $this->searchResource($church))
            ->all();
    }

    private function searchResource(Church $church): array
    {
        $this->ensurePublicUuid($church);
        if ($church->seniorPastor) {
            $this->ensurePublicUuid($church->seniorPastor);
        }

        return [
            'id' => $church->public_uuid,
            'name' => $church->name,
            'city' => $church->address_city,
            'state' => $church->address_state,
            'postal_code' => $church->address_zip,
            'senior_pastor' => $church->seniorPastor ? [
                'id' => $church->seniorPastor->public_uuid,
                'first_name' => $church->seniorPastor->first_name,
                'last_name' => $church->seniorPastor->last_name,
            ] : null,
        ];
    }

    public function paginate(array $filters): array
    {
        $filters = $this->normalizedFilters($filters);
        $cursor = isset($filters['cursor']) ? $this->decodeCursor($filters['cursor'], $filters) : null;
        $cursorId = $cursor['id'] ?? 0;
        $snapshotThrough = $cursor['snapshot_through'] ?? Carbon::now()->utc()->format('Y-m-d H:i:s');
        $churches = Church::query()
            ->when($filters['student_statuses'] !== [], function (Builder $query) use ($filters): void {
                $query->whereHas('homePeople.academicProfile', function (Builder $profile) use ($filters): void {
                    $statuses = $filters['student_statuses'];
                    $knownStatuses = array_values(array_intersect(self::KNOWN_STUDENT_STATUSES, $statuses));

                    $profile->where(function (Builder $statusQuery) use ($knownStatuses, $statuses): void {
                        if ($knownStatuses !== []) {
                            $statusQuery->whereIn('student_status', $knownStatuses);
                        }
                        if (in_array('unknown', $statuses, true)) {
                            $unknown = fn (Builder $query) => $query
                                ->whereNull('student_status')
                                ->orWhereNotIn('student_status', self::KNOWN_STUDENT_STATUSES);
                            $knownStatuses === []
                                ? $statusQuery->where($unknown)
                                : $statusQuery->orWhere($unknown);
                        }
                    });
                });
            })
            ->when($filters['updated_after'], function (Builder $query, string $updatedAfter): void {
                $query->where(function (Builder $updated) use ($updatedAfter): void {
                    $updated->where('churches.updated_at', '>=', $updatedAfter)
                        ->orWhereHas('seniorPastor', fn (Builder $pastor) => $pastor->where('updated_at', '>=', $updatedAfter));
                });
            })
            ->where('churches.updated_at', '<=', $snapshotThrough)
            ->where(function (Builder $query) use ($snapshotThrough): void {
                $query->whereNull('churches.senior_pastor_id')
                    ->orWhereHas('seniorPastor', fn (Builder $pastor) => $pastor->where('updated_at', '<=', $snapshotThrough));
            })
            ->where('churches.id', '>', $cursorId)
            ->with('seniorPastor')
            ->orderBy('churches.id')
            ->limit($filters['per_page'] + 1)
            ->get();

        $hasMore = $churches->count() > $filters['per_page'];
        $churches = $churches->take($filters['per_page']);
        $lastChurch = $churches->last();

        return [
            'items' => $churches->map(fn (Church $church) => $this->resource($church))->all(),
            'per_page' => $filters['per_page'],
            'next_cursor' => $hasMore && $lastChurch
                ? $this->encodeCursor($lastChurch->id, $snapshotThrough, $filters)
                : null,
            'has_more' => $hasMore,
            'snapshot_through' => Carbon::parse($snapshotThrough)->utc()->toIso8601String(),
        ];
    }

    public function show(string $publicUuid): array
    {
        $church = Church::query()
            ->where('public_uuid', $publicUuid)
            ->with('seniorPastor')
            ->first();

        if (! $church) {
            throw new ChurchIntegrationException(404, 'church_not_found', 'Church was not found.');
        }

        return $this->resource($church);
    }

    public function resource(Church $church): array
    {
        $church->loadMissing('seniorPastor');
        $this->ensurePublicUuid($church);
        if ($church->seniorPastor) {
            $this->ensurePublicUuid($church->seniorPastor);
        }

        $updatedAt = collect([$church->updated_at, $church->seniorPastor?->updated_at])
            ->filter()
            ->sortByDesc(fn ($date) => $date->getTimestamp())
            ->first();
        $payload = [
            'type' => 'church',
            'id' => $church->public_uuid,
            'name' => $church->name,
            'phone' => $church->phone,
            'email' => $church->email,
            'website' => $church->website,
            'address_street' => $church->address_street,
            'address_city' => $church->address_city,
            'address_state' => $church->address_state,
            'address_zip' => $church->address_zip,
            'senior_pastor' => $church->seniorPastor ? [
                'id' => $church->seniorPastor->public_uuid,
                'first_name' => $church->seniorPastor->first_name,
                'last_name' => $church->seniorPastor->last_name,
                'email' => $church->seniorPastor->email,
                'phone' => $church->seniorPastor->phone,
            ] : null,
            'updated_at' => $updatedAt?->utc()->toIso8601String(),
        ];

        return array_merge(
            array_slice($payload, 0, 2, true),
            ['source_revision' => $this->revision($payload)],
            array_slice($payload, 2, null, true)
        );
    }

    private function normalizedFilters(array $filters): array
    {
        return [
            'updated_after' => isset($filters['updated_after'])
                ? Carbon::parse($filters['updated_after'])->utc()->format('Y-m-d H:i:s')
                : null,
            'per_page' => (int) ($filters['per_page'] ?? config('integrations.maverick_academic_people.default_page_size')),
            'cursor' => $filters['cursor'] ?? null,
            'student_statuses' => array_values(array_filter(
                self::STUDENT_STATUSES,
                fn (string $status): bool => in_array($status, $filters['student_statuses'] ?? [], true),
            )),
        ];
    }

    private function encodeCursor(int $id, string $snapshotThrough, array $filters): string
    {
        $payload = $this->base64UrlEncode(json_encode([
            'version' => 1,
            'filters' => $this->filterHash($filters),
            'id' => $id,
            'snapshot_through' => $snapshotThrough,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $signature = hash_hmac('sha256', $payload, (string) config('app.key'));

        return $payload.'.'.$signature;
    }

    private function decodeCursor(string $cursor, array $filters): array
    {
        if (! preg_match('/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/', $cursor, $matches)) {
            throw new UnexpectedValueException('Malformed integration cursor.');
        }

        $expectedSignature = hash_hmac('sha256', $matches[1], (string) config('app.key'));
        if (! hash_equals($expectedSignature, $matches[2])) {
            throw new UnexpectedValueException('Invalid integration cursor signature.');
        }

        try {
            $decoded = json_decode($this->base64UrlDecode($matches[1]), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UnexpectedValueException('Invalid integration cursor payload.');
        }

        if (! is_array($decoded)
            || ($decoded['version'] ?? null) !== 1
            || ! is_int($decoded['id'] ?? null)
            || $decoded['id'] < 1
            || ! is_string($decoded['snapshot_through'] ?? null)
            || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $decoded['snapshot_through'])
            || ! is_string($decoded['filters'] ?? null)
            || ! hash_equals($this->filterHash($filters), $decoded['filters'])) {
            throw new UnexpectedValueException('Integration cursor does not match this query.');
        }

        return $decoded;
    }

    private function filterHash(array $filters): string
    {
        unset($filters['cursor']);

        return hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        if ($decoded === false) {
            throw new UnexpectedValueException('Invalid integration cursor encoding.');
        }

        return $decoded;
    }

    private function ensurePublicUuid(Church|Person $model): void
    {
        if ($model->public_uuid) {
            return;
        }

        $model->forceFill(['public_uuid' => (string) Str::uuid()])->saveQuietly();
    }

    private function revision(array $payload): string
    {
        return 'sha256:'.hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}

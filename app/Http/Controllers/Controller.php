<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Person;
use App\Models\SavedView;
use App\Models\SegmentScope;
use App\Models\Tag;
use App\Models\User;
use App\Services\CampaignEnrollmentService;
use App\Services\EmailBroadcasts\BroadcastAudienceService;
use App\Services\PersonHistoryRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    protected function authorizeSegmentAccess(Request $request, string $scope): void
    {
        abort_unless($request->user()?->canAccessSegment($scope), 403);
    }

    protected function authorizeSegmentEdit(Request $request, string $scope): void
    {
        abort_unless($request->user()?->canEditSegment($scope), 403);
    }

    protected function authorizePersonAccess(Request $request, Person $person): void
    {
        abort_unless($request->user()?->canAccessPerson($person), 403);
    }

    protected function authorizePersonProfileAccess(Request $request, Person $person, string $scope): void
    {
        abort_unless($request->user()?->canEditSegment($scope), 403);

        if ($person->exists) {
            $this->authorizePersonAccess($request, $person);
        }
    }

    protected function userCanAccessSavedViewResource(Request $request, string $resource): bool
    {
        $user = $request->user();

        if ($resource === 'campaign-members') {
            return (bool) $user?->canAccessSegment(SegmentScope::CAMPAIGNS)
                || ($user && Campaign::query()->whereHas('callers', fn (Builder $query) => $query->whereKey($user->id))->exists());
        }

        $scope = SegmentScope::resourceKeyToScope($resource);

        return ! $scope || (bool) $user?->canAccessSegment($scope);
    }

    protected function validateBulkApplyTagRequest(Request $request): array
    {
        return $request->validate([
            'selection_mode' => ['required', Rule::in(['explicit', 'all'])],
            'bulk_tag_id' => ['required', 'integer', Rule::exists('tags', 'id')->where('status', Tag::STATUS_ACTIVE)],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'exclude_ids' => ['nullable', 'array'],
            'exclude_ids.*' => ['integer'],
        ]);
    }

    /**
     * The people a bulk action applies to: the explicitly selected ids, or
     * everyone matching the list's filters minus any excluded ids.
     */
    protected function bulkSelectionQuery(Request $request, Builder $query, \Closure $applyFilters): Builder
    {
        $request->validate([
            'selection_mode' => ['required', Rule::in(['explicit', 'all'])],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'exclude_ids' => ['nullable', 'array'],
            'exclude_ids.*' => ['integer'],
        ]);

        if ($request->input('selection_mode') === 'all') {
            $excludedIds = $this->selectedIds($request, 'exclude_ids');

            return ($applyFilters($query) ?? $query)
                ->when($excludedIds->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($excludedIds->all()));
        }

        $ids = $this->selectedIds($request, 'ids');

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages(['selection' => 'Select at least one person.']);
        }

        return $query->whereKey($ids->all());
    }

    /**
     * Describes a bulk selection for a broadcast's audience card. In "all"
     * mode the list's active filter labels (as shown in its filter chips and
     * print header) are posted with the selection.
     *
     * @return list<string>
     */
    protected function bulkBroadcastSummary(Request $request): array
    {
        if ($request->input('selection_mode') !== 'all') {
            $count = $this->selectedIds($request, 'ids')->count();

            return [number_format($count).' selected '.($count === 1 ? 'person' : 'people')];
        }

        $summary = collect((array) $request->input('filter_labels', []))
            ->filter(fn (mixed $label) => is_string($label))
            ->map(fn (string $label) => trim(mb_substr($label, 0, 255)))
            ->filter(fn (string $label) => $label !== '')
            ->unique()
            ->take(25)
            ->values();

        if ($summary->isEmpty()) {
            $summary->push('All matching people');
        }

        $excludedCount = $this->selectedIds($request, 'exclude_ids')->count();

        if ($excludedCount > 0) {
            $summary->push('Excluded '.number_format($excludedCount));
        }

        return $summary->all();
    }

    protected function startBroadcast(Request $request, string $source, array $summary, Builder $query): RedirectResponse
    {
        try {
            $broadcast = app(BroadcastAudienceService::class)->createDraft($request->user(), $source, $summary, $query);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        $count = (int) $broadcast->recipient_count;

        return redirect()
            ->route('broadcasts.edit', $broadcast)
            ->with('status', 'Captured '.number_format($count).' '.($count === 1 ? 'person' : 'people').'. Choose a template, preview, and send a test.');
    }

    protected function selectedIds(Request $request, string $key): Collection
    {
        return collect($request->input($key, []))
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
    }

    protected function campaignEnrollmentOptions(Request $request): array
    {
        if (! $request->user()?->canEditSegment(SegmentScope::CAMPAIGNS)) {
            return ['campaignEnrollmentCampaigns' => collect(), 'campaignEnrollmentCallers' => collect()];
        }

        return [
            'campaignEnrollmentCampaigns' => Campaign::query()
                ->where('status', 'active')
                ->with(['stages' => fn ($query) => $query->where('is_active', true)])
                ->orderBy('name')
                ->get(),
            'campaignEnrollmentCallers' => User::query()->assignableCampaignStaff()->orderBy('name')->get(['id', 'name']),
        ];
    }

    protected function enrollPeopleInCampaign(Request $request, Builder $query, CampaignEnrollmentService $service): RedirectResponse
    {
        $this->authorizeSegmentEdit($request, SegmentScope::CAMPAIGNS);
        $validated = $request->validate([
            'selection_mode' => ['required', Rule::in(['explicit', 'all'])],
            'campaign_id' => ['required', 'integer', Rule::exists('campaigns', 'id')->where('status', 'active')],
            'campaign_stage_id' => ['required', 'integer', 'exists:campaign_stages,id'],
            'campaign_caller_id' => ['nullable', 'integer', 'exists:users,id'],
            'ids' => ['nullable', 'array'], 'ids.*' => ['integer'],
            'exclude_ids' => ['nullable', 'array'], 'exclude_ids.*' => ['integer'],
        ]);
        $campaign = Campaign::findOrFail((int) $validated['campaign_id']);
        $stage = $campaign->stages()->where('is_active', true)->findOrFail((int) $validated['campaign_stage_id']);
        $caller = filled($validated['campaign_caller_id'] ?? null)
            ? User::query()->assignableCampaignStaff()->findOrFail((int) $validated['campaign_caller_id'])
            : null;
        $result = $service->enroll($query, $campaign, $stage, $caller, $request->user());

        return back()->with('status', $service->status($result));
    }

    protected function applyBulkTagToPeople(Builder $query, Tag $tag, ?User $user = null): int
    {
        $updated = 0;

        $query
            ->select('people.id')
            ->distinct()
            ->reorder('people.id')
            ->chunkById(500, function ($people) use ($tag, $user, &$updated): void {
                $timestamp = now();
                $personIds = $people->pluck('id')->map(fn (mixed $id) => (int) $id);
                $existingIds = DB::table('taggables')
                    ->where('tag_id', $tag->id)
                    ->where('taggable_type', Person::class)
                    ->whereIn('taggable_id', $personIds)
                    ->pluck('taggable_id')
                    ->map(fn (mixed $id) => (int) $id);
                $newIds = $personIds->diff($existingIds)->values();
                $rows = $people
                    ->pluck('id')
                    ->map(fn (mixed $id) => [
                        'tag_id' => $tag->id,
                        'taggable_type' => Person::class,
                        'taggable_id' => (int) $id,
                        'source' => 'bulk',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ])
                    ->all();

                if ($rows !== []) {
                    DB::table('taggables')->insertOrIgnore($rows);
                }

                Person::query()
                    ->whereKey($newIds->all())
                    ->get()
                    ->each(fn (Person $person) => app(PersonHistoryRecorder::class)->record(
                        $person,
                        'tags_updated',
                        $tag->name.' tag was applied in bulk.',
                        'tags',
                        null,
                        $tag->name,
                        $tag,
                        $user,
                        'bulk',
                    ));

                $updated += $people->count();
            }, 'people.id', 'id');

        return $updated;
    }

    protected function applyBulkTagToProfiles(Builder $query, Tag $tag, string $profileClass, ?User $user = null): int
    {
        $updated = 0;

        $query
            ->select('people.id')
            ->distinct()
            ->reorder('people.id')
            ->chunkById(500, function ($people) use ($tag, $profileClass, $user, &$updated): void {
                $timestamp = now();
                $personIds = $people->pluck('id')->map(fn (mixed $id) => (int) $id);
                $profiles = $profileClass::query()
                    ->whereIn('person_id', $personIds)
                    ->get(['id', 'person_id']);
                $profileIds = $profiles->pluck('id')->map(fn (mixed $id) => (int) $id);
                $existingIds = DB::table('taggables')
                    ->where('tag_id', $tag->id)
                    ->where('taggable_type', $profileClass)
                    ->whereIn('taggable_id', $profileIds)
                    ->pluck('taggable_id')
                    ->map(fn (mixed $id) => (int) $id);
                $newProfileIds = $profileIds->diff($existingIds)->values();
                $newPersonIds = $profiles
                    ->whereIn('id', $newProfileIds->all())
                    ->pluck('person_id')
                    ->map(fn (mixed $id) => (int) $id);
                $rows = $profileIds
                    ->map(fn (int $id) => [
                        'tag_id' => $tag->id,
                        'taggable_type' => $profileClass,
                        'taggable_id' => $id,
                        'source' => 'bulk',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ])
                    ->all();

                if ($rows !== []) {
                    DB::table('taggables')->insertOrIgnore($rows);
                }

                Person::query()
                    ->whereKey($newPersonIds->all())
                    ->get()
                    ->each(fn (Person $person) => app(PersonHistoryRecorder::class)->record(
                        $person,
                        'tags_updated',
                        $tag->name.' profile tag was applied in bulk.',
                        'tags',
                        null,
                        $tag->name,
                        $tag,
                        $user,
                        'bulk',
                    ));

                $updated += $profiles->count();
            }, 'people.id', 'id');

        return $updated;
    }

    protected function bulkApplyTagStatus(Tag $tag, int $updated): string
    {
        return 'Applied '.$tag->name.' to '.number_format($updated).' '.($updated === 1 ? 'person' : 'people').'.';
    }

    protected function resolveCurrentView(Request $request, string $resource, array $ignoredQueryKeys = []): ?SavedView
    {
        if ($request->filled('view')) {
            return SavedView::query()
                ->visibleTo($request->user())
                ->where('resource', $resource)
                ->whereKey($request->integer('view'))
                ->first();
        }

        $meaningfulQuery = collect($request->query())
            ->except(array_merge(['page'], $ignoredQueryKeys))
            ->filter(fn (mixed $value) => $value !== null && $value !== '' && $value !== [])
            ->isNotEmpty();

        if ($meaningfulQuery) {
            return null;
        }

        return SavedView::query()
            ->where('user_id', $request->user()->id)
            ->where('resource', $resource)
            ->where('is_default', true)
            ->first();
    }

    protected function savedViewsFor(Request $request, string $resource)
    {
        return SavedView::query()
            ->visibleTo($request->user())
            ->where('resource', $resource)
            ->with('user:id,name')
            ->orderByRaw("visibility = 'private' desc")
            ->orderBy('name')
            ->get();
    }

    protected function resolveFilters(Request $request, array $defaults, ?SavedView $view = null): array
    {
        $viewFilters = $view?->filters ?? [];

        return collect($defaults)
            ->mapWithKeys(fn (mixed $default, string $key) => [
                $key => is_array($default)
                    ? $this->resolveArrayFilter($request->has($key) ? $request->input($key) : ($viewFilters[$key] ?? $default))
                    : ($request->has($key)
                        ? trim((string) $request->string($key))
                        : (string) ($viewFilters[$key] ?? $default)),
            ])
            ->all();
    }

    protected function resolveArrayFilter(mixed $value): array
    {
        return collect((array) $value)
            ->flatten()
            ->map(fn (mixed $item) => trim((string) $item))
            ->filter(fn (string $item) => $item !== '')
            ->unique()
            ->values()
            ->all();
    }

    protected function resolveColumns(Request $request, array $availableColumns, array $defaultColumns, ?SavedView $view = null): array
    {
        $requestedColumns = $request->has('columns')
            ? (array) $request->input('columns', [])
            : ($view?->columns ?? $defaultColumns);

        $columns = array_values(array_intersect($requestedColumns, array_keys($availableColumns)));

        return $columns === [] ? $defaultColumns : $columns;
    }

    protected function exportColumnOptions(array $groups): array
    {
        return collect($groups)
            ->map(fn (array $columns) => collect($columns)
                ->map(fn (array $column) => $column['label'])
                ->all())
            ->all();
    }

    protected function resolveExportColumns(Request $request, array $groups, array $defaultColumns): array
    {
        $availableColumns = $this->flattenExportColumns($groups);
        $requestedColumns = $request->has('export_columns')
            ? (array) $request->input('export_columns', [])
            : $defaultColumns;

        $keys = collect($requestedColumns)
            ->flatten()
            ->map(fn (mixed $column) => trim((string) $column))
            ->filter(fn (string $column) => $column !== '')
            ->unique()
            ->filter(fn (string $column) => array_key_exists($column, $availableColumns))
            ->values();

        if ($keys->isEmpty()) {
            $keys = collect($defaultColumns)
                ->filter(fn (string $column) => array_key_exists($column, $availableColumns))
                ->values();
        }

        if ($keys->isEmpty()) {
            $keys = collect(array_keys($availableColumns))->take(1)->values();
        }

        return $keys
            ->mapWithKeys(fn (string $column) => [$column => $availableColumns[$column]])
            ->all();
    }

    protected function streamCsvExport(Builder $query, array $columns, string $filename, callable $orderBy)
    {
        return response()->streamDownload(function () use ($query, $columns, $orderBy) {
            $output = fopen('php://output', 'w');

            fputcsv($output, collect($columns)->pluck('label')->all());

            $orderedQuery = $orderBy($query) ?? $query;
            $orderedQuery->chunk(500, function ($records) use ($output, $columns): void {
                foreach ($records as $record) {
                    fputcsv($output, collect($columns)
                        ->map(fn (array $column) => $this->csvValue($column['value']($record)))
                        ->all());
                }
            });

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    protected function csvAddress(?string $street, ?string $city, ?string $state, ?string $zip): string
    {
        return collect([
            $street,
            collect([
                $city,
                collect([$state, $zip])->filter()->join(' '),
            ])->filter()->join(', '),
        ])->filter()->join(', ');
    }

    protected function csvDate(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return filled($value) ? (string) $value : '';
    }

    protected function csvTitle(?string $value): string
    {
        return filled($value) ? str($value)->replace('_', ' ')->title()->toString() : '';
    }

    protected function csvYesNo(?bool $value): string
    {
        return $value === null ? '' : ($value ? 'Yes' : 'No');
    }

    protected function externalSourceId(object $record, string $source): string
    {
        return (string) ($this->externalSourceReference($record, $source)?->external_id ?? '');
    }

    protected function externalSourceLastSynced(object $record, string $source): string
    {
        return $this->csvDate($this->externalSourceReference($record, $source)?->last_synced_at);
    }

    protected function resolveSort(Request $request, array $sortableColumns, string $defaultColumn, string $defaultDirection = 'desc', ?SavedView $view = null): array
    {
        $viewSort = $view?->sort ?? [];
        $column = $request->has('sort') ? $request->string('sort')->toString() : ($viewSort['column'] ?? $defaultColumn);
        $direction = $request->has('direction') ? $request->string('direction')->toString() : ($viewSort['direction'] ?? $defaultDirection);

        if (! array_key_exists($column, $sortableColumns)) {
            $column = $defaultColumn;
        }

        if (! in_array($direction, ['asc', 'desc'], true)) {
            $direction = $defaultDirection;
        }

        return ['column' => $column, 'direction' => $direction];
    }

    protected function applySort(Builder $query, array $sort, array $sortableColumns): Builder
    {
        $definition = $sortableColumns[$sort['column']] ?? null;

        if (is_callable($definition)) {
            $definition($query, $sort['direction']);

            return $query;
        }

        foreach ((array) $definition as $column) {
            $query->orderBy($column, $sort['direction']);
        }

        return $query;
    }

    private function flattenExportColumns(array $groups): array
    {
        $columns = [];

        foreach ($groups as $group) {
            foreach ($group as $key => $definition) {
                $columns[$key] = $definition;
            }
        }

        return $columns;
    }

    private function csvValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            return collect($value)->filter()->join(', ');
        }

        return (string) $value;
    }

    private function externalSourceReference(object $record, string $source): ?object
    {
        if (method_exists($record, 'relationLoaded') && $record->relationLoaded('externalReferences')) {
            return $record->externalReferences->firstWhere('source', $source);
        }

        if (method_exists($record, 'externalReferences')) {
            return $record->externalReferences()->where('source', $source)->first();
        }

        return null;
    }

    protected function resolvePerPage(Request $request, ?SavedView $view = null): int
    {
        $perPage = $request->has('per_page')
            ? $request->integer('per_page', 50)
            : ($view?->per_page ?? (int) $this->tablePreferenceCookieValue($request, $this->tablePerPageCookieName($request), '50'));

        return in_array($perPage, [50, 100, 200], true) ? $perPage : 50;
    }

    protected function tablePreferenceCookieScope(Request $request): string
    {
        return (string) ($request->user()->id ?? 'guest');
    }

    protected function tablePreferenceCookieValue(Request $request, string $cookieName, string $default): string
    {
        $value = $request->cookie($cookieName);

        if (! is_string($value)) {
            return $default;
        }

        [$scope, $preference] = array_pad(explode(':', $value, 2), 2, null);

        return $scope === $this->tablePreferenceCookieScope($request) && is_string($preference)
            ? $preference
            : $default;
    }

    protected function tablePerPageCookieName(Request $request): string
    {
        return 'crm_table_per_page';
    }

    protected function tableDensityCookieName(Request $request, string $resource): string
    {
        return 'crm_table_density';
    }

    protected function resolveTableDensity(Request $request, string $resource): string
    {
        $density = $this->tablePreferenceCookieValue($request, $this->tableDensityCookieName($request, $resource), 'compact');

        return in_array($density, ['compact', 'comfortable'], true) ? $density : 'compact';
    }
}

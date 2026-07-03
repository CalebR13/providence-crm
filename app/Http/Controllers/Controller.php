<?php

namespace App\Http\Controllers;

use App\Models\SavedView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function resolveCurrentView(Request $request, string $resource): ?SavedView
    {
        if ($request->filled('view')) {
            return SavedView::query()
                ->visibleTo($request->user())
                ->where('resource', $resource)
                ->whereKey($request->integer('view'))
                ->first();
        }

        $meaningfulQuery = collect($request->query())
            ->except(['page'])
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

    protected function resolvePerPage(Request $request, ?SavedView $view = null): int
    {
        $perPage = $request->has('per_page')
            ? $request->integer('per_page', 50)
            : (int) $this->tablePreferenceCookieValue($request, $this->tablePerPageCookieName($request), '50');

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

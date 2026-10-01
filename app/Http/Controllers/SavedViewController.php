<?php

namespace App\Http\Controllers;

use App\Models\SavedView;
use App\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SavedViewController extends Controller
{
    private const RESOURCES = ['people', 'churches', 'recruiting', 'academic', 'ministry', 'guest-speakers', 'campaign-members', 'activities', 'events'];

    public function store(Request $request): RedirectResponse
    {
        $attributes = $this->validatedData($request);
        abort_unless($this->userCanAccessSavedViewResource($request, $attributes['resource']), 403);
        $this->authorizePublicView($request, $attributes['visibility']);

        $attributes['user_id'] = $request->user()->id;
        $attributes['is_default'] = (bool) ($attributes['is_default'] ?? false);

        if ($attributes['is_default']) {
            $this->clearDefault($request, $attributes['resource']);
        }

        $view = SavedView::create($attributes);

        return redirect($this->resourceUrl($view))
            ->with('status', 'View saved.');
    }

    public function update(Request $request, SavedView $savedView): RedirectResponse
    {
        abort_unless($savedView->isManageableBy($request->user()), 403);

        $attributes = $this->validatedData($request);
        abort_unless($this->userCanAccessSavedViewResource($request, $attributes['resource']), 403);
        $this->authorizePublicView($request, $attributes['visibility']);

        $attributes['is_default'] = $request->has('is_default')
            ? (bool) $attributes['is_default']
            : $savedView->is_default;

        if ($attributes['is_default']) {
            $this->clearDefault($request, $attributes['resource'], $savedView);
        }

        $savedView->update($attributes);

        return redirect($this->resourceUrl($savedView))
            ->with('status', 'View updated.');
    }

    public function destroy(Request $request, SavedView $savedView): RedirectResponse
    {
        abort_unless($savedView->isManageableBy($request->user()), 403);
        abort_unless($this->userCanAccessSavedViewResource($request, $savedView->resource), 403);

        $resource = $savedView->resource;
        $savedView->delete();

        return redirect()->route($this->routeName($resource))
            ->with('status', 'View deleted.');
    }

    public function duplicate(Request $request, SavedView $savedView): RedirectResponse
    {
        abort_unless($this->isVisibleTo($request, $savedView), 403);
        abort_unless($this->userCanAccessSavedViewResource($request, $savedView->resource), 403);

        $copy = $savedView->replicate(['is_default']);
        $copy->user_id = $request->user()->id;
        $copy->name = $savedView->name.' copy';
        $copy->visibility = 'private';
        $copy->is_default = false;
        $copy->save();

        return redirect($this->resourceUrl($copy))
            ->with('status', 'View duplicated.');
    }

    public function setDefault(Request $request, SavedView $savedView): RedirectResponse
    {
        abort_unless($this->isVisibleTo($request, $savedView), 403);
        abort_unless($this->userCanAccessSavedViewResource($request, $savedView->resource), 403);

        $this->clearDefault($request, $savedView->resource);

        if (! $savedView->isManageableBy($request->user())) {
            $savedView = SavedView::create([
                'user_id' => $request->user()->id,
                'resource' => $savedView->resource,
                'name' => $savedView->name,
                'visibility' => 'private',
                'filters' => $savedView->filters,
                'columns' => $savedView->columns,
                'sort' => $savedView->sort,
                'per_page' => $savedView->per_page,
                'is_default' => true,
            ]);
        } else {
            $savedView->update(['is_default' => true]);
        }

        return redirect($this->resourceUrl($savedView))
            ->with('status', 'Default view updated.');
    }

    public function apply(Request $request, SavedView $savedView): RedirectResponse
    {
        abort_unless($this->isVisibleTo($request, $savedView), 403);
        abort_unless($this->userCanAccessSavedViewResource($request, $savedView->resource), 403);

        return redirect($this->resourceUrl($savedView));
    }

    protected function validatedData(Request $request): array
    {
        return $request->validate([
            'resource' => ['required', Rule::in(self::RESOURCES)],
            'name' => ['required', 'string', 'max:120'],
            'visibility' => ['required', Rule::in(['private', 'public'])],
            'filters' => ['nullable', 'array'],
            'columns' => ['nullable', 'array'],
            'columns.*' => ['string', 'max:80'],
            'sort' => ['nullable', 'array'],
            'sort.column' => ['nullable', 'string', 'max:80'],
            'sort.direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['required', Rule::in(['50', '100', '200', 50, 100, 200])],
            'is_default' => ['nullable', 'boolean'],
        ]);
    }

    protected function resourceUrl(SavedView $savedView): string
    {
        $query = array_filter($savedView->filters ?? [], fn (mixed $value) => $value !== null && $value !== '' && $value !== []);
        $sort = $savedView->sort ?? [];

        $query['view'] = $savedView->id;

        if (! empty($savedView->columns)) {
            $query['columns'] = $savedView->columns;
        }

        if (! empty($sort['column'])) {
            $query['sort'] = $sort['column'];
            $query['direction'] = $sort['direction'] ?? 'asc';
        }

        return route($this->routeName($savedView->resource), $query);
    }

    protected function routeName(string $resource): string
    {
        return match ($resource) {
            'people' => 'people.index',
            'churches' => 'churches.index',
            'recruiting' => 'recruiting.index',
            'academic' => 'segments.academic.index',
            'ministry' => 'segments.ministry.index',
            'guest-speakers' => 'segments.guest-speakers.index',
            'campaign-members' => 'campaign-members.index',
            'activities' => 'activities.index',
            'events' => 'events.index',
        };
    }

    protected function isVisibleTo(Request $request, SavedView $savedView): bool
    {
        return $savedView->visibility === 'public' || $savedView->user_id === $request->user()->id;
    }

    protected function clearDefault(Request $request, string $resource, ?SavedView $except = null): void
    {
        SavedView::query()
            ->where('user_id', $request->user()->id)
            ->where('resource', $resource)
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->update(['is_default' => false]);
    }

    private function authorizePublicView(Request $request, string $visibility): void
    {
        if ($visibility === 'public') {
            abort_unless($request->user()->can(PermissionCatalog::SHARED_VIEWS_PUBLISH), 403);
        }
    }
}

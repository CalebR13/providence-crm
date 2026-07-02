<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TagController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['', ...Tag::statuses()])],
            'sort' => ['nullable', Rule::in(['name', 'records', 'updated'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $search = trim($filters['search'] ?? '');
        $status = $request->has('status') ? ($filters['status'] ?? '') : Tag::STATUS_ACTIVE;
        $sort = $filters['sort'] ?? 'name';
        $direction = $filters['direction'] ?? 'asc';

        $tags = Tag::query()
            ->select('tags.*')
            ->selectSub(function ($query): void {
                $query->from('taggables')
                    ->selectRaw('count(*)')
                    ->whereColumn('taggables.tag_id', 'tags.id');
            }, 'records_count')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($sort === 'records', fn ($query) => $query->orderBy('records_count', $direction), fn ($query) => $query
                ->when($sort === 'updated', fn ($query) => $query->orderBy('updated_at', $direction), fn ($query) => $query->orderBy('name', $direction)))
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        return view('admin.settings.tags.index', [
            'tags' => $tags,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'sort' => $sort,
            'direction' => $direction,
            'statuses' => Tag::statuses(),
        ]);
    }

    public function updateStatus(Request $request, Tag $tag): RedirectResponse|View
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(Tag::statuses())],
        ]);

        $tag->forceFill([
            'status' => $validated['status'],
        ])->save();

        if ($this->isHtmx($request)) {
            return $this->tagRow($tag);
        }

        return back()->with('status', 'Tag updated.');
    }

    public function update(Request $request, Tag $tag): RedirectResponse|View
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', Rule::in(Tag::statuses())],
            'close_drawer' => ['nullable', 'boolean'],
        ]);

        $updates = [
            'name' => trim($validated['name']),
            'description' => filled($validated['description'] ?? null) ? trim($validated['description']) : null,
        ];

        if (isset($validated['status'])) {
            $updates['status'] = $validated['status'];
        }

        $tag->update($updates);

        if ($this->isHtmx($request)) {
            return view('admin.settings.tags._update-response', [
                'tag' => $this->tagWithRecordCount($tag),
            ]);
        }

        return back()->with('status', 'Tag renamed.');
    }

    public function row(Tag $tag): View
    {
        return $this->tagRow($tag);
    }

    public function drawerEdit(Tag $tag): View
    {
        return view('admin.settings.tags._drawer-edit', [
            'tag' => $this->tagWithRecordCount($tag),
            'statuses' => Tag::statuses(),
        ]);
    }

    public function destroy(Tag $tag): RedirectResponse
    {
        if (DB::table('taggables')->where('tag_id', $tag->id)->exists()) {
            return back()->withErrors(['tag' => 'Tags can only be deleted when no records are using them.']);
        }

        $tag->delete();

        return back()->with('status', 'Tag deleted.');
    }

    private function tagRow(Tag $tag): View
    {
        return view('admin.settings.tags._row', [
            'tag' => $this->tagWithRecordCount($tag),
        ]);
    }

    private function tagWithRecordCount(Tag $tag): Tag
    {
        return Tag::query()
            ->select('tags.*')
            ->selectSub(function ($query): void {
                $query->from('taggables')
                    ->selectRaw('count(*)')
                    ->whereColumn('taggables.tag_id', 'tags.id');
            }, 'records_count')
            ->findOrFail($tag->id);
    }

    private function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}

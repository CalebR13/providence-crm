<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ActivityTypeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['', ...ActivityType::statuses()])],
            'sort' => ['nullable', Rule::in(['name', 'records', 'updated'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $search = trim($filters['search'] ?? '');
        $status = $request->has('status') ? ($filters['status'] ?? '') : ActivityType::STATUS_ACTIVE;
        $sort = $filters['sort'] ?? 'name';
        $direction = $filters['direction'] ?? 'asc';

        $activityTypes = ActivityType::query()
            ->select('activity_types.*')
            ->selectSub(function ($query): void {
                $query->from('activities')
                    ->selectRaw('count(*)')
                    ->whereColumn('activities.type', 'activity_types.slug');
            }, 'records_count')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy('category')
            ->when($sort === 'records', fn ($query) => $query->orderBy('records_count', $direction), fn ($query) => $query
                ->when($sort === 'updated', fn ($query) => $query->orderBy('updated_at', $direction), fn ($query) => $query->orderBy('name', $direction)))
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        return view('admin.settings.activity-types.index', [
            'activityTypes' => $activityTypes,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'sort' => $sort,
            'direction' => $direction,
            'statuses' => ActivityType::statuses(),
            'categories' => ActivityType::categories(),
        ]);
    }

    public function store(Request $request): RedirectResponse|View
    {
        $activityType = ActivityType::create($this->validatedData($request));

        if ($this->isHtmx($request)) {
            return view('admin.settings.activity-types._store-response', [
                'activityType' => $this->activityTypeWithRecordCount($activityType),
            ]);
        }

        return back()->with('status', 'Activity type created.');
    }

    public function updateStatus(Request $request, ActivityType $activityType): RedirectResponse|View
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(ActivityType::statuses())],
        ]);

        $activityType->forceFill([
            'status' => $validated['status'],
        ])->save();

        if ($this->isHtmx($request)) {
            return $this->activityTypeRow($activityType);
        }

        return back()->with('status', 'Activity type updated.');
    }

    public function update(Request $request, ActivityType $activityType): RedirectResponse|View
    {
        $activityType->update($this->validatedData($request, $activityType, false));

        if ($this->isHtmx($request)) {
            return view('admin.settings.activity-types._update-response', [
                'activityType' => $this->activityTypeWithRecordCount($activityType),
            ]);
        }

        return back()->with('status', 'Activity type updated.');
    }

    public function row(ActivityType $activityType): View
    {
        return $this->activityTypeRow($activityType);
    }

    public function drawerCreate(): View
    {
        return view('admin.settings.activity-types._drawer-create', [
            'activityType' => new ActivityType(['status' => ActivityType::STATUS_ACTIVE, 'category' => 'activity']),
            'statuses' => ActivityType::statuses(),
            'categories' => ActivityType::categories(),
        ]);
    }

    public function drawerEdit(ActivityType $activityType): View
    {
        return view('admin.settings.activity-types._drawer-edit', [
            'activityType' => $this->activityTypeWithRecordCount($activityType),
            'statuses' => ActivityType::statuses(),
            'categories' => ActivityType::categories(),
        ]);
    }

    public function destroy(ActivityType $activityType): RedirectResponse
    {
        if (DB::table('activities')->where('type', $activityType->slug)->exists()) {
            return back()->withErrors(['activity_type' => 'Activity types can only be deleted when no activities are using them.']);
        }

        $activityType->delete();

        return back()->with('status', 'Activity type deleted.');
    }

    private function validatedData(Request $request, ?ActivityType $activityType = null, bool $includeSlug = true): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'category' => ['required', Rule::in(ActivityType::categories())],
            'status' => ['nullable', Rule::in(ActivityType::statuses())],
        ];

        if ($includeSlug) {
            $rules['slug'] = ['required', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique('activity_types', 'slug')->ignore($activityType)];
        }

        $validated = $request->validate($rules);

        $data = [
            'name' => trim($validated['name']),
            'description' => filled($validated['description'] ?? null) ? trim($validated['description']) : null,
            'category' => $validated['category'],
        ];

        if ($includeSlug) {
            $data['slug'] = str($validated['slug'])->lower()->toString();
        }

        if (isset($validated['status'])) {
            $data['status'] = $validated['status'];
        } elseif (! $activityType) {
            $data['status'] = ActivityType::STATUS_ACTIVE;
        }

        return $data;
    }

    private function activityTypeRow(ActivityType $activityType): View
    {
        return view('admin.settings.activity-types._row', [
            'activityType' => $this->activityTypeWithRecordCount($activityType),
        ]);
    }

    private function activityTypeWithRecordCount(ActivityType $activityType): ActivityType
    {
        return ActivityType::query()
            ->select('activity_types.*')
            ->selectSub(function ($query): void {
                $query->from('activities')
                    ->selectRaw('count(*)')
                    ->whereColumn('activities.type', 'activity_types.slug');
            }, 'records_count')
            ->findOrFail($activityType->id);
    }

    private function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}

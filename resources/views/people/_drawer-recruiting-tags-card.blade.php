@php
    $editing = $editing ?? false;
    $recruitingTagOptions = $recruitingTagOptions ?? collect();
    $profile = $person->recruitingProfile;
    $activeTags = $profile?->tags?->filter->isActive()->values() ?? collect();
    $inactiveTags = $profile?->tags?->reject->isActive()->values() ?? collect();
    $fieldId = 'person-field-recruiting-tags';
@endphp

<section id="{{ $fieldId }}" class="mt-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5 sm:col-span-2">
    @if ($editing)
        <form method="POST" action="{{ route('people.drawer.fields.update', [$person, 'recruiting_tags']) }}" hx-patch="{{ route('people.drawer.fields.update', [$person, 'recruiting_tags']) }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="space-y-4">
            @csrf
            <div class="flex items-center gap-2">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-sky-50 text-sky-700 ring-1 ring-sky-100"><x-lucide-tags class="h-4 w-4" /></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Edit Recruiting Tags</p>
                    <p class="text-xs text-slate-500">Apply or remove tags for this recruiting profile.</p>
                </div>
            </div>

            <x-multi-select-combobox
                open-direction="up"
                name="tag_ids"
                label="Recruiting Tags"
                :options="$recruitingTagOptions->map(fn ($tag) => ['value' => $tag->id, 'label' => $tag->name.($tag->isActive() ? '' : ' (Inactive)')])->all()"
                :selected="old('tag_ids', $profile?->tags?->pluck('id')->all() ?? [])"
                placeholder="Search recruiting tags..."
                empty-text="No recruiting tags match this search."
                :show-label="false"
            />
            <x-input-error :messages="$errors->get('tag_ids')" />
            <x-input-error :messages="$errors->get('tag_ids.*')" />

            <div class="flex items-center justify-end gap-2">
                <button type="button" hx-get="{{ route('people.drawer', ['person' => $person, 'snapshot' => 'recruiting']) }}" hx-select="#{{ $fieldId }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">Cancel</button>
                <button type="submit" class="rounded-lg bg-slate-950 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800">Save</button>
            </div>
        </form>
    @else
        <div class="flex items-start justify-between gap-3">
            <div class="flex min-w-0 items-center gap-2">
                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-700 ring-1 ring-sky-100"><x-lucide-tags class="h-4 w-4" /></span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Recruiting Tags</p>
                    <p class="text-xs text-slate-500">Profile-specific recruiting labels.</p>
                </div>
            </div>
            @if (auth()->user()?->can(App\Support\PermissionCatalog::PEOPLE_EDIT) && auth()->user()?->canEditSegment('recruiting'))<button type="button" hx-get="{{ route('people.drawer.fields.edit', [$person, 'recruiting_tags']) }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="shrink-0 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-400 transition hover:bg-slate-100 hover:text-sky-700 focus:bg-slate-100 focus:text-sky-700 focus:outline-none" aria-label="Edit recruiting tags">Edit</button>@endif
        </div>

        @if ($activeTags->isNotEmpty())
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach ($activeTags as $tag)
                    <span class="rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700 ring-1 ring-sky-100">{{ $tag->name }}</span>
                @endforeach
            </div>
        @else
            <p class="mt-4 rounded-xl bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-500">No active recruiting tags</p>
        @endif

        @if ($inactiveTags->isNotEmpty())
            <details class="mt-4 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                <summary class="cursor-pointer text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Show inactive recruiting tags</summary>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($inactiveTags as $tag)
                        <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-slate-500 ring-1 ring-slate-200">{{ $tag->name }} <span class="font-medium">Inactive</span></span>
                    @endforeach
                </div>
            </details>
        @endif
    @endif
</section>

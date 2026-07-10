<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>

<aside class="crm-drawer max-w-xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Tag Settings</p>
                <h3 class="text-xl font-semibold text-slate-950">Edit Tag</h3>
                <p class="mt-1 text-sm text-slate-500">Update how this tag is presented and documented.</p>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.tags.update', $tag) }}" hx-patch="{{ route('admin.settings.tags.update', $tag) }}" hx-target="#tag-row-{{ $tag->id }}" hx-swap="outerHTML" class="space-y-6 p-5">
        @csrf
        @method('PATCH')
        <input type="hidden" name="close_drawer" value="1">

        <section class="rounded-2xl border border-slate-200 p-4">
            <div>
                <x-input-label for="tag_name_{{ $tag->id }}" :value="'Name'" />
                <input id="tag_name_{{ $tag->id }}" name="name" value="{{ old('name', $tag->name) }}" class="crm-input" required autofocus>
            </div>

            <div class="mt-4">
                <x-input-label for="tag_description_{{ $tag->id }}" :value="'Description optional'" />
                <textarea id="tag_description_{{ $tag->id }}" name="description" rows="4" class="crm-textarea" placeholder="One sentence describing how this tag is used">{{ old('description', $tag->description) }}</textarea>
                <p class="mt-2 text-xs text-slate-500">Keep this short. It appears on the tag management page for admin context.</p>
            </div>

            <div class="mt-4">
                <x-input-label for="tag_type_{{ $tag->id }}" :value="'Scope'" />
                <select id="tag_type_{{ $tag->id }}" name="type" class="crm-select" required @disabled((int) $tag->records_count > 0)>
                    @foreach ($scopeLabels as $scope => $label)
                        <option value="{{ $scope }}" @selected(old('type', $tag->normalizedScope()) === $scope)>{{ $label }}</option>
                    @endforeach
                </select>
                @if ((int) $tag->records_count > 0)
                    <input type="hidden" name="type" value="{{ $tag->normalizedScope() }}">
                    <p class="mt-2 text-xs text-slate-500">Scope cannot be changed while records are using this tag.</p>
                @endif
            </div>

            <div class="mt-4">
                <x-input-label for="tag_status_{{ $tag->id }}" :value="'Status'" />
                <select id="tag_status_{{ $tag->id }}" name="status" class="crm-select">
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(old('status', $tag->status) === $status)>{{ str($status)->headline() }}</option>
                    @endforeach
                </select>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 p-4 text-sm">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Reference</p>
            <dl class="mt-4 grid gap-3 text-slate-700 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">Slug</dt>
                    <dd class="mt-1 font-medium text-slate-950">{{ $tag->slug }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">Records</dt>
                    <dd class="mt-1 font-medium text-slate-950">{{ number_format($tag->records_count) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">Updated</dt>
                    <dd class="mt-1 font-medium text-slate-950">{{ $tag->updated_at?->format('M j, Y') }}</dd>
                </div>
            </dl>
        </section>

        <div class="flex flex-wrap justify-end gap-3">
            <button type="button" class="crm-button-secondary" onclick="window.crmDrawers?.closeRecordDrawer()">Cancel</button>
            <button type="submit" class="crm-button-primary">Save Tag</button>
        </div>
    </form>
</aside>

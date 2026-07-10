<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>

<aside class="crm-drawer max-w-xl">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Tag Settings</p>
                <h3 class="text-xl font-semibold text-slate-950">Add Tag</h3>
                <p class="mt-1 text-sm text-slate-500">Create a tag for filtering and organizing records.</p>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.tags.store') }}" hx-post="{{ route('admin.settings.tags.store') }}" hx-target="#tag-settings-rows" hx-swap="beforeend" class="space-y-6 p-5">
        @csrf

        <section class="rounded-2xl border border-slate-200 p-4">
            <div>
                <x-input-label for="tag_name_new" :value="'Name'" />
                <input id="tag_name_new" name="name" value="{{ old('name', $tag->name) }}" class="crm-input" required autofocus>
            </div>

            <div class="mt-4">
                <x-input-label for="tag_slug_new" :value="'Slug optional'" />
                <input id="tag_slug_new" name="slug" value="{{ old('slug', $tag->slug) }}" class="crm-input" placeholder="auto-generated-from-name">
                <p class="mt-2 text-xs text-slate-500">Leave blank to generate one from the name. Use lowercase letters, numbers, dashes, or underscores.</p>
            </div>

            <div class="mt-4">
                <x-input-label for="tag_description_new" :value="'Description optional'" />
                <textarea id="tag_description_new" name="description" rows="4" class="crm-textarea" placeholder="One sentence describing how this tag is used">{{ old('description', $tag->description) }}</textarea>
                <p class="mt-2 text-xs text-slate-500">Keep this short. It appears on the tag management page for admin context.</p>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="tag_type_new" :value="'Scope'" />
                    <select id="tag_type_new" name="type" class="crm-select" required>
                        @foreach ($scopeLabels as $scope => $label)
                            <option value="{{ $scope }}" @selected(old('type', $tag->normalizedScope()) === $scope)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <x-input-label for="tag_status_new" :value="'Status'" />
                    <select id="tag_status_new" name="status" class="crm-select">
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(old('status', $tag->status) === $status)>{{ str($status)->headline() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </section>

        <div class="flex flex-wrap justify-end gap-3">
            <button type="button" class="crm-button-secondary" onclick="window.crmDrawers?.closeRecordDrawer()">Cancel</button>
            <button type="submit" class="crm-button-primary">Add Tag</button>
        </div>
    </form>
</aside>

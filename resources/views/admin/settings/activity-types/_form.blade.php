<section class="rounded-2xl border border-slate-200 p-4">
    <div>
        <x-input-label for="activity_type_name_{{ $activityType->id ?: 'new' }}" :value="'Name'" />
        <input id="activity_type_name_{{ $activityType->id ?: 'new' }}" name="name" value="{{ old('name', $activityType->name) }}" class="crm-input" required autofocus>
    </div>

    @if ($includeSlug)
        <div class="mt-4">
            <x-input-label for="activity_type_slug_new" :value="'Slug'" />
            <input id="activity_type_slug_new" name="slug" value="{{ old('slug', $activityType->slug) }}" class="crm-input" placeholder="example_type" required>
            <p class="mt-2 text-xs text-slate-500">This is the value stored on activity records. Use lowercase letters, numbers, dashes, or underscores.</p>
        </div>
    @endif

    <div class="mt-4">
        <x-input-label for="activity_type_description_{{ $activityType->id ?: 'new' }}" :value="'Description optional'" />
        <textarea id="activity_type_description_{{ $activityType->id ?: 'new' }}" name="description" rows="4" class="crm-textarea" placeholder="One sentence describing when this type is used">{{ old('description', $activityType->description) }}</textarea>
        <p class="mt-2 text-xs text-slate-500">Keep this short. It appears on the activity type management page for admin context.</p>
    </div>

    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div>
            <x-input-label for="activity_type_category_{{ $activityType->id ?: 'new' }}" :value="'Category'" />
            <select id="activity_type_category_{{ $activityType->id ?: 'new' }}" name="category" class="crm-select" required>
                @foreach ($categories as $category)
                    <option value="{{ $category }}" @selected(old('category', $activityType->category) === $category)>{{ str($category)->headline() }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <x-input-label for="activity_type_status_{{ $activityType->id ?: 'new' }}" :value="'Status'" />
            <select id="activity_type_status_{{ $activityType->id ?: 'new' }}" name="status" class="crm-select">
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(old('status', $activityType->status) === $status)>{{ str($status)->headline() }}</option>
                @endforeach
            </select>
        </div>
    </div>
</section>

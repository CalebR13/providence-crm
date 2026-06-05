@csrf

@php($selectedRoles = collect(old('roles', $person->roles ?? []))->all())

<div class="grid gap-6 md:grid-cols-2">
    <div>
        <x-input-label for="first_name" :value="'First name'" />
        <input id="first_name" name="first_name" type="text" value="{{ old('first_name', $person->first_name) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('first_name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="last_name" :value="'Last name'" />
        <input id="last_name" name="last_name" type="text" value="{{ old('last_name', $person->last_name) }}" class="crm-input" required>
        <x-input-error :messages="$errors->get('last_name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="title" :value="'Title'" />
        <input id="title" name="title" type="text" value="{{ old('title', $person->title) }}" class="crm-input">
        <x-input-error :messages="$errors->get('title')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="gender" :value="'Gender'" />
        <input id="gender" name="gender" type="text" value="{{ old('gender', $person->gender) }}" class="crm-input">
        <x-input-error :messages="$errors->get('gender')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <x-input-label :value="'Roles'" />
        <div class="mt-3 grid gap-3 rounded-2xl border border-slate-200 p-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($roles as $role)
                <label class="flex items-center gap-3 text-sm text-slate-700">
                    <input type="checkbox" name="roles[]" value="{{ $role }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(in_array($role, $selectedRoles, true))>
                    <span>{{ $role }}</span>
                </label>
            @endforeach
        </div>
        <x-input-error :messages="$errors->get('roles')" class="mt-2" />
        <x-input-error :messages="$errors->get('roles.*')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="relationship_status" :value="'Relationship status'" />
        <select id="relationship_status" name="relationship_status" class="crm-select" required>
            @foreach ($relationshipStatuses as $status)
                <option value="{{ $status }}" @selected(old('relationship_status', $person->relationship_status) === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('relationship_status')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="completion_status" :value="'Completion status'" />
        <select id="completion_status" name="completion_status" class="crm-select">
            <option value="">No completion status</option>
            @foreach ($completionStatuses as $status)
                <option value="{{ $status }}" @selected(old('completion_status', $person->completion_status) === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('completion_status')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="recruiting_status" :value="'Recruiting status'" />
        <select id="recruiting_status" name="recruiting_status" class="crm-select">
            <option value="">No recruiting status</option>
            @foreach ($recruitingStatuses as $status)
                <option value="{{ $status }}" @selected(old('recruiting_status', $person->recruiting_status) === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('recruiting_status')" class="mt-2" />
    </div>

    <div>
        <label class="flex items-center gap-3 rounded-2xl border border-slate-200 px-4 py-3 text-sm font-medium text-slate-700">
            <input type="hidden" name="campus_visit" value="0">
            <input type="checkbox" name="campus_visit" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('campus_visit', $person->campus_visit))>
            <span>Completed campus visit</span>
        </label>
        <x-input-error :messages="$errors->get('campus_visit')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="church_id" :value="'Church connection'" />
        <select id="church_id" name="church_id" class="crm-select">
            <option value="">No church selected</option>
            @foreach ($churches as $church)
                <option value="{{ $church->id }}" @selected((string) old('church_id', $person->church_id) === (string) $church->id)>{{ $church->name }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('church_id')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="email" :value="'Email'" />
        <input id="email" name="email" type="email" value="{{ old('email', $person->email) }}" class="crm-input">
        <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="phone" :value="'Phone'" />
        <input id="phone" name="phone" type="text" value="{{ old('phone', $person->phone) }}" class="crm-input">
        <x-input-error :messages="$errors->get('phone')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="birthday" :value="'Birthday'" />
        <input id="birthday" name="birthday" type="date" value="{{ old('birthday', optional($person->birthday)->format('Y-m-d')) }}" class="crm-input">
        <x-input-error :messages="$errors->get('birthday')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="nationality" :value="'Nationality'" />
        <input id="nationality" name="nationality" type="text" value="{{ old('nationality', $person->nationality) }}" class="crm-input">
        <x-input-error :messages="$errors->get('nationality')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="hs_grad_year" :value="'High school grad year'" />
        <input id="hs_grad_year" name="hs_grad_year" type="number" min="1900" max="2100" value="{{ old('hs_grad_year', $person->hs_grad_year) }}" class="crm-input">
        <x-input-error :messages="$errors->get('hs_grad_year')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="pbc_grad_year" :value="'Providence grad year'" />
        <input id="pbc_grad_year" name="pbc_grad_year" type="number" min="1900" max="2100" value="{{ old('pbc_grad_year', $person->pbc_grad_year) }}" class="crm-input">
        <x-input-error :messages="$errors->get('pbc_grad_year')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="spouse_name" :value="'Spouse name'" />
        <input id="spouse_name" name="spouse_name" type="text" value="{{ old('spouse_name', $person->spouse_name) }}" class="crm-input">
        <x-input-error :messages="$errors->get('spouse_name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="maiden_name" :value="'Maiden name'" />
        <input id="maiden_name" name="maiden_name" type="text" value="{{ old('maiden_name', $person->maiden_name) }}" class="crm-input">
        <x-input-error :messages="$errors->get('maiden_name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="lead_type" :value="'Lead type'" />
        <input id="lead_type" name="lead_type" type="text" value="{{ old('lead_type', $person->lead_type) }}" class="crm-input">
        <x-input-error :messages="$errors->get('lead_type')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="lead_source" :value="'Lead source'" />
        <input id="lead_source" name="lead_source" type="text" value="{{ old('lead_source', $person->lead_source) }}" class="crm-input">
        <x-input-error :messages="$errors->get('lead_source')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <label class="flex items-center gap-3 rounded-2xl border border-slate-200 px-4 py-3 text-sm font-medium text-slate-700">
            <input type="hidden" name="mailing_list" value="0">
            <input type="checkbox" name="mailing_list" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('mailing_list', $person->mailing_list))>
            <span>Included on mailing list</span>
        </label>
        <x-input-error :messages="$errors->get('mailing_list')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <x-input-label for="location" :value="'Location'" />
        <input id="location" name="location" type="text" value="{{ old('location', $person->location) }}" class="crm-input">
        <x-input-error :messages="$errors->get('location')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <x-input-label for="personal_address" :value="'Personal address'" />
        <textarea id="personal_address" name="personal_address" rows="3" class="crm-textarea">{{ old('personal_address', $person->personal_address) }}</textarea>
        <x-input-error :messages="$errors->get('personal_address')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <x-input-label for="bio" :value="'Bio'" />
        <textarea id="bio" name="bio" rows="4" class="crm-textarea">{{ old('bio', $person->bio) }}</textarea>
        <x-input-error :messages="$errors->get('bio')" class="mt-2" />
    </div>

    <div class="md:col-span-2">
        <x-input-label for="notes" :value="'Notes'" />
        <textarea id="notes" name="notes" rows="5" class="crm-textarea">{{ old('notes', $person->notes) }}</textarea>
        <x-input-error :messages="$errors->get('notes')" class="mt-2" />
    </div>
</div>

<div class="mt-8 flex items-center gap-3">
    <button type="submit" class="crm-button-primary">{{ $submitLabel }}</button>
    <a href="{{ $cancelRoute }}" class="crm-button-secondary">Cancel</a>
</div>

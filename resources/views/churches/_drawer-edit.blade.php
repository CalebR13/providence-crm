<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>
<aside class="crm-drawer max-w-2xl" data-drawer-key="churches:{{ $church->id }}">
    <div class="sticky top-0 z-10 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Edit Church</p>
                <h3 class="text-xl font-semibold text-slate-950">{{ $church->display_name }}</h3>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>
    </div>

    <div class="p-5">
        <form
            id="church-edit-form-drawer"
            method="POST"
            action="{{ route('churches.update', $church) }}"
            hx-post="{{ route('churches.update', $church) }}"
            hx-target="#record-drawer"
            hx-swap="innerHTML"
            x-data="seniorPastorTransition(@js((string) $church->senior_pastor_id), @js((string) old('senior_pastor_id', $church->senior_pastor_id)), @js(old('senior_pastor_selected_name', '')), @js(old('senior_pastor_current_church_name', '')), @js(old('senior_pastor_current_role_label', '')), @js(old('senior_pastor_ministry_role', 'pastor')), @js(old('previous_senior_pastor_ministry_role', 'member')), @js((bool) old('previous_senior_pastor_changes_church')), @js((string) old('previous_senior_pastor_home_church_id', '')), @js((bool) old('senior_pastor_started_unknown')), @js((string) old('senior_pastor_transition_confirmed') === '1'), @js($errors->hasAny(['senior_pastor_transition_confirmed', 'senior_pastor_ministry_role', 'previous_senior_pastor_ministry_role', 'previous_senior_pastor_changes_church', 'previous_senior_pastor_home_church_id', 'senior_pastor_started_unknown', 'senior_pastor_started_year', 'senior_pastor_started_month', 'senior_pastor_started_day'])))"
            @search-select-selected="selectPastor($event)"
            @submit="submit($event)"
        >
            @method('PUT')
            @include('churches._form', [
                'submitLabel' => 'Save changes',
                'formId' => 'church-edit-form-drawer',
                'cancelRoute' => route('churches.show', $church),
                'cancelDrawerRoute' => route('churches.drawer', $church),
            ])
        </form>
    </div>
</aside>

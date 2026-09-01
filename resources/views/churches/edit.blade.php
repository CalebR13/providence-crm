<x-app-layout>
    <x-slot name="header">
        <h2 class="text-3xl font-semibold text-white">Edit church</h2>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <form
                id="church-edit-form"
                method="POST"
                action="{{ route('churches.update', $church) }}"
                x-data="seniorPastorTransition(@js((string) $church->senior_pastor_id), @js((string) old('senior_pastor_id', $church->senior_pastor_id)), @js(old('senior_pastor_selected_name', '')), @js(old('senior_pastor_current_church_name', '')), @js(old('senior_pastor_current_role_label', '')), @js(old('senior_pastor_ministry_role', 'pastor')), @js(old('previous_senior_pastor_ministry_role', 'member')), @js((bool) old('previous_senior_pastor_changes_church')), @js((string) old('previous_senior_pastor_home_church_id', '')), @js((bool) old('senior_pastor_started_unknown')), @js((string) old('senior_pastor_transition_confirmed') === '1'), @js($errors->hasAny(['senior_pastor_transition_confirmed', 'senior_pastor_ministry_role', 'previous_senior_pastor_ministry_role', 'previous_senior_pastor_changes_church', 'previous_senior_pastor_home_church_id', 'senior_pastor_started_unknown', 'senior_pastor_started_year', 'senior_pastor_started_month', 'senior_pastor_started_day'])))"
                @search-select-selected="selectPastor($event)"
                @submit="submit($event)"
            >
                @method('PUT')
                @include('churches._form', [
                    'submitLabel' => 'Save changes',
                    'formId' => 'church-edit-form',
                    'cancelRoute' => route('churches.show', $church),
                ])
            </form>
        </div>
    </div>
</x-app-layout>

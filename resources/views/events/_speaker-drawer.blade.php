@php
    $speaker = $speaker ?? null;
    $isEditing = $speaker !== null;
    $formAction = $isEditing ? route('event-speakers.update', $speaker) : route('events.speakers.store', $eventYear);
    $needsMinistryProfile = old('needs_ministry_profile') === '1';
@endphp

<div class="fixed inset-0 z-50 bg-slate-950/30" onclick="window.crmDrawers?.closeRecordDrawer()"></div>

<aside class="crm-drawer max-w-xl" @if ($isEditing) data-drawer-key="event-speakers:{{ $speaker->id }}" @endif>
    <div class="flex h-full flex-col">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Speakers</p>
                <h3 class="text-lg font-semibold text-slate-950">{{ $isEditing ? 'Edit Speaker' : 'Add Speaker' }}</h3>
            </div>
            <button type="button" class="crm-drawer-icon-button" onclick="window.crmDrawers?.closeRecordDrawer()" aria-label="Close drawer" title="Close (Esc)">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <form
            method="POST"
            action="{{ $formAction }}"
            @if ($isEditing) hx-patch="{{ $formAction }}" @else hx-post="{{ $formAction }}" @endif
            hx-target="#record-drawer"
            hx-swap="innerHTML"
            class="flex-1 overflow-y-auto p-5"
            x-data="{ selectedNeedsMinistryProfile: @js($needsMinistryProfile) }"
            @search-select-selected="if ($event.detail.name === 'person_id') { selectedNeedsMinistryProfile = $event.detail.needsMinistryProfile === '1'; $refs.needsMinistryProfile.value = selectedNeedsMinistryProfile ? '1' : '0'; if (! selectedNeedsMinistryProfile && $refs.ministryRole) $refs.ministryRole.value = ''; }"
            @input.capture="if ($event.target.matches('[data-search-select-input]')) { selectedNeedsMinistryProfile = false; $refs.needsMinistryProfile.value = '0'; if ($refs.ministryRole) $refs.ministryRole.value = ''; }"
        >
            @csrf
            @if ($isEditing)
                @method('PATCH')
            @endif

            <p class="text-sm text-slate-600">{{ $isEditing ? 'Update this event speaker or remove them from the event.' : 'Search ministry people first. If none match, you can select an existing person and create their ministry profile while adding them.' }}</p>

            <div class="mt-5 space-y-5">
                <x-person-search-select
                    name="person_id"
                    label="Speaker"
                    :selected="old('person_id', $speaker?->person_id)"
                    :search-url="route('search.event-speaker-people.options')"
                    :search-on-focus="false"
                    :allow-empty="false"
                    :autofocus="! $isEditing"
                    context-church="home"
                />
                <input type="hidden" name="needs_ministry_profile" value="{{ $needsMinistryProfile ? '1' : '0' }}" x-ref="needsMinistryProfile">

                <div x-show="selectedNeedsMinistryProfile" @if (! $needsMinistryProfile) style="display: none;" @endif>
                    <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-4">
                        <x-input-label for="speaker_ministry_role" :value="'Ministry role'" />
                        <select id="speaker_ministry_role" name="ministry_role" class="crm-select mt-2" x-ref="ministryRole" :required="selectedNeedsMinistryProfile">
                            <option value="">Select ministry role...</option>
                            @foreach ($speakerMinistryRoleOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('ministry_role') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-2 text-xs text-amber-800">This will create a ministry profile for the selected person when you add the speaker.</p>
                        <x-input-error :messages="$errors->get('ministry_role')" class="mt-2" />
                    </div>
                </div>

                <div>
                    <x-input-label for="speaker_status" :value="'Status'" />
                    <select id="speaker_status" name="status" class="crm-select" required>
                        @foreach ($speakerStatuses as $status)
                            <option value="{{ $status }}" @selected(old('status', $speaker?->status ?? 'potential') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('status')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="speaker_notes" :value="'Notes'" />
                    <textarea id="speaker_notes" name="notes" rows="3" class="crm-input">{{ old('notes', $speaker?->notes) }}</textarea>
                    <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                </div>
            </div>

            <div class="mt-5 flex items-center gap-3">
                <button type="submit" class="crm-button-primary">{{ $isEditing ? 'Save speaker' : 'Add speaker' }}</button>

                @if ($isEditing)
                    <button
                        type="button"
                        class="crm-button-secondary text-red-600 hover:text-red-700"
                        hx-delete="{{ route('event-speakers.destroy', $speaker) }}"
                        hx-confirm="Remove this speaker?"
                        hx-target="#record-drawer"
                        hx-swap="innerHTML"
                    >Remove speaker</button>
                @endif
            </div>
        </form>
    </div>
</aside>

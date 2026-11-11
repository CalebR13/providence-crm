<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Settings</h2>
            <p class="mt-2 text-sm text-slate-300">Manage CRM configuration and administrative tools.</p>
        </div>
    </x-slot>

    <x-admin.settings.layout active="general">
        <x-flash-message />

        <section class="crm-panel overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-5">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">General</p>
                <h3 class="mt-2 text-xl font-semibold text-slate-950">School year settings</h3>
                <p class="mt-1 max-w-2xl text-sm text-slate-500">This controls grade calculations from high school graduation year across recruiting and event attendance.</p>
            </div>

            <form method="POST" action="{{ route('admin.settings.general.update') }}" class="space-y-5 px-6 py-5">
                @csrf
                @method('PATCH')

                <div class="max-w-sm">
                    <x-input-label for="school_year_starts_on" :value="'New school year begins'" />
                    <input id="school_year_starts_on" name="school_year_starts_on" value="{{ old('school_year_starts_on', $schoolYearStartsOn) }}" class="crm-input" placeholder="08-01" required pattern="\d{2}-\d{2}">
                    <p class="mt-2 text-xs text-slate-500">Use MM-DD, such as 08-01. On and after this date, grades shift to the next school year.</p>
                    <x-input-error :messages="$errors->get('school_year_starts_on')" class="mt-2" />
                </div>

                <div class="max-w-2xl border-t border-slate-200 pt-5">
                    <x-input-label for="events_nwbbc_blocked_emails" :value="'Blocked events.nwbbc.com email values'" />
                    <textarea id="events_nwbbc_blocked_emails" name="events_nwbbc_blocked_emails" rows="8" class="crm-input" placeholder="n/a&#10;unknown@example.com">{{ old('events_nwbbc_blocked_emails', $eventsNwbbcBlockedEmails) }}</textarea>
                    <p class="mt-2 text-xs text-slate-500">One value per line. These exact values are ignored during events.nwbbc.com person matching so placeholders do not create false matches.</p>
                    <x-input-error :messages="$errors->get('events_nwbbc_blocked_emails')" class="mt-2" />
                </div>

                <div class="max-w-2xl border-t border-slate-200 pt-5">
                    <x-input-label for="broadcast_postal_address" :value="'Email broadcast postal address'" />
                    <textarea id="broadcast_postal_address" name="broadcast_postal_address" rows="3" class="crm-input" placeholder="Organization name&#10;Street address&#10;City, State ZIP">{{ old('broadcast_postal_address', $broadcastPostalAddress) }}</textarea>
                    <p class="mt-2 text-xs text-slate-500">Shown in the footer of every email broadcast, as anti-spam law requires. Broadcasts cannot be sent until this is set.</p>
                    <x-input-error :messages="$errors->get('broadcast_postal_address')" class="mt-2" />
                </div>

                <button type="submit" class="crm-button-primary">Save settings</button>
            </form>
        </section>
    </x-admin.settings.layout>
</x-app-layout>

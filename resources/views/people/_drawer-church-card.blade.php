@php
    $editing = $editing ?? false;
    $fieldId = 'person-field-church';
@endphp

<section id="{{ $fieldId }}" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-950/5">
    @if ($editing)
        <form
            method="POST"
            action="{{ route('people.drawer.fields.update', [$person, 'church']) }}"
            hx-patch="{{ route('people.drawer.fields.update', [$person, 'church']) }}"
            hx-target="#{{ $fieldId }}"
            hx-swap="outerHTML"
            x-data="{ initialChurchId: @js((string) $person->home_church_id), selectedChurchId: @js((string) old('home_church_id', $person->home_church_id)), changed() { return this.initialChurchId !== this.selectedChurchId } }"
            @search-select-selected="if ($event.detail.name === 'home_church_id') selectedChurchId = String($event.detail.value ?? '')"
            class="space-y-4"
        >
            @csrf
            <div class="flex items-center gap-2">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-church class="h-4 w-4" /></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Change Church</p>
                    <p class="text-xs text-slate-500">Update this person's primary church connection.</p>
                </div>
            </div>

            <x-church-search-select
                name="home_church_id"
                label="Primary church"
                :selected="old('home_church_id', $person->home_church_id)"
                empty-option="Unknown / No Church"
                :dense="true"
                :search-on-focus="false"
                :show-label="false"
            />

            <div x-show="changed()" x-transition class="space-y-3 rounded-2xl border border-amber-200 bg-amber-50 px-3 py-3" style="display: none;">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-amber-700">Is this history?</p>
                <label class="block rounded-xl bg-white px-3 py-2 text-xs text-slate-600 ring-1 ring-amber-100">
                    <input type="radio" name="affiliation_change_mode" value="correction" class="mr-1.5 border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('affiliation_change_mode', 'correction') !== 'history')>
                    <span class="font-semibold text-slate-950">Correcting a mistake</span>
                    <span class="block pl-5">Replace the church without keeping the old one.</span>
                </label>
                <label class="block rounded-xl bg-white px-3 py-2 text-xs text-slate-600 ring-1 ring-amber-100">
                    <input type="radio" name="affiliation_change_mode" value="history" class="mr-1.5 border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('affiliation_change_mode') === 'history')>
                    <span class="font-semibold text-slate-950">This person changed churches</span>
                    <span class="block pl-5">End the previous church and start a new current record.</span>
                </label>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <p class="crm-muted">New start date</p>
                        <div class="mt-1 grid grid-cols-3 gap-1.5">
                            <input name="affiliation_started_year" type="number" min="1800" max="2200" value="{{ old('affiliation_started_year') }}" placeholder="Year" class="crm-input-dense">
                            <select name="affiliation_started_month" class="crm-select-dense">
                                <option value="">Month</option>
                                @foreach (range(1, 12) as $month)
                                    <option value="{{ $month }}" @selected((string) old('affiliation_started_month') === (string) $month)>{{ \Illuminate\Support\Carbon::create(null, $month)->format('M') }}</option>
                                @endforeach
                            </select>
                            <input name="affiliation_started_day" type="number" min="1" max="31" value="{{ old('affiliation_started_day') }}" placeholder="Day" class="crm-input-dense">
                        </div>
                    </div>
                    <div>
                        <p class="crm-muted">Previous end date</p>
                        <label class="mt-1 flex items-center gap-1.5 text-[11px] font-semibold text-slate-500">
                            <input type="checkbox" name="previous_affiliation_ended_unknown" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('previous_affiliation_ended_unknown'))>
                            Unknown
                        </label>
                        <div class="mt-1 grid grid-cols-3 gap-1.5">
                            <input name="previous_affiliation_ended_year" type="number" min="1800" max="2200" value="{{ old('previous_affiliation_ended_year') }}" placeholder="Year" class="crm-input-dense">
                            <select name="previous_affiliation_ended_month" class="crm-select-dense">
                                <option value="">Month</option>
                                @foreach (range(1, 12) as $month)
                                    <option value="{{ $month }}" @selected((string) old('previous_affiliation_ended_month') === (string) $month)>{{ \Illuminate\Support\Carbon::create(null, $month)->format('M') }}</option>
                                @endforeach
                            </select>
                            <input name="previous_affiliation_ended_day" type="number" min="1" max="31" value="{{ old('previous_affiliation_ended_day') }}" placeholder="Day" class="crm-input-dense">
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2">
                <button type="button" hx-get="{{ route('people.drawer', $person) }}" hx-select="#{{ $fieldId }}" hx-target="#{{ $fieldId }}" hx-swap="outerHTML" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">Cancel</button>
                <button type="submit" class="rounded-lg bg-slate-950 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800">Save</button>
            </div>
        </form>
    @else
        <div class="flex items-start justify-between gap-3">
            <div class="flex min-w-0 items-center gap-2">
                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-church class="h-4 w-4" /></span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Church</p>
                    <p class="text-xs text-slate-500">Primary church connection.</p>
                </div>
            </div>
            <button type="button" hx-get="{{ route('people.drawer.church.modal.edit', $person) }}" hx-target="#person-drawer-modal" hx-swap="outerHTML" class="shrink-0 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-400 transition hover:bg-slate-100 hover:text-sky-700 focus:bg-slate-100 focus:text-sky-700 focus:outline-none" aria-label="Change church">Change</button>
        </div>

        <div class="mt-4 rounded-xl bg-slate-50 px-4 py-3">
            @if ($person->homeChurch)
                <a href="{{ route('churches.show', $person->homeChurch) }}" hx-get="{{ route('churches.drawer', $person->homeChurch) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="churches:{{ $person->homeChurch->id }}" class="font-semibold text-sky-700 hover:text-sky-800">{{ $person->homeChurch->display_name }}</a>
                <div
                    x-data="{ copied: null, async copy(value, key) { await navigator.clipboard.writeText(value); this.copied = key; setTimeout(() => { if (this.copied === key) this.copied = null }, 1200) } }"
                    class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-500"
                >
                    @if ($person->homeChurch->seniorPastor)
                        <a href="{{ route('people.show', $person->homeChurch->seniorPastor) }}" hx-get="{{ route('people.drawer', $person->homeChurch->seniorPastor) }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="people:{{ $person->homeChurch->seniorPastor->id }}" class="flex items-center gap-1.5 text-sky-700 hover:text-sky-800"><x-lucide-user class="h-3.5 w-3.5" /> Pastor {{ $person->homeChurch->seniorPastor->full_name }}</a>
                    @endif
                    @if ($person->homeChurch->formatted_phone)
                        <button type="button" @click="copy(@js($person->homeChurch->formatted_phone), 'phone')" class="flex items-center gap-1.5 text-left transition hover:text-sky-700" title="Copy phone number">
                            <x-lucide-phone class="h-3.5 w-3.5" />
                            {{ $person->homeChurch->formatted_phone }}
                            <span x-show="copied === 'phone'" x-transition class="font-semibold text-emerald-600" style="display: none;">Copied</span>
                        </button>
                    @endif
                    @if ($person->homeChurch->email)
                        <button type="button" @click="copy(@js($person->homeChurch->email), 'email')" class="flex items-center gap-1.5 text-left text-sky-700 transition hover:text-sky-800" title="Copy email address">
                            <x-lucide-mail class="h-3.5 w-3.5" />
                            {{ $person->homeChurch->email }}
                            <span x-show="copied === 'email'" x-transition class="font-semibold text-emerald-600" style="display: none;">Copied</span>
                        </button>
                    @endif
                    @if ($person->homeChurch->website)
                        <a href="{{ $person->homeChurch->website }}" target="_blank" rel="noopener" class="flex items-center gap-1.5 text-sky-700 hover:text-sky-800"><x-lucide-globe class="h-3.5 w-3.5" /> {{ preg_replace('/^https?:\/\//i', '', $person->homeChurch->website) }}</a>
                    @endif
                </div>
            @else
                <p class="font-semibold text-slate-950">Unassigned</p>
                <p class="mt-1 text-xs text-slate-500">No church is linked to this person yet.</p>
            @endif
        </div>
    @endif
</section>

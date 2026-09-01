<div id="person-drawer-modal">
    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/45 p-3 sm:p-4" onclick="if (event.target === this) document.getElementById('person-drawer-modal')?.replaceChildren()">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100"><x-lucide-church class="h-4 w-4" /></span>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-600">Change Church</p>
                        <h3 class="mt-1 text-lg font-semibold text-slate-950">{{ $person->full_name }}</h3>
                    </div>
                </div>
                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-950" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" aria-label="Close church form">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </div>

            <form
                method="POST"
                action="{{ $formAction }}"
                hx-patch="{{ $formAction }}"
                hx-target="#person-drawer-modal"
                hx-swap="outerHTML"
                x-data="{ initialChurchId: @js((string) $person->home_church_id), selectedChurchId: @js((string) old('home_church_id', $person->home_church_id)), changed() { return this.initialChurchId !== this.selectedChurchId } }"
                @search-select-selected="if ($event.detail.name === 'home_church_id') selectedChurchId = String($event.detail.value ?? '')"
                class="space-y-4 p-5"
            >
                @csrf
                @method('PATCH')

                <p class="text-sm text-slate-600">Update this person's primary church connection. If this is a real church move, preserve the previous affiliation as history.</p>

                <x-church-search-select name="home_church_id" label="Primary church" :selected="old('home_church_id', $person->home_church_id)" empty-option="Unknown / No Church" :search-on-focus="false" :inline-results="true" />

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

                <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                    <button type="button" onclick="document.getElementById('person-drawer-modal')?.replaceChildren()" class="crm-button-secondary">Cancel</button>
                    <button type="submit" class="crm-button-primary gap-2"><x-lucide-save class="h-4 w-4" />Save church</button>
                </div>
            </form>
        </div>
    </div>
</div>

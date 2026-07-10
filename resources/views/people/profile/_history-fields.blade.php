<details class="rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2 text-xs text-amber-900">
    <summary class="cursor-pointer font-semibold uppercase tracking-[0.12em] text-amber-700">Church / role history options</summary>
    <div class="mt-3 space-y-3">
        <div class="grid gap-2 sm:grid-cols-2">
            <label class="rounded-lg bg-white px-3 py-2 ring-1 ring-amber-100">
                <input type="radio" name="affiliation_change_mode" value="correction" class="mr-1.5 border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('affiliation_change_mode', 'correction') !== 'history')>
                <span class="font-semibold text-slate-950">Correction</span>
                <span class="block pl-5 text-slate-500">Replace the current value without keeping history.</span>
            </label>
            <label class="rounded-lg bg-white px-3 py-2 ring-1 ring-amber-100">
                <input type="radio" name="affiliation_change_mode" value="history" class="mr-1.5 border-slate-300 text-sky-600 focus:ring-sky-500" @checked(old('affiliation_change_mode') === 'history')>
                <span class="font-semibold text-slate-950">Real change</span>
                <span class="block pl-5 text-slate-500">End the old affiliation and start a new current one.</span>
            </label>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <p class="font-semibold uppercase tracking-[0.12em] text-slate-500">New start date</p>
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
                <p class="font-semibold uppercase tracking-[0.12em] text-slate-500">Previous end date</p>
                <label class="mt-1 flex items-center gap-1.5 font-semibold text-slate-600">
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
</details>

@props(['exportColumns' => []])

@if (! empty($exportColumns))
    <template x-teleport="body">
    <div x-show="selectionCount() > 0 && exportModalOpen" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 p-4" style="display: none;" @click.self="closeExportModal()" @keydown.escape.window="closeExportModal()">
        <div class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white text-sm text-slate-700 shadow-2xl shadow-slate-950/25">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-sky-600">Export CSV</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-950">Choose export columns</h3>
                    <p class="mt-1 text-sm text-slate-500">Visible table columns are pre-selected. ID is available but not selected by default.</p>
                </div>
                <button type="button" class="crm-toolbar-button shrink-0" @click="closeExportModal()" aria-label="Close export column chooser">Esc</button>
            </div>

            <div class="flex-1 overflow-y-auto p-5">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <p class="font-medium text-slate-600"><span x-text="selectedExportColumns.length"></span> columns selected for <span x-text="selectionCountText()"></span> selected records</p>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="crm-toolbar-button" @click="resetExportColumnsToVisible()">Visible columns</button>
                        <button type="button" class="crm-toolbar-button" @click="selectAllExportColumns()">Select all</button>
                        <button type="button" class="crm-toolbar-button" @click="selectedExportColumns = []">Clear</button>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($exportColumns as $group => $columns)
                        <section class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3">
                            <p class="mb-2 text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ $group }}</p>
                            <div class="space-y-1">
                                @foreach ($columns as $key => $label)
                                    <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 font-medium text-slate-700 transition hover:bg-white">
                                        <input type="checkbox" value="{{ $key }}" x-model="selectedExportColumns" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4">
                <p class="text-xs font-medium text-slate-500">Export columns only affect this CSV. They do not change the table view.</p>
                <div class="flex items-center gap-2">
                    <button type="button" class="crm-button-secondary" @click="closeExportModal()">Cancel</button>
                    <button type="button" class="crm-button-primary" :disabled="selectedExportColumns.length === 0" :class="selectedExportColumns.length === 0 ? 'cursor-not-allowed opacity-60' : ''" @click="submitExportCsv()">Export CSV</button>
                </div>
            </div>
        </div>
    </div>
    </template>
@endif

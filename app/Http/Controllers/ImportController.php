<?php

namespace App\Http\Controllers;

use App\Jobs\RunCodaProspectImport;
use App\Jobs\RunEventsNwbbcImport;
use App\Jobs\RunPipedriveImport;
use App\Models\Campaign;
use App\Models\Church;
use App\Models\EventYear;
use App\Models\ExternalReference;
use App\Models\ImportReviewItem;
use App\Models\ImportRun;
use App\Models\Person;
use App\Models\User;
use App\Services\CodaClient;
use App\Services\EventsBridgeSnapshotImporter;
use App\Services\EventsNwbbcClient;
use App\Support\PersonPhone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use ZipArchive;

class ImportController extends Controller
{
    public function index(): View
    {
        return view('import.events-nwbbc', $this->importViewData());
    }

    public function pipedriveIndex(): View
    {
        return view('import.pipedrive', $this->importViewData());
    }

    public function pipedriveEventAttendanceIndex(): View
    {
        return view('import.pipedrive-event-attendance', $this->importViewData());
    }

    public function interestCardsIndex(): View
    {
        return view('import.interest-cards', $this->importViewData());
    }

    public function codaProspectsIndex(): View
    {
        return view('import.coda-prospects', $this->importViewData());
    }

    public function eventsNwbbcRunsStatus(): View
    {
        return view('import._events-nwbbc-runs', $this->importViewData());
    }

    protected function importViewData(): array
    {
        $eventsNwbbcClient = app(EventsNwbbcClient::class);

        return [
            'activeTab' => 'interest-cards',
            'preview' => session('import.preview'),
            'result' => session('import.result'),
            'majors' => Person::MAJORS_OF_INTEREST,
            'pipedriveConfigured' => filled(config('services.pipedrive.api_key')),
            'eventsNwbbcConfigured' => $eventsNwbbcClient->configured(),
            'eventsNwbbcUsesV2' => $eventsNwbbcClient->usesV2Contract(),
            'eventsNwbbcEvents' => session('import.events_nwbbc.events', []),
            'eventsNwbbcLinkedEventIds' => $this->eventsNwbbcLinkedEventIds(),
            'eventsNwbbcLinkedEventYears' => $this->eventsNwbbcLinkedEventYears(),
            'pipedriveRuns' => ImportRun::query()
                ->where('type', 'pipedrive')
                ->latest()
                ->limit(10)
                ->get(),
            'pipedriveEventAttendanceRuns' => ImportRun::query()
                ->where('type', 'pipedrive_event_attendance')
                ->latest()
                ->limit(10)
                ->get(),
            'eventsNwbbcRuns' => ImportRun::query()
                ->where('type', 'events_nwbbc')
                ->withCount([
                    'reviewItems as pending_review_items_count' => fn ($query) => $query->where('status', 'pending'),
                    'reviewItems as approved_review_items_count' => fn ($query) => $query->where('status', 'approved'),
                    'reviewItems as skipped_review_items_count' => fn ($query) => $query->where('status', 'skipped'),
                ])
                ->latest()
                ->limit(10)
                ->get(),
            'codaConfigured' => app(CodaClient::class)->configured(),
            'campaignOptions' => Campaign::query()->orderByRaw("status = 'active' desc")->orderBy('name')->get(['id', 'name', 'status']),
            'codaRuns' => ImportRun::query()
                ->where('type', 'coda_prospects')
                ->withCount(['reviewItems as pending_review_items_count' => fn ($query) => $query->where('status', 'pending')])
                ->latest()
                ->limit(10)
                ->get(),
        ];
    }

    public function codaProspectsDryRun(Request $request): RedirectResponse
    {
        return $this->queueCodaProspects($request, true);
    }

    public function codaProspectsImportApproved(ImportRun $importRun): RedirectResponse
    {
        abort_unless($importRun->type === 'coda_prospects' && $importRun->mode === 'dry-run' && $importRun->status === 'completed', 404);
        if (! $importRun->archive_path || ! is_file($importRun->archive_path)) {
            return back()->withErrors(['source_file' => 'The reviewed Coda source snapshot is unavailable. Run a new dry run before importing.']);
        }
        $campaignId = (int) data_get($importRun->summary, 'campaign_id');
        $campaign = Campaign::query()->whereKey($campaignId)->whereIn('status', ['draft', 'active'])->first();
        if (! $campaign) {
            return back()->withErrors(['campaign_id' => 'The reviewed campaign is no longer available for import.']);
        }
        $alreadyQueued = ImportRun::query()
            ->where('type', 'coda_prospects')
            ->where('mode', 'import')
            ->where('summary->review_run_id', $importRun->id)
            ->whereNotIn('status', ['failed', 'canceled'])
            ->exists();
        if ($alreadyQueued) {
            return back()->withErrors(['source_file' => 'This reviewed Coda snapshot has already been queued or imported.']);
        }
        $run = ImportRun::create([
            'type' => 'coda_prospects',
            'mode' => 'import',
            'source' => $importRun->source,
            'status' => 'queued',
            'archive_path' => $importRun->archive_path,
            'started_by' => auth()->id(),
            'summary' => ['campaign_id' => $campaign->id, 'review_run_id' => $importRun->id],
            'output' => 'Queued Coda prospect import using review run #'.$importRun->id.'.',
        ]);
        RunCodaProspectImport::dispatch($run->id);

        return redirect()->route('import.coda-prospects.index')->with('status', 'Coda import queued.');
    }

    public function codaReviewItemUpdate(Request $request, ImportReviewItem $importReviewItem): RedirectResponse
    {
        abort_unless($importReviewItem->type === ImportReviewItem::TYPE_CODA_PROSPECT, 404);
        $importReviewItem->load('importRun');
        abort_unless($importReviewItem->importRun?->type === 'coda_prospects'
            && $importReviewItem->importRun->mode === 'dry-run'
            && $importReviewItem->importRun->status === 'completed'
            && ! $importReviewItem->applied_at, 404);
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['create_person', 'match_person', 'skip'])],
            'selected_person_id' => ['nullable', 'required_if:decision,match_person', 'integer', 'exists:people,id'],
            'selected_church_id' => ['nullable', 'integer', 'exists:churches,id'],
            'selected_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        if (filled($validated['selected_user_id'] ?? null)
            && ! User::query()->assignableCampaignStaff()->whereKey($validated['selected_user_id'])->exists()) {
            throw ValidationException::withMessages(['selected_user_id' => 'The selected caller is not active campaign staff.']);
        }
        $importReviewItem->update([
            'status' => $validated['decision'] === 'skip' ? 'skipped' : 'approved',
            'selected_action' => $validated['decision'],
            'selected_person_id' => $validated['decision'] === 'match_person' ? $validated['selected_person_id'] : null,
            'selected_church_id' => $validated['selected_church_id'] ?? null,
            'selected_user_id' => $validated['selected_user_id'] ?? null,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'applied_at' => null,
        ]);

        return back()->with('status', 'Coda review decision saved.');
    }

    public function preview(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tab' => ['required', Rule::in(['interest-cards'])],
            'csv_file' => ['required', 'file', 'mimes:csv,txt'],
        ]);

        $rows = $this->readCsv($request->file('csv_file')->getRealPath());
        $preview = $this->buildInterestCardPreview($rows);

        session()->forget('import.result');
        session(['import.preview' => array_merge($preview, ['tab' => $validated['tab']])]);

        return redirect()->route('import.interest-cards.index');
    }

    public function process(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tab' => ['required', Rule::in(['interest-cards'])],
        ]);

        $preview = session('import.preview');

        abort_unless($preview && $preview['tab'] === $validated['tab'], 422, 'Import preview expired. Please upload the CSV again.');

        $result = $this->importInterestCards($preview);

        session()->forget('import.preview');
        session(['import.result' => $result]);

        return redirect()->route('import.interest-cards.index');
    }

    public function pipedriveDryRun(Request $request): RedirectResponse
    {
        return $this->queuePipedriveImport(true, $request);
    }

    public function pipedriveProcess(Request $request): RedirectResponse
    {
        return $this->queuePipedriveImport(false, $request);
    }

    public function pipedriveEventAttendanceDryRun(Request $request): RedirectResponse
    {
        return $this->queuePipedriveImport(true, $request, 'pipedrive_event_attendance');
    }

    public function pipedriveEventAttendanceProcess(Request $request): RedirectResponse
    {
        return $this->queuePipedriveImport(false, $request, 'pipedrive_event_attendance');
    }

    public function eventsNwbbcLoad(EventsNwbbcClient $client): RedirectResponse
    {
        session()->forget(['import.preview', 'import.result']);

        if (! $client->configured()) {
            session(['import.result' => [
                'tab' => 'events-nwbbc',
                'mode' => 'load',
                'status' => 'error',
                'output' => 'EVENTS_NWBBC_URL and EVENTS_NWBBC_API_KEY must be configured before loading events.',
            ]]);

            return redirect()->route('import.index');
        }

        try {
            $events = $client->events();
        } catch (\Throwable $exception) {
            session(['import.result' => [
                'tab' => 'events-nwbbc',
                'mode' => 'load',
                'status' => 'error',
                'output' => 'Unable to load events from events.nwbbc.com: '.$exception->getMessage(),
            ]]);

            return redirect()->route('import.index');
        }

        session([
            'import.events_nwbbc.events' => $events,
            'import.result' => [
                'tab' => 'events-nwbbc',
                'mode' => 'load',
                'status' => 'success',
                'output' => 'Loaded '.number_format(count($events)).' event(s) from events.nwbbc.com.',
            ],
        ]);

        return redirect()->route('import.index');
    }

    public function eventsNwbbcDryRun(Request $request, EventsNwbbcClient $client): RedirectResponse
    {
        return $this->queueEventsNwbbcImport(true, $request, $client);
    }

    public function eventsNwbbcProcess(Request $request, EventsNwbbcClient $client): RedirectResponse
    {
        if ($client->usesV2Contract()) {
            return back()->withErrors(['event_ids' => 'Events v2 syncs must start from a completed dry run. Apply approved decisions from its run drawer.']);
        }

        return $this->queueEventsNwbbcImport(false, $request, $client);
    }

    public function pipedriveRunDrawer(ImportRun $importRun): View
    {
        abort_unless($this->isImportRunTypeSupported($importRun->type), 404);

        if (in_array($importRun->type, ['events_nwbbc', 'coda_prospects'], true)) {
            $importRun->load([
                'reviewItems' => fn ($query) => $query->orderBy('status')->orderBy('id'),
                'reviewItems.selectedPerson.homeChurch',
                'reviewItems.selectedChurch',
                'reviewItems.selectedUser',
            ]);
        }

        return view('import._pipedrive-run-drawer', [
            'run' => $importRun,
        ]);
    }

    public function eventsNwbbcReviewItemUpdate(Request $request, ImportReviewItem $importReviewItem): RedirectResponse
    {
        $importReviewItem->load('importRun');

        abort_unless(in_array($importReviewItem->type, [ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON, ImportReviewItem::TYPE_EVENTS_NWBBC_CHURCH], true)
            && $importReviewItem->importRun?->type === 'events_nwbbc'
            && $importReviewItem->importRun->mode === 'dry-run'
            && $importReviewItem->importRun->status === 'completed'
            && ! $importReviewItem->applied_at, 404);

        $isChurch = $importReviewItem->type === ImportReviewItem::TYPE_EVENTS_NWBBC_CHURCH;
        $validated = $request->validate($isChurch ? [
            'decision' => ['required', Rule::in(['create_church', 'match_church', 'skip'])],
            'selected_church_id' => ['nullable', 'required_if:decision,match_church', 'integer', 'exists:churches,id'],
        ] : [
            'decision' => ['required', Rule::in(['create_person', 'match_person', 'skip'])],
            'selected_person_id' => ['nullable', 'required_if:decision,match_person', 'integer', 'exists:people,id'],
        ]);

        $decision = $validated['decision'];

        $importReviewItem->forceFill([
            'status' => $decision === 'skip' ? 'skipped' : 'approved',
            'selected_action' => $decision,
            'selected_person_id' => ! $isChurch && $decision === 'match_person' ? (int) $validated['selected_person_id'] : null,
            'selected_church_id' => $isChurch && $decision === 'match_church' ? (int) $validated['selected_church_id'] : null,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'applied_at' => null,
        ])->save();

        return back()->with('status', 'events.nwbbc.com review item updated.');
    }

    public function eventsNwbbcSyncApproved(ImportRun $importRun, EventsNwbbcClient $client): RedirectResponse
    {
        abort_unless($importRun->type === 'events_nwbbc' && $importRun->mode === 'dry-run' && $importRun->status === 'completed', 404);

        $eventIds = collect($importRun->summary['event_ids'] ?? [])
            ->map(fn (mixed $eventId) => (string) $eventId)
            ->filter(fn (string $eventId) => $eventId !== '' && strlen($eventId) <= 249 && ! preg_match('/[\x00-\x1F\x7F]/', $eventId))
            ->unique()
            ->values()
            ->all();

        if ($eventIds === []) {
            session(['import.result' => [
                'tab' => 'events-nwbbc',
                'mode' => 'sync',
                'status' => 'error',
                'output' => 'The selected review run does not have any event ids to sync.',
            ]]);

            return redirect()->route('import.index');
        }

        if (! $client->configured()) {
            session(['import.result' => [
                'tab' => 'events-nwbbc',
                'mode' => 'sync',
                'status' => 'error',
                'output' => 'EVENTS_NWBBC_URL and EVENTS_NWBBC_API_KEY must be configured before syncing events.',
            ]]);

            return redirect()->route('import.index');
        }
        $reviewDigest = $importRun->summary['review_snapshot_digest'] ?? null;
        if (! $client->usesV2Contract()
            || ($importRun->summary['contract_version'] ?? null) !== EventsBridgeSnapshotImporter::CONTRACT_VERSION
            || ! $this->validEventsReviewSummary($importRun->summary ?? [], $eventIds)) {
            return back()->withErrors(['event_ids' => 'This reviewed run is not pinned to a valid Events v2 snapshot. Restore v2 configuration and create a new dry run.']);
        }

        $alreadyQueued = ImportRun::query()
            ->where('type', 'events_nwbbc')
            ->where('mode', 'sync')
            ->where('summary->review_run_id', $importRun->id)
            ->whereNotIn('status', ['failed', 'canceled'])
            ->exists();
        if ($alreadyQueued) {
            return back()->withErrors(['event_ids' => 'This reviewed Events snapshot has already been queued or synced.']);
        }

        $run = ImportRun::create([
            'type' => 'events_nwbbc',
            'mode' => 'sync',
            'source' => 'api',
            'status' => 'queued',
            'progress_step' => 'queued',
            'progress_current' => 0,
            'progress_total' => count($eventIds),
            'progress_message' => 'Waiting for queue worker.',
            'started_by' => auth()->id(),
            'summary' => [
                'event_ids' => $eventIds,
                'review_run_id' => $importRun->id,
                'contract_version' => EventsBridgeSnapshotImporter::CONTRACT_VERSION,
                'review_snapshot_digest' => $reviewDigest,
            ],
            'output' => 'Queued events.nwbbc.com sync for '.count($eventIds).' event(s) using approved review run #'.$importRun->id.'.',
        ]);

        RunEventsNwbbcImport::dispatch($run->id);

        session(['import.result' => [
            'tab' => 'events-nwbbc',
            'mode' => 'sync',
            'status' => 'queued',
            'output' => 'events.nwbbc.com sync queued as run #'.$run->id.' using approved review run #'.$importRun->id.'.',
        ]]);

        return redirect()->route('import.index');
    }

    public function cancelPipedriveRun(ImportRun $importRun): RedirectResponse
    {
        abort_unless($this->isImportRunTypeSupported($importRun->type), 404);

        if (! in_array($importRun->status, ['queued', 'running'], true)) {
            session(['import.result' => [
                'tab' => $this->pipedriveImportTab($importRun->type),
                'mode' => $importRun->mode,
                'status' => 'error',
                'output' => $this->pipedriveImportLabel($importRun->type).' run #'.$importRun->id.' is already '.str($importRun->status)->title().'.',
            ]]);

            return redirect()->route($this->importRouteForTab($this->pipedriveImportTab($importRun->type)));
        }

        DB::table('jobs')
            ->where('payload', 'like', '%importRunId";i:'.$importRun->id.';%')
            ->where(function ($query): void {
                $query->where('payload', 'like', '%RunPipedriveImport%')
                    ->orWhere('payload', 'like', '%RunEventsNwbbcImport%')
                    ->orWhere('payload', 'like', '%RunCodaProspectImport%');
            })
            ->delete();

        $importRun->forceFill([
            'status' => 'canceled',
            'finished_at' => now(),
            'exit_code' => 130,
            'error' => 'Canceled manually.',
            'progress_message' => 'Canceled manually.',
        ])->save();
        $importRun->appendOutput('Canceled manually.');

        session(['import.result' => [
            'tab' => $this->pipedriveImportTab($importRun->type),
            'mode' => $importRun->mode,
            'status' => 'canceled',
            'output' => $this->pipedriveImportLabel($importRun->type).' run #'.$importRun->id.' was canceled.',
        ]]);

        return redirect()->route($this->importRouteForTab($this->pipedriveImportTab($importRun->type)));
    }

    protected function queuePipedriveImport(bool $dryRun, ?Request $request = null, string $type = 'pipedrive'): RedirectResponse
    {
        $apiKey = (string) config('services.pipedrive.api_key');
        $archivePath = null;
        $source = $request?->hasFile('archive_zip') ? 'archive' : 'api';
        $tab = $this->pipedriveImportTab($type);
        $label = $this->pipedriveImportLabel($type);

        session()->forget(['import.preview', 'import.result']);

        if ($source === 'archive') {
            try {
                $archivePath = $this->storeUploadedPipedriveArchive($request);
            } catch (\Throwable $exception) {
                session(['import.result' => [
                    'tab' => $tab,
                    'mode' => $dryRun ? 'dry-run' : 'import',
                    'status' => 'error',
                    'output' => $exception->getMessage(),
                ]]);

                return redirect()->route($this->importRouteForTab($tab));
            }
        }

        if ($source === 'api' && $apiKey === '') {
            session(['import.result' => [
                'tab' => $tab,
                'mode' => $dryRun ? 'dry-run' : 'import',
                'status' => 'error',
                'output' => 'PIPEDRIVE_API_KEY is not configured. Add it to your environment before running the '.$label.' import.',
            ]]);

            return redirect()->route($this->importRouteForTab($tab));
        }

        $run = ImportRun::create([
            'type' => $type,
            'mode' => $dryRun ? 'dry-run' : 'import',
            'source' => $source,
            'status' => 'queued',
            'progress_step' => 'queued',
            'progress_current' => 0,
            'progress_total' => null,
            'progress_message' => 'Waiting for queue worker.',
            'archive_path' => $source === 'archive' ? $archivePath : null,
            'started_by' => auth()->id(),
            'output' => 'Queued '.$label.' '.($dryRun ? 'dry run' : 'import').' from '.$source.'.',
        ]);

        RunPipedriveImport::dispatch($run->id);

        session(['import.result' => [
            'tab' => $tab,
            'mode' => $dryRun ? 'dry-run' : 'import',
            'status' => 'queued',
            'output' => $label.' '.($dryRun ? 'dry run' : 'import').' queued as run #'.$run->id.'. Refresh this page to follow progress.',
        ]]);

        return redirect()->route($this->importRouteForTab($tab));
    }

    protected function queueEventsNwbbcImport(bool $dryRun, Request $request, EventsNwbbcClient $client): RedirectResponse
    {
        $validated = $request->validate([
            'event_ids' => ['required', 'array', 'min:1'],
            'event_ids.*' => ['required', function (string $attribute, mixed $value, \Closure $fail): void {
                $eventId = (string) $value;
                if ($eventId === '' || strlen($eventId) > 249 || trim($eventId) !== $eventId || preg_match('/[\x00-\x1F\x7F]/', $eventId)) {
                    $fail('The selected event identifier is invalid.');
                }
            }],
        ]);
        $eventIds = collect($validated['event_ids'])->map(fn (mixed $eventId): string => (string) $eventId)->unique()->values()->all();

        session()->forget(['import.preview', 'import.result']);

        if (! $client->configured()) {
            session(['import.result' => [
                'tab' => 'events-nwbbc',
                'mode' => $dryRun ? 'dry-run' : 'sync',
                'status' => 'error',
                'output' => 'EVENTS_NWBBC_URL and EVENTS_NWBBC_API_KEY must be configured before syncing events.',
            ]]);

            return redirect()->route('import.index');
        }

        $run = ImportRun::create([
            'type' => 'events_nwbbc',
            'mode' => $dryRun ? 'dry-run' : 'sync',
            'source' => 'api',
            'status' => 'queued',
            'progress_step' => 'queued',
            'progress_current' => 0,
            'progress_total' => count($eventIds),
            'progress_message' => 'Waiting for queue worker.',
            'started_by' => auth()->id(),
            'summary' => [
                'event_ids' => $eventIds,
                'contract_version' => $client->usesV2Contract() ? EventsBridgeSnapshotImporter::CONTRACT_VERSION : 'legacy',
            ],
            'output' => 'Queued events.nwbbc.com '.($dryRun ? 'dry run' : 'sync').' for '.count($eventIds).' event(s).',
        ]);

        RunEventsNwbbcImport::dispatch($run->id);

        session(['import.result' => [
            'tab' => 'events-nwbbc',
            'mode' => $dryRun ? 'dry-run' : 'sync',
            'status' => 'queued',
            'output' => 'events.nwbbc.com '.($dryRun ? 'dry run' : 'sync').' queued as run #'.$run->id.'. Refresh this page to follow progress.',
        ]]);

        return redirect()->route('import.index');
    }

    protected function validEventsReviewSummary(array $summary, array $eventIds): bool
    {
        $digest = $summary['review_snapshot_digest'] ?? null;
        $hashes = $summary['review_snapshot_hashes'] ?? null;
        if (! is_string($digest) || preg_match('/^[a-f0-9]{64}$/', $digest) !== 1 || ! is_array($hashes)) {
            return false;
        }
        if (collect($hashes)->keys()->map(fn (mixed $id) => (string) $id)->sort()->values()->all()
            !== collect($eventIds)->map(fn (mixed $id) => (string) $id)->sort()->values()->all()) {
            return false;
        }
        foreach ($hashes as $hash) {
            if (! is_string($hash) || preg_match('/^[a-f0-9]{64}$/', $hash) !== 1) {
                return false;
            }
        }
        ksort($hashes, SORT_STRING);

        return hash_equals($digest, hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR)));
    }

    protected function pipedriveImportTab(string $type): string
    {
        return match ($type) {
            'pipedrive_event_attendance' => 'pipedrive-event-attendance',
            'events_nwbbc' => 'events-nwbbc',
            'coda_prospects' => 'coda-prospects',
            default => 'pipedrive',
        };
    }

    protected function importRouteForTab(string $tab): string
    {
        return match ($tab) {
            'pipedrive' => 'import.pipedrive.index',
            'pipedrive-event-attendance' => 'import.pipedrive.event-attendance.index',
            'interest-cards' => 'import.interest-cards.index',
            'coda-prospects' => 'import.coda-prospects.index',
            default => 'import.index',
        };
    }

    protected function pipedriveImportLabel(string $type): string
    {
        return match ($type) {
            'pipedrive_event_attendance' => 'Pipedrive event attendance',
            'events_nwbbc' => 'events.nwbbc.com',
            'coda_prospects' => 'Coda prospects',
            default => 'Pipedrive',
        };
    }

    protected function isImportRunTypeSupported(string $type): bool
    {
        return in_array($type, ['pipedrive', 'pipedrive_event_attendance', 'events_nwbbc', 'coda_prospects'], true);
    }

    protected function queueCodaProspects(Request $request, bool $dryRun): RedirectResponse
    {
        $validated = $request->validate([
            'campaign_id' => ['required', 'integer', Rule::exists('campaigns', 'id')->whereIn('status', ['draft', 'active'])],
            'source_file' => ['nullable', 'file', 'mimes:json,csv,txt', 'max:20480'],
        ]);
        $filePath = null;
        if ($request->hasFile('source_file')) {
            $stored = $request->file('source_file')->store('coda-imports');
            $filePath = Storage::path($stored);
        } elseif (! app(CodaClient::class)->configured()) {
            return back()->withErrors(['source_file' => 'Upload a JSON/CSV fixture or configure a rotated Coda credential.']);
        }

        $run = ImportRun::create([
            'type' => 'coda_prospects',
            'mode' => $dryRun ? 'dry-run' : 'import',
            'source' => $filePath ? 'file' : 'api',
            'status' => 'queued',
            'archive_path' => $filePath,
            'started_by' => auth()->id(),
            'summary' => ['campaign_id' => (int) $validated['campaign_id']],
            'output' => 'Queued Coda prospect '.($dryRun ? 'dry run' : 'import').'.',
        ]);
        RunCodaProspectImport::dispatch($run->id);

        return redirect()->route('import.coda-prospects.index')->with('status', 'Coda prospect '.($dryRun ? 'dry run' : 'import').' queued.');
    }

    protected function eventsNwbbcLinkedEventIds(): array
    {
        return ExternalReference::query()
            ->where('source', 'events_nwbbc')
            ->where('referencable_type', EventYear::class)
            ->where('external_id', 'like', 'event:%')
            ->pluck('external_id')
            ->map(fn (string $externalId) => Str::after($externalId, 'event:'))
            ->filter()
            ->values()
            ->all();
    }

    protected function eventsNwbbcLinkedEventYears()
    {
        $references = ExternalReference::query()
            ->where('source', 'events_nwbbc')
            ->where('referencable_type', EventYear::class)
            ->where('external_id', 'like', 'event:%')
            ->latest('last_synced_at')
            ->get();

        $eventYears = EventYear::query()
            ->with('event')
            ->whereIn('id', $references->pluck('referencable_id'))
            ->get()
            ->keyBy('id');

        return $references
            ->map(fn (ExternalReference $reference) => [
                'reference' => $reference,
                'event_year' => $eventYears->get($reference->referencable_id),
                'eventful_id' => Str::after($reference->external_id, 'event:'),
            ])
            ->filter(fn (array $row) => $row['event_year'] !== null)
            ->values();
    }

    protected function storeUploadedPipedriveArchive(Request $request): string
    {
        $validated = $request->validate([
            'archive_zip' => ['required', 'file', 'mimes:zip', 'max:512000'],
        ]);

        if (! class_exists(ZipArchive::class)) {
            throw new \RuntimeException('ZIP uploads require the PHP zip extension on the server.');
        }

        $uploadRoot = storage_path('app/private/pipedrive-import-uploads/'.now()->format('YmdHis').'-'.Str::random(8));
        $zipPath = $uploadRoot.'/archive.zip';
        $extractPath = $uploadRoot.'/archive';

        File::ensureDirectoryExists($uploadRoot);
        File::ensureDirectoryExists($extractPath);

        $validated['archive_zip']->move($uploadRoot, 'archive.zip');

        $zip = new ZipArchive;
        $opened = $zip->open($zipPath);

        if ($opened !== true) {
            File::deleteDirectory($uploadRoot);

            throw new \RuntimeException('Unable to open uploaded ZIP archive.');
        }

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);

                if (! $name || str_ends_with($name, '/')) {
                    continue;
                }

                $relativePath = str_replace('\\', '/', $name);

                if (str_starts_with($relativePath, '/') || str_contains($relativePath, '../') || str_contains($relativePath, '..\\')) {
                    continue;
                }

                $targetPath = $extractPath.'/'.$relativePath;
                File::ensureDirectoryExists(dirname($targetPath));

                $stream = $zip->getStream($name);

                if (! $stream) {
                    continue;
                }

                file_put_contents($targetPath, stream_get_contents($stream));
                fclose($stream);
            }
        } finally {
            $zip->close();
        }

        $archivePath = $this->findPipedriveArchiveRoot($extractPath);

        if ($archivePath === null) {
            File::deleteDirectory($uploadRoot);

            throw new \RuntimeException('Uploaded ZIP does not contain the required Pipedrive archive files: metadata/organizationFields.jsonl, metadata/personFields.jsonl, records/organizations.jsonl, and records/persons.jsonl.');
        }

        return $archivePath;
    }

    protected function findPipedriveArchiveRoot(string $extractPath): ?string
    {
        $candidates = array_merge([$extractPath], File::directories($extractPath));

        foreach ($candidates as $candidate) {
            if ($this->hasRequiredPipedriveArchiveFiles($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    protected function hasRequiredPipedriveArchiveFiles(string $path): bool
    {
        foreach ([
            'metadata/organizationFields.jsonl',
            'metadata/personFields.jsonl',
            'records/organizations.jsonl',
            'records/persons.jsonl',
        ] as $relativePath) {
            if (! is_file($path.'/'.$relativePath)) {
                return false;
            }
        }

        return true;
    }

    protected function buildInterestCardPreview(array $rows): array
    {
        $previewRows = [];

        foreach ($rows as $index => $row) {
            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $church = $this->matchOrCreateChurchCandidate(
                Arr::get($row, 'Church Name / City / State'),
                Arr::get($row, 'Pastor Name')
            );

            $birthday = $this->normalizeDate(Arr::get($row, 'Date of Birth'));
            $existingPerson = $this->findExistingPerson(
                Arr::get($row, 'Email'),
                Arr::get($row, 'Phone'),
                Arr::get($row, 'First Name'),
                Arr::get($row, 'Last Name'),
                $birthday,
            );

            $previewRows[] = [
                'row_number' => $index + 2,
                'first_name' => trim((string) Arr::get($row, 'First Name')),
                'last_name' => trim((string) Arr::get($row, 'Last Name')),
                'email' => trim((string) Arr::get($row, 'Email')) ?: null,
                'birthday' => $birthday,
                'church' => $church,
                'existing_person_id' => $existingPerson?->id,
                'action' => $existingPerson ? 'update' : 'create',
                'origin' => match (Str::lower((string) Arr::get($row, 'Tour Group'))) {
                    'mens' => 'mens_tour',
                    'ladies' => 'ladies_tour',
                    default => 'other',
                },
                'majors_of_interest' => $this->parseMajors((string) Arr::get($row, 'Majors of Interest')),
                'row' => $row,
            ];
        }

        return [
            'rows' => $previewRows,
            'count' => count($previewRows),
        ];
    }

    protected function importInterestCards(array $preview): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($preview['rows'] as $previewRow) {
            $row = $previewRow['row'];
            $church = $this->resolveChurch($previewRow['church']);
            $person = $previewRow['existing_person_id'] ? Person::find($previewRow['existing_person_id']) : new Person;

            if (! $church) {
                $skipped++;

                continue;
            }

            $phone = trim((string) Arr::get($row, 'Phone')) ?: null;
            $person->fill([
                'first_name' => trim((string) Arr::get($row, 'First Name')),
                'last_name' => trim((string) Arr::get($row, 'Last Name')),
                'gender' => trim((string) Arr::get($row, 'Gender')) ?: null,
                'birthday' => $previewRow['birthday'],
                'email' => trim((string) Arr::get($row, 'Email')) ?: null,
                'address_city' => trim((string) Arr::get($row, 'City')) ?: null,
                'address_state' => trim((string) Arr::get($row, 'State')) ?: null,
                'address_zip' => trim((string) Arr::get($row, 'Zip')) ?: null,
                'home_church_id' => $church->id,
                'card_photo_url' => trim((string) Arr::get($row, 'Interest Form Photo Link')) ?: null,
                'submitted_by' => trim((string) Arr::get($row, 'Submitted By')) ?: null,
            ]);
            foreach (PersonPhone::compatibilityAttributes($person->exists ? $person : null, $phone) as $key => $value) {
                $person->setAttribute($key, $value);
            }

            $wasExisting = $person->exists;
            $person->save();
            $person->syncProfileData([
                'profile_selection' => 'recruiting',
                'hs_grad_year' => $this->normalizeYear(Arr::get($row, 'HS Grad Year')),
                'recruited_church_id' => $church->id,
                'origin' => $previewRow['origin'],
                'majors_of_interest' => $previewRow['majors_of_interest'],
            ]);
            $person->syncRoles(['Prospect']);

            $wasExisting ? $updated++ : $created++;
        }

        return [
            'tab' => 'interest-cards',
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    protected function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $headers = fgetcsv($handle) ?: [];
        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = array_combine($headers, array_pad($row, count($headers), null));
        }

        fclose($handle);

        return $rows;
    }

    protected function findExistingPerson(?string $email, ?string $phone, ?string $firstName, ?string $lastName, ?string $birthday): ?Person
    {
        $exactMatches = collect();

        if ($email) {
            $exactMatches = $exactMatches->concat(Person::where('email', trim($email))->limit(2)->get());
        }

        if (PersonPhone::normalize($phone)) {
            $exactMatches = $exactMatches->concat(PersonPhone::whereMatches(Person::query(), $phone)->limit(2)->get());
        }

        $exactMatches = $exactMatches->unique('id');
        if ($exactMatches->count() === 1) {
            return $exactMatches->first();
        }
        if ($exactMatches->count() > 1) {
            return null;
        }

        if ($firstName && $lastName && $birthday) {
            return Person::query()
                ->where('first_name', trim($firstName))
                ->where('last_name', trim($lastName))
                ->whereDate('birthday', $birthday)
                ->first();
        }

        return null;
    }

    protected function matchOrCreateChurchCandidate(?string $churchField, ?string $pastorName): array
    {
        $raw = trim((string) $churchField);
        $parts = collect(array_map('trim', preg_split('/\//', $raw) ?: []))->values();
        $name = $parts->get(0) ?: $raw;
        $city = $parts->get(1);
        $state = $parts->get(2);

        $bestMatch = null;
        $bestScore = 0;

        foreach (Church::all(['id', 'name', 'address_city', 'address_state']) as $church) {
            $score = 0;
            similar_text(Str::lower($church->name), Str::lower($name), $score);

            if ($city && $church->address_city && Str::lower($city) === Str::lower($church->address_city)) {
                $score += 5;
            }

            if ($state && $church->address_state && Str::upper($state) === Str::upper($church->address_state)) {
                $score += 5;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatch = $church;
            }
        }

        return [
            'matched_id' => $bestScore >= 70 ? $bestMatch?->id : null,
            'name' => $name ?: 'Unknown Church',
            'city' => $city,
            'state' => $state,
            'pastor' => trim((string) $pastorName) ?: null,
        ];
    }

    protected function resolveChurch(array $candidate): ?Church
    {
        if ($candidate['matched_id']) {
            return Church::find($candidate['matched_id']);
        }

        return Church::create([
            'name' => $candidate['name'],
            'address_city' => $candidate['city'],
            'address_state' => $candidate['state'],
            'pastor' => $candidate['pastor'],
        ]);
    }

    protected function parseMajors(string $majors): array
    {
        return collect(array_map('trim', explode(',', $majors)))
            ->filter()
            ->intersect(Person::MAJORS_OF_INTEREST)
            ->values()
            ->all();
    }

    protected function normalizeDate(mixed $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp ? date('Y-m-d', $timestamp) : null;
    }

    protected function normalizeYear(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    protected function rowIsEmpty(array $row): bool
    {
        return collect($row)->filter(fn ($value) => trim((string) $value) !== '')->isEmpty();
    }
}

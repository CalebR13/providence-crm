<?php

namespace App\Console\Commands;

use App\Exceptions\SeniorPastorAssignmentException;
use App\Models\Church;
use App\Models\ImportRun;
use App\Models\Person;
use App\Services\PipedriveArchiveSeniorPastorMatcher;
use App\Services\SeniorPastorAssignmentService;
use App\Services\SeniorPastorMatcher;
use Illuminate\Console\Command;

class ChurchesBackfillSeniorPastorsCommand extends Command
{
    protected $signature = 'churches:backfill-senior-pastors
        {--dry-run : Report proposed links without changing church or person data}
        {--apply : Apply only high-confidence exact matches}
        {--pipedrive-archive= : Use Pastor person IDs from a Pipedrive archive directory}';

    protected $description = 'Recover high-confidence church senior-pastor links from imported text and relationships';

    public function handle(
        SeniorPastorMatcher $matcher,
        SeniorPastorAssignmentService $assignments,
        PipedriveArchiveSeniorPastorMatcher $pipedriveMatcher,
    ): int {
        if ($this->option('dry-run') && $this->option('apply')) {
            $this->error('Use either --dry-run or --apply, not both.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $archivePath = $this->archivePath();
        $pipedriveReports = $archivePath ? $pipedriveMatcher->analyze($archivePath) : collect();
        $pipedriveReportsByChurch = $pipedriveReports
            ->filter(fn (array $report): bool => filled($report['church_id']))
            ->keyBy('church_id');
        $reports = [];
        $inventory = [
            'legacy_nonblank' => 0,
            'blank_with_one_current_pastor_affiliation' => 0,
            'exact_one_candidate' => 0,
            'multiple_candidates' => 0,
            'no_candidate' => 0,
            'name_conflict' => 0,
            'already_linked' => 0,
            'applied' => 0,
            'assignment_conflicts' => 0,
            'pipedrive_source_matches' => 0,
            'pipedrive_source_reviews' => 0,
        ];

        Church::query()
            ->orderBy('id')
            ->chunkById(200, function ($churches) use (&$reports, &$inventory, $matcher, $assignments, $apply, $pipedriveReportsByChurch): void {
                foreach ($churches as $church) {
                    $report = $church->senior_pastor_id
                        ? $matcher->analyze($church)
                        : ($pipedriveReportsByChurch->get($church->id) ?: $matcher->analyze($church));
                    $reports[] = $report;
                    $this->countInventory($inventory, $report);

                    if (! $apply || $report['confidence'] !== 'high' || ! $report['selected_person_id']) {
                        continue;
                    }

                    try {
                        $person = Person::query()->find($report['selected_person_id']);

                        if (! $person) {
                            throw SeniorPastorAssignmentException::homeChurchMismatch();
                        }

                        $assignments->assign(
                            $church,
                            $person,
                            source: $report['match_reason'] === 'pipedrive_external_person_id' ? 'pipedrive_archive' : 'backfill',
                        );
                        $inventory['applied']++;
                        $report['applied'] = true;
                    } catch (SeniorPastorAssignmentException $exception) {
                        $inventory['assignment_conflicts']++;
                        $report['review_reason'] = $exception->getMessage();
                        $report['applied'] = false;
                    }

                    $reports[array_key_last($reports)] = $report;
                }
            });

        foreach ($pipedriveReports->filter(fn (array $report): bool => blank($report['church_id'])) as $report) {
            $reports[] = $report;
            $this->countInventory($inventory, $report);
        }

        $summary = [
            'mode' => $apply ? 'apply' : 'dry-run',
            'inventory' => $inventory,
            'records' => $reports,
        ];

        $this->info('Church senior-pastor '.($apply ? 'backfill' : 'inventory').' complete.');

        if ($archivePath) {
            $this->line('Pipedrive archive: '.$archivePath);
        }

        $this->table(
            ['Metric', 'Count'],
            collect($inventory)->map(fn (int $count, string $metric) => [
                str($metric)->replace('_', ' ')->title(),
                $count,
            ])->values()->all(),
        );

        foreach ($reports as $report) {
            $this->line(json_encode([
                'church_id' => $report['church_id'],
                'church_name' => $report['church_name'],
                'legacy_pastor_name' => $report['legacy_pastor_name'],
                'selected_person_id' => $report['selected_person_id'],
                'candidate_person_ids' => $report['candidate_person_ids'],
                'match_reason' => $report['match_reason'],
                'confidence' => $report['confidence'],
                'review_reason' => $report['review_reason'],
                'source_organization_id' => $report['source_organization_id'] ?? null,
                'source_person_id' => $report['source_person_id'] ?? null,
                'source_pastor_name' => $report['source_pastor_name'] ?? null,
                'applied' => $report['applied'] ?? false,
            ], JSON_UNESCAPED_SLASHES));
        }

        if ($apply) {
            ImportRun::create([
                'type' => 'churches_senior_pastor_backfill',
                'mode' => 'apply',
                'source' => $archivePath ? 'pipedrive_archive' : 'database',
                'status' => 'completed',
                'progress_step' => 'complete',
                'progress_current' => count($reports),
                'progress_total' => count($reports),
                'progress_message' => 'Senior-pastor backfill complete.',
                'started_at' => now(),
                'finished_at' => now(),
                'exit_code' => 0,
                'summary' => $summary,
                'output' => collect($reports)->map(fn (array $report) => json_encode($report, JSON_UNESCAPED_SLASHES))->implode("\n"),
            ]);
        }

        return self::SUCCESS;
    }

    protected function archivePath(): ?string
    {
        $archive = trim((string) $this->option('pipedrive-archive'));

        if ($archive === '') {
            return null;
        }

        return str_starts_with($archive, '/') ? $archive : base_path($archive);
    }

    protected function countInventory(array &$inventory, array $report): void
    {
        if ($report['match_reason'] === 'pipedrive_external_person_id') {
            $inventory['pipedrive_source_matches']++;
        } elseif (str_starts_with((string) ($report['review_reason'] ?? ''), 'pipedrive_')) {
            $inventory['pipedrive_source_reviews']++;
        }

        if ($report['match_reason'] === 'already_linked') {
            $inventory['already_linked']++;

            return;
        }

        if (filled($report['legacy_pastor_name'])) {
            $inventory['legacy_nonblank']++;
        }

        if ($report['match_reason'] === 'unique_current_pastor_affiliation') {
            $inventory['blank_with_one_current_pastor_affiliation']++;
        }

        if ($report['confidence'] === 'high') {
            $inventory['exact_one_candidate']++;
        }

        if ($report['review_reason'] === 'multiple_matching_people' || count($report['candidate_person_ids']) > 1) {
            $inventory['multiple_candidates']++;
        }

        if ($report['review_reason'] === 'no_matching_person_record') {
            $inventory['no_candidate']++;
        }

        if ($report['review_reason'] === 'source_name_conflicts_with_candidates') {
            $inventory['name_conflict']++;
        }
    }
}

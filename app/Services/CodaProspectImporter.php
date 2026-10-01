<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Church;
use App\Models\ExternalReference;
use App\Models\ImportReviewItem;
use App\Models\ImportRun;
use App\Models\Note;
use App\Models\Person;
use App\Models\User;
use App\Support\PersonPhone;
use App\Support\PhoneNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CodaProspectImporter
{
    private const SOURCE = 'coda_old_paths';

    private array $summary;

    public function import(array $rows, Campaign $campaign, bool $dryRun, ImportRun $run, ?ImportRun $reviewRun = null): array
    {
        if (! $dryRun && ! $campaign->fresh()->isActive()) {
            throw ValidationException::withMessages(['campaign' => 'Coda prospects can only be imported into an active campaign.']);
        }
        $rows = $this->validateSourceRows($rows);
        $this->summary = array_fill_keys([
            'source_rows', 'external_reference_matches', 'exact_matches', 'proposed_creates', 'reviews', 'skipped', 'invalid',
            'created_people', 'created_members', 'updated_members', 'assignment_fallbacks', 'assignments_applied', 'calls_created', 'notes_created', 'suppressed',
        ], 0);

        foreach ($rows as $row) {
            if ($run->fresh()->status === 'canceled') {
                break;
            }
            $this->summary['source_rows']++;
            if (! $row['first_name'] || ! $row['last_name']) {
                $this->summary['invalid']++;
                $this->recordReview($run, $row, 'invalid', ['First name and last name are required.']);

                continue;
            }

            $existingMember = $this->memberByRowId($row['id']);
            if ($existingMember) {
                $decision = $this->reviewDecision($reviewRun, $row['id']);
                if ($decision && ! hash_equals((string) data_get($decision->source_payload, 'source_hash'), $row['source_hash'])) {
                    $this->summary['reviews']++;
                    $this->recordReview($run, $row, 'match_person', ['The source row changed after this review decision; review the current version.']);

                    continue;
                }
                if ((int) $existingMember->campaign_id !== (int) $campaign->id) {
                    $this->summary['reviews']++;
                    $this->recordReview($run, $row, 'match_person', ['This Coda row is already linked to another campaign.']);

                    continue;
                }
                $churchResult = $this->matchChurch($row);
                $statusWarning = $this->statusMapping($row['verbal_status'])['warning'];
                if ($statusWarning) {
                    $this->summary['reviews']++;
                    $this->recordReview($run, $row, 'match_person', [$statusWarning], [], $churchResult['candidates']);

                    continue;
                }
                if ($decision && ($decision->selected_action === 'skip' || $decision->status === 'skipped')) {
                    $this->summary['skipped']++;

                    continue;
                }
                $church = $decision?->selectedChurch ?: $churchResult['model'];
                if ($churchResult['warnings'] !== [] && ! $decision?->selectedChurch) {
                    $this->summary['reviews']++;
                    $this->recordReview($run, $row, 'match_person', $churchResult['warnings'], [], $churchResult['candidates']);

                    continue;
                }
                $this->summary['external_reference_matches']++;
                if (! $dryRun) {
                    $this->apply($campaign, $existingMember->person, $church, $this->resolveAssignee($row), $row, $run, $existingMember, $decision);
                }

                continue;
            }

            $churchResult = $this->matchChurch($row);
            $personResult = $this->matchPerson($row, $churchResult['model']);
            $assigneeResult = $this->matchAssignee($row);
            if ($assigneeResult['fallback']) {
                $this->summary['assignment_fallbacks']++;
            }
            $warnings = array_merge($churchResult['warnings'], $personResult['warnings'], $assigneeResult['warnings']);
            $decision = $this->reviewDecision($reviewRun, $row['id']);
            if ($statusWarning = $this->statusMapping($row['verbal_status'])['warning']) {
                $warnings[] = $statusWarning;
            }

            if ($decision) {
                if (! hash_equals((string) data_get($decision->source_payload, 'source_hash'), $row['source_hash'])) {
                    $decision = null;
                    $warnings[] = 'The source row changed after this review decision; review the current version.';
                }
            }

            if ($statusWarning) {
                $this->summary['reviews']++;
                $this->recordReview($run, $row, 'match_person', [$statusWarning], $personResult['candidates'], $churchResult['candidates'], $assigneeResult['candidates']);

                continue;
            }

            if ($decision) {
                $person = $decision->selectedPerson;
                $church = $decision->selectedChurch ?: $churchResult['model'];
                $assignee = $decision->selectedUser ?: $assigneeResult['model'];
                if ($decision->selected_action === 'skip' || $decision->status === 'skipped') {
                    $this->summary['skipped']++;

                    continue;
                }
                if ($person || $decision->selected_action === 'create_person') {
                    $this->summary['exact_matches']++;
                    if (! $dryRun) {
                        $this->apply($campaign, $person, $church, $assignee, $row, $run, decision: $decision);
                    }

                    continue;
                }
            }

            if ($warnings !== []) {
                $this->summary['reviews']++;
                $this->recordReview($run, $row, 'match_person', $warnings, $personResult['candidates'], $churchResult['candidates'], $assigneeResult['candidates']);

                continue;
            }

            if ($personResult['model']) {
                $this->summary['exact_matches']++;
                if (! $dryRun) {
                    $this->apply($campaign, $personResult['model'], $churchResult['model'], $assigneeResult['model'], $row, $run);
                }

                continue;
            }

            $this->summary['proposed_creates']++;
            $this->recordReview($run, $row, 'create_person', ['New person creation requires approval.'], [], $churchResult['candidates'], $assigneeResult['candidates']);
        }

        $classified = collect(['external_reference_matches', 'exact_matches', 'proposed_creates', 'reviews', 'skipped', 'invalid'])->sum(fn ($key) => $this->summary[$key]);
        $this->summary['reconciled_rows'] = $classified;
        $run->forceFill(['summary' => array_merge($run->summary ?? [], ['result' => $this->summary])])->save();

        return $this->summary;
    }

    private function apply(Campaign $campaign, ?Person $person, ?Church $church, ?User $assignee, array $row, ImportRun $run, ?CampaignMember $member = null, ?ImportReviewItem $decision = null): void
    {
        DB::transaction(function () use ($campaign, $person, $church, $assignee, $row, $run, $member, $decision): void {
            if (! $person) {
                $person = Person::create($this->personAttributes($row, $church));
                $this->summary['created_people']++;
            }
            $this->fillPersonBlanks($person, $row, $church);
            $stageKey = $row['do_not_call'] ? 'do_not_call' : $this->statusMapping($row['verbal_status'])['stage'];
            $stage = $campaign->stages()->where('key', $stageKey)->first();
            $sourceVersion = substr($row['source_hash'], 0, 16);
            $context = array_filter([
                'alumni_year' => $row['alumni_year'],
                'prior_attendance' => $row['prior_attendance'],
                'spouse_context' => $row['spouse_context'],
                'source_assignee' => $row['assignee'],
            ], fn ($value) => filled($value));
            $memberWasExisting = $member !== null || CampaignMember::query()->where('campaign_id', $campaign->id)->where('person_id', $person->id)->exists();
            $member ??= app(CampaignMemberService::class)->addMember($campaign, $person, $stage, source: self::SOURCE, sourceReference: 'row:'.$row['id'].':initial', importRun: $run, context: $context);
            if ($memberWasExisting) {
                $member->update(['context' => array_replace($member->context ?? [], $context)]);
                if ($stage) {
                    app(CampaignMemberService::class)->changeStage($member, $stage, source: self::SOURCE, sourceReference: 'row:'.$row['id'].':stage:'.$stage->key.':'.$sourceVersion, importRun: $run);
                }
                $this->summary['updated_members']++;
            } else {
                $this->summary['created_members']++;
            }
            ExternalReference::query()->updateOrCreate([
                'source' => self::SOURCE, 'external_id' => 'row:'.$row['id'], 'referencable_type' => CampaignMember::class,
            ], ['referencable_id' => $member->id, 'metadata' => array_filter(['campaign_id' => $campaign->id, 'source_updated_at' => $row['source_updated_at'], 'source_hash' => $row['source_hash']]), 'last_synced_at' => now()]);

            if ($assignee) {
                $before = $member->currentAssignment()->where('user_id', $assignee->id)->exists();
                app(CampaignMemberService::class)->assign($member, $assignee, source: self::SOURCE, sourceReference: 'row:'.$row['id'].':assignment:'.$assignee->id.':'.$sourceVersion, importRun: $run);
                if (! $before) {
                    $this->summary['assignments_applied']++;
                }
            }
            if ($row['last_call_at']) {
                $callReference = 'row:'.$row['id'].':last-call:'.$sourceVersion;
                $before = Activity::query()->where('source', self::SOURCE)->where('source_reference', $callReference)->exists();
                app(CampaignMemberService::class)->logCall(
                    $member, $this->callOutcome($row), Carbon::parse($row['last_call_at']),
                    $row['follow_up_at'] ? Carbon::parse($row['follow_up_at']) : null, $row['call_notes'],
                    source: self::SOURCE, sourceReference: $callReference,
                );
                if (! $before) {
                    $this->summary['calls_created']++;
                }
            }
            if ($row['do_not_call']) {
                $wasSuppressed = (bool) $member->fresh()->suppressed_at;
                app(CampaignMemberService::class)->suppress($member, 'Imported do-not-call from Coda.', source: self::SOURCE, sourceReference: 'row:'.$row['id'].':suppression:'.$sourceVersion, importRun: $run);
                if (! $wasSuppressed) {
                    $this->summary['suppressed']++;
                }
            }
            if ($row['notes']) {
                $noteExternalId = 'row:'.$row['id'].':note:'.$sourceVersion;
                $noteReference = ExternalReference::query()->where('source', self::SOURCE)->where('external_id', $noteExternalId)->where('referencable_type', Note::class)->first();
                if (! $noteReference) {
                    $note = $member->notes()->create(['body' => $row['notes'], 'format' => 'plain']);
                    ExternalReference::create(['source' => self::SOURCE, 'external_id' => $noteExternalId, 'referencable_type' => Note::class, 'referencable_id' => $note->id, 'last_synced_at' => now()]);
                    $this->summary['notes_created']++;
                }
            }
            if ($decision) {
                $decision->forceFill(['selected_person_id' => $person->id, 'applied_at' => now()])->save();
            }
        });
    }

    public function validateSourceRows(array $rows): array
    {
        if (! array_is_list($rows)) {
            throw new \RuntimeException('Coda source rows must be a JSON array or CSV row list.');
        }

        $normalized = [];
        $seen = [];
        foreach ($rows as $index => $rawRow) {
            if (! is_array($rawRow) || (isset($rawRow['values']) && ! is_array($rawRow['values']))) {
                throw new \RuntimeException('Coda source row '.($index + 1).' is malformed.');
            }
            $row = $this->normalizeRow($rawRow);
            if ($row['id'] === '') {
                throw new \RuntimeException('Coda source row '.($index + 1).' has an empty row ID.');
            }
            if (isset($seen[$row['id']])) {
                throw new \RuntimeException('Coda source contains duplicate row ID: '.$row['id']);
            }
            $seen[$row['id']] = true;
            $normalized[] = $row;
        }

        return $normalized;
    }

    private function normalizeRow(array $raw): array
    {
        $values = $raw['values'] ?? $raw;
        $normalized = collect($values)->mapWithKeys(fn ($value, $key) => [$this->key((string) $key) => $value]);
        $value = fn (array $keys) => collect($keys)->map(fn ($key) => $normalized->get($this->key($key)))->first(fn ($item) => filled($item));
        $fullName = trim((string) $value(['name', 'prospect', 'prospective attendee']));
        $first = trim((string) $value(['first name', 'firstname']));
        $last = trim((string) $value(['last name', 'lastname']));
        if ((! $first || ! $last) && $fullName) {
            if (str_contains($fullName, ',')) {
                [$lastPart, $firstPart] = array_pad(array_map('trim', explode(',', $fullName, 2)), 2, '');
                $first = $first ?: $firstPart;
                $last = $last ?: $lastPart;
            } else {
                $parts = preg_split('/\s+/', $fullName) ?: [];
                $first = $first ?: (array_shift($parts) ?: '');
                $last = $last ?: implode(' ', $parts);
            }
        }

        $lastCallAt = $this->dateValue($value(['last call', 'last call date', 'call date', 'date last called']));
        $preConferenceCallResult = trim((string) $value(['pre-conf call result', 'preconference call result']));
        $notes = collect([
            filled($value(['notes', 'general notes'])) ? trim((string) $value(['notes', 'general notes'])) : null,
            filled($value(['bio'])) ? "Bio:\n".trim((string) $value(['bio'])) : null,
            filled($value(["comments from '23", 'comments from 23'])) ? "2023 comments:\n".trim((string) $value(["comments from '23", 'comments from 23'])) : null,
            ! $lastCallAt && $preConferenceCallResult ? "Pre-conference call history:\n".$preConferenceCallResult : null,
        ])->filter()->implode("\n\n") ?: null;
        $priorAttendance = collect([
            $this->attendanceContext(2023, $value(["attended '23", 'attended 23'])),
            $this->attendanceContext(2024, $value(["attended '24", 'attended 24'])),
            filled($value(['prior attendance', 'previously attended', 'old paths years'])) ? trim((string) $value(['prior attendance', 'previously attended', 'old paths years'])) : null,
        ])->filter()->implode('; ') ?: null;
        $churchName = trim((string) $value(['church', 'church name', 'ministry'])) ?: null;
        $churchCity = trim((string) $value(['church city', 'city'])) ?: null;
        $churchState = strtoupper(trim((string) $value(['church state', 'state']))) ?: null;
        if ($churchName && preg_match('/^(.*?)\s*\((.*?),\s*([A-Za-z]{2})\)\s*$/', $churchName, $churchParts)) {
            $churchName = trim($churchParts[1]);
            $churchCity = $churchCity ?: trim($churchParts[2]);
            $churchState = $churchState ?: strtoupper($churchParts[3]);
        }

        $row = [
            'id' => trim((string) ($raw['id'] ?? $value(['row id', 'coda row id']))),
            'first_name' => $first, 'last_name' => $last,
            'email' => strtolower(trim((string) $value(['email', 'email address']))) ?: null,
            'phone' => PhoneNumber::normalizeForStorage($value(['phone', 'phone number'])),
            'church_name' => $churchName,
            'church_city' => $churchCity,
            'church_state' => $churchState,
            'assignee' => trim((string) $value(['assigned to', 'assignment', 'caller', 'staff assignment'])) ?: null,
            'verbal_status' => trim((string) $value(['verbal status', '2025 verbal', 'status', 'response'])) ?: null,
            'last_call_at' => $lastCallAt,
            'follow_up_at' => $this->dateValue($value(['follow up', 'follow-up', 'follow up date'])),
            'call_notes' => trim((string) $value(['call notes', 'last call notes'])) ?: ($preConferenceCallResult ?: null),
            'notes' => $notes,
            'alumni_year' => is_numeric($value(['alumni year', 'pbc graduation year', 'pbc grad year', 'grad year'])) ? (int) $value(['alumni year', 'pbc graduation year', 'pbc grad year', 'grad year']) : null,
            'prior_attendance' => $priorAttendance,
            'spouse_context' => trim((string) $value(['spouse', 'spouse name'])) ?: null,
            'do_not_call' => $this->booleanValue($value(['do not call', 'dnc', 'do-not-call'])),
            'source_updated_at' => is_string($raw['updatedAt'] ?? null) ? $this->dateValue($raw['updatedAt']) : null,
        ];
        $row['source_hash'] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return $row;
    }

    private function matchPerson(array $row, ?Church $church): array
    {
        $candidateIds = collect();
        $signalIds = [];
        if ($row['email']) {
            $signalIds['email'] = Person::query()->whereRaw('lower(email) = ?', [$row['email']])->pluck('id');
            $candidateIds = $candidateIds->merge($signalIds['email']);
        }
        if ($row['phone']) {
            $signalIds['phone'] = PersonPhone::whereMatches(Person::query(), $row['phone'])->pluck('id');
            $candidateIds = $candidateIds->merge($signalIds['phone']);
        }
        if ($church) {
            $signalIds['name and church'] = Person::query()->where('first_name', $row['first_name'])->where('last_name', $row['last_name'])->where('home_church_id', $church->id)->pluck('id');
            $candidateIds = $candidateIds->merge($signalIds['name and church']);
        }
        $candidates = Person::query()->whereKey($candidateIds->unique())->with('homeChurch')->get();
        $warnings = [];
        if ($candidates->count() > 1) {
            $warnings[] = 'Exact identity fields resolve to different or multiple people.';
        } elseif ($candidate = $candidates->first()) {
            if (strcasecmp($candidate->first_name, $row['first_name']) !== 0 || strcasecmp($candidate->last_name, $row['last_name']) !== 0) {
                $warnings[] = 'Exact contact information conflicts with the source name.';
            }
            if ($row['email'] && $candidate->email && strcasecmp($candidate->email, $row['email']) !== 0) {
                $warnings[] = 'Exact phone identity conflicts with the source email.';
            }
            if ($row['phone'] && ! PersonPhone::has($candidate, $row['phone'])) {
                $warnings[] = 'Exact email identity conflicts with the source phone.';
            }
            if ($church && $candidate->home_church_id && (int) $candidate->home_church_id !== (int) $church->id) {
                $warnings[] = 'Exact contact information conflicts with the source church.';
            }
            foreach ($signalIds as $signal => $ids) {
                if ($ids->count() > 1 || ($ids->isNotEmpty() && ! $ids->contains($candidate->id))) {
                    $warnings[] = 'Identity signal '.$signal.' is contradictory.';
                }
            }
        }

        return [
            'model' => $candidates->count() === 1 && $warnings === [] ? $candidates->first() : null,
            'candidates' => $candidates->map(fn (Person $person) => ['id' => $person->id, 'name' => $person->full_name, 'email' => $person->email, 'phone' => $person->formatted_phone, 'church' => $person->homeChurch?->display_name])->all(),
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private function matchChurch(array $row): array
    {
        if (! $row['church_name']) {
            return ['model' => null, 'candidates' => [], 'warnings' => []];
        }
        $sourceNames = $this->churchNameKeys($row['church_name']);
        $query = Church::query();
        if ($row['church_city']) {
            $query->whereRaw('lower(address_city) = ?', [strtolower($row['church_city'])]);
        }
        if ($row['church_state']) {
            $query->where('address_state', $row['church_state']);
        }
        $candidates = $query->get()
            ->filter(fn (Church $church) => in_array($this->key($church->name), $sourceNames, true))
            ->take(3)
            ->values();
        if ($candidates->isEmpty() && ! $row['church_city'] && ! $row['church_state'] && preg_match('/,\s*([A-Za-z]{2})$/', $row['church_name'], $location)) {
            $candidates = Church::query()->where('address_state', strtoupper($location[1]))->get()
                ->filter(fn (Church $church) => in_array($this->key($church->name.' '.$church->address_city.' '.$church->address_state), $sourceNames, true))
                ->take(3)
                ->values();
        }

        return [
            'model' => $candidates->count() === 1 ? $candidates->first() : null,
            'candidates' => $candidates->map(fn (Church $church) => ['id' => $church->id, 'name' => $church->display_name])->all(),
            'warnings' => $candidates->count() === 1 ? [] : [$candidates->isEmpty() ? 'Church has no conservative exact match.' : 'Church match is ambiguous.'],
        ];
    }

    private function churchNameKeys(string $name): array
    {
        $key = $this->key($name);

        return array_values(array_unique([
            $key,
            preg_replace('/\bbc\b/', 'baptist church', $key),
            preg_replace('/\bbt\b/', 'baptist temple', $key),
            preg_replace('/\bbt\b/', 'baptist tabernacle', $key),
        ]));
    }

    private function matchAssignee(array $row): array
    {
        if (! $row['assignee']) {
            return ['model' => null, 'candidates' => [], 'warnings' => [], 'fallback' => false];
        }
        $needle = strtolower($row['assignee']);
        $candidates = User::query()->assignableCampaignStaff()->where(fn ($query) => $query->whereRaw('lower(name) = ?', [$needle])->orWhereRaw('lower(email) = ?', [$needle]))->get();

        return [
            'model' => $candidates->count() === 1 ? $candidates->first() : null,
            'candidates' => $candidates->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])->all(),
            'warnings' => $candidates->count() <= 1 ? [] : ['Assigned staff match is ambiguous.'],
            'fallback' => $candidates->isEmpty(),
        ];
    }

    private function resolveAssignee(array $row): ?User
    {
        return $this->matchAssignee($row)['model'];
    }

    private function recordReview(ImportRun $run, array $row, string $action, array $warnings, array $people = [], array $churches = [], array $users = []): void
    {
        ImportReviewItem::query()->updateOrCreate(['import_run_id' => $run->id, 'source_key' => 'row:'.($row['id'] ?: 'invalid-'.$this->summary['source_rows'])], [
            'type' => ImportReviewItem::TYPE_CODA_PROSPECT, 'source_id' => $row['id'] ?: null, 'status' => 'pending', 'proposed_action' => $action,
            'source_payload' => $row, 'proposed_payload' => $this->personAttributes($row),
            'candidate_payload' => ['people' => $people, 'churches' => $churches, 'users' => $users], 'warnings' => $warnings,
        ]);
    }

    private function reviewDecision(?ImportRun $run, string $rowId): ?ImportReviewItem
    {
        return $run?->reviewItems()->where('type', ImportReviewItem::TYPE_CODA_PROSPECT)->where('source_key', 'row:'.$rowId)->whereIn('status', ['approved', 'skipped'])->first();
    }

    private function memberByRowId(string $rowId): ?CampaignMember
    {
        $reference = ExternalReference::query()->where('source', self::SOURCE)->where('external_id', 'row:'.$rowId)->where('referencable_type', CampaignMember::class)->first();

        return $reference ? CampaignMember::with('person')->find($reference->referencable_id) : null;
    }

    private function personAttributes(array $row, ?Church $church = null): array
    {
        return ['first_name' => $row['first_name'], 'last_name' => $row['last_name'], 'email' => $row['email'], 'phone' => $row['phone'], 'home_church_id' => $church?->id];
    }

    private function fillPersonBlanks(Person $person, array $row, ?Church $church): void
    {
        foreach ($this->personAttributes($row, $church) as $key => $value) {
            if ($key === 'phone') {
                PersonPhone::fillBlank($person, $value);

                continue;
            }

            if (blank($person->{$key}) && filled($value)) {
                $person->{$key} = $value;
            }
        }
        if ($person->isDirty()) {
            $person->save();
        }
    }

    private function statusMapping(?string $status): array
    {
        $status = $this->key((string) $status);

        $stage = match ($status) {
            '', 'not contacted', 'not yet contacted', 'new' => 'not_contacted',
            'no answer', 'called no answer', 'left message', 'left voicemail', 'attempted', 'call attempted' => 'attempted',
            'yes', 'verbal yes' => 'verbal_yes',
            'no', 'verbal no' => 'verbal_no',
            'maybe', 'verbal maybe' => 'maybe',
            'registered' => 'registered',
            'do not call', 'dnc' => 'do_not_call',
            default => null,
        };

        return [
            'stage' => $stage,
            'warning' => $stage === null ? 'Unknown Coda status "'.($status ?: '(blank)').'" requires review.' : null,
        ];
    }

    private function callOutcome(array $row): string
    {
        $sourceStatus = $this->key((string) $row['verbal_status']);
        if (in_array($sourceStatus, ['no answer', 'called no answer'], true)) {
            return 'no_answer';
        }
        if (in_array($sourceStatus, ['left message', 'left voicemail'], true)) {
            return 'left_message';
        }
        if (in_array($sourceStatus, ['do not call', 'dnc'], true)) {
            return 'do_not_call';
        }
        $status = $this->statusMapping($row['verbal_status'])['stage'];

        return match ($status) {
            'verbal_yes' => 'spoke_yes', 'verbal_no' => 'spoke_no', 'maybe' => 'spoke_maybe', default => 'other'
        };
    }

    private function key(string $value): string
    {
        return Str::of($value)->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();
    }

    private function dateValue(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        } try {
            return Carbon::parse($value)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    private function attendanceContext(int $year, mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || $this->key($value) === 'no') {
            return null;
        }

        return $year.': '.$value;
    }

    private function booleanValue(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'y', 'checked', 'do not call'], true) || $value === true;
    }
}

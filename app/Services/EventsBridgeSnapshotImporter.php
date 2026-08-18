<?php

namespace App\Services;

use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
use App\Models\ExternalReference;
use App\Models\ImportReviewItem;
use App\Models\ImportRun;
use App\Models\Person;
use App\Support\PersonPhone;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventsBridgeSnapshotImporter
{
    public const CONTRACT_VERSION = 'events-bridge-v2';

    private array $summary = [
        'events_processed' => 0,
        'event_years_created' => 0,
        'people_created' => 0,
        'people_linked' => 0,
        'people_needing_review' => 0,
        'churches_linked' => 0,
        'churches_needing_review' => 0,
        'attendances_created' => 0,
        'attendances_updated' => 0,
        'duplicates' => 0,
        'campaign_conversions' => 0,
        'skipped' => 0,
    ];

    private bool $dryRun = false;

    private ?ImportRun $reviewRun = null;

    private bool $reviewDecisionHandled = false;

    public function import(array $snapshot, ?ImportRun $run = null, bool $dryRun = false, ?ImportRun $reviewRun = null): array
    {
        $this->summary = array_fill_keys(array_keys($this->summary), 0);
        $this->dryRun = $dryRun;
        $this->reviewRun = $reviewRun;
        $this->validateSnapshot($snapshot);
        if ($dryRun) {
            $this->reviewSnapshot($snapshot, $run);

            return $this->summary;
        }

        $eventYear = DB::transaction(function () use ($snapshot): EventYear {
            $eventYear = $this->eventYear($snapshot['event']);
            $this->summary['events_processed']++;

            return $eventYear;
        });
        foreach ($snapshot['registrations'] as $registration) {
            if ($run?->fresh()->status === 'canceled') {
                break;
            }
            DB::transaction(fn () => $this->importRegistration($eventYear, $registration, $run));
        }

        return $this->summary;
    }

    private function validateSnapshot(array $snapshot): void
    {
        $validator = validator($snapshot, [
            'contract_version' => ['required', Rule::in([self::CONTRACT_VERSION])],
            'generated_at' => ['required', 'date'],
            'event' => ['required', 'array'],
            'event.id' => ['required', 'string', 'max:249'],
            'event.series_key' => ['required', 'string', 'max:248'],
            'event.name' => ['required', 'string', 'max:255'],
            'event.starts_on' => ['required', 'date_format:Y-m-d'],
            'event.ends_on' => ['required', 'date_format:Y-m-d'],
            'event.status' => ['required', Rule::in(['draft', 'active', 'closed', 'archived', 'cancelled'])],
            'event.updated_at' => ['required', 'date'],
            'services' => ['present', 'array'],
            'services.*.id' => ['required', 'string', 'max:255'],
            'services.*.name' => ['required', 'string', 'max:255'],
            'services.*.starts_at' => ['required', 'date'],
            'services.*.ends_at' => ['required', 'date', 'after:services.*.starts_at'],
            'services.*.location' => ['nullable', 'string', 'max:255'],
            'services.*.active' => ['required', 'boolean'],
            'services.*.updated_at' => ['required', 'date'],
            'registrations' => ['present', 'array'],
            'registrations.*.id' => ['required', 'string', 'max:255'],
            'registrations.*.status' => ['required', Rule::in(['active', 'cancelled', 'archived', 'draft', 'pending'])],
            'registrations.*.submitted_at' => ['required', 'date'],
            'registrations.*.cancelled_at' => ['nullable', 'date'],
            'registrations.*.updated_at' => ['required', 'date'],
            'registrations.*.service_ids' => ['present', 'array'],
            'registrations.*.service_ids.*' => ['string'],
            'registrations.*.contact' => ['required', 'array'],
            'registrations.*.contact.person_id' => ['required', 'string'],
            'registrations.*.contact.is_attending' => ['required', 'boolean'],
            'registrations.*.party_members' => ['present', 'array'],
            'registrations.*.party_members.*.id' => ['required', 'string', 'max:248'],
            'registrations.*.party_members.*.person_id' => ['nullable', 'string', 'max:248'],
            'registrations.*.party_members.*.first_name' => ['required', 'string', 'max:255'],
            'registrations.*.party_members.*.last_name' => ['required', 'string', 'max:255'],
            'registrations.*.party_members.*.gender' => ['required', Rule::in(['male', 'female'])],
            'registrations.*.party_members.*.registration_status' => ['required', Rule::in(['registered', 'cancelled', 'attended', 'no_show'])],
            'registrations.*.party_members.*.status_changed_at' => ['nullable', 'date'],
            'registrations.*.party_members.*.checked_in_at' => ['nullable', 'date'],
            'registrations.*.party_members.*.updated_at' => ['required', 'date'],
            'registrations.*.party_members.*.age_category' => ['required', Rule::in(['baby', 'child', 'teen', 'adult'])],
            'registrations.*.party_members.*.age_at_event' => ['nullable', 'integer', 'min:0', 'max:120'],
            'registrations.*.management_url' => ['nullable', 'url', 'max:255'],
            'registrations.*.lodging.requested' => ['required_with:registrations.*.lodging', 'boolean'],
            'registrations.*.lodging.program' => ['nullable', Rule::in(['alumni_ministry_guaranteed', 'full_time_ministry_waitlist', 'self_provided'])],
            'registrations.*.lodging.integration_status' => ['nullable', Rule::in(['not_requested', 'queued', 'submitted', 'retrying', 'failed', 'cancelled'])],
        ]);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $serviceIds = collect($snapshot['services'])->pluck('id')->map(fn ($id) => (string) $id);
        if ($serviceIds->uniqueStrict()->count() !== $serviceIds->count()) {
            throw ValidationException::withMessages(['services' => 'Service IDs must be unique.']);
        }
        $forbiddenKeys = ['special_lodging_needs', 'requested_nights', 'rooms_requested', 'room_count', 'room_number', 'room_numbers', 'eligibility_review_notes', 'review_notes', 'hotel_placement', 'waitlist_position'];
        $registrationIds = collect($snapshot['registrations'])->pluck('id');
        if ($registrationIds->uniqueStrict()->count() !== $registrationIds->count()) {
            throw ValidationException::withMessages(['registrations' => 'Registration IDs must be globally unique.']);
        }
        $allMemberIds = collect();
        foreach ($snapshot['registrations'] as $index => $registration) {
            $flattenedKeys = collect($this->recursiveKeys($registration));
            if ($flattenedKeys->intersect($forbiddenKeys)->isNotEmpty()) {
                throw ValidationException::withMessages(["registrations.{$index}" => 'The Events snapshot contains fields outside the Bridge lodging boundary.']);
            }
            $lodging = $registration['lodging'] ?? null;
            if ($lodging !== null && array_diff(array_keys($lodging), ['requested', 'program', 'integration_status']) !== []) {
                throw ValidationException::withMessages(["registrations.{$index}.lodging" => 'The Events snapshot contains lodging fields outside the Bridge allow-list.']);
            }
            foreach ($registration['party_members'] as $memberIndex => $member) {
                $status = $registration['status'] === 'cancelled' || $member['registration_status'] === 'cancelled'
                    ? 'cancelled'
                    : $member['registration_status'];
                if ($status !== 'cancelled' && ($member['checked_in_at'] ?? null)) {
                    $status = 'attended';
                }
                $hasSemanticTimestamp = match ($status) {
                    'registered' => filled($registration['submitted_at']),
                    'attended' => filled($member['checked_in_at'] ?? null) || filled($member['status_changed_at'] ?? null),
                    'cancelled' => $registration['status'] === 'cancelled'
                        ? filled($registration['cancelled_at'] ?? null)
                        : filled($member['status_changed_at'] ?? null),
                    'no_show' => filled($member['status_changed_at'] ?? null),
                };
                if (! $hasSemanticTimestamp) {
                    throw ValidationException::withMessages(["registrations.{$index}.party_members.{$memberIndex}.status_changed_at" => 'A semantic status timestamp is required.']);
                }
            }
            $allMemberIds = $allMemberIds->concat(collect($registration['party_members'])->pluck('id'));
            if (data_get($registration, 'contact.is_attending')) {
                $contactMatches = collect($registration['party_members'])->where('person_id', data_get($registration, 'contact.person_id'))->count();
                if ($contactMatches !== 1) {
                    throw ValidationException::withMessages(["registrations.{$index}.contact.person_id" => 'An attending contact must match exactly one party member person ID.']);
                }
            }
            if (collect($registration['service_ids'])->diff($serviceIds)->isNotEmpty()) {
                throw ValidationException::withMessages(["registrations.{$index}.service_ids" => 'Registration references an unknown service ID.']);
            }
        }
        if ($allMemberIds->uniqueStrict()->count() !== $allMemberIds->count()) {
            throw ValidationException::withMessages(['registrations' => 'Registration member IDs must be globally unique.']);
        }
    }

    private function eventYear(array $data): EventYear
    {
        $seriesReference = $this->reference(Event::class, 'series:'.$data['series_key']);
        $event = $seriesReference ? Event::find($seriesReference->referencable_id) : null;
        if (! $event) {
            $event = Event::create([
                'name' => $data['name'],
                'type' => str_contains(Str::lower($data['name']), 'conference') ? 'conference' : 'other',
                'active' => $data['status'] !== 'archived',
                'source' => 'events_nwbbc',
            ]);
            $this->syncReference($event, 'series:'.$data['series_key'], ['series_key' => $data['series_key']]);
        } elseif ($data['status'] === 'archived' && $event->active) {
            $event->update(['active' => false]);
        }

        $eventReference = $this->reference(EventYear::class, 'event:'.$data['id']);
        $eventYear = $eventReference ? EventYear::find($eventReference->referencable_id) : null;
        $startsAt = Carbon::parse($data['starts_on'], config('app.display_timezone', 'America/Chicago'))->startOfDay()->utc();
        $endsAt = Carbon::parse($data['ends_on'], config('app.display_timezone', 'America/Chicago'))->startOfDay()->utc();
        $attributes = [
            'event_id' => $event->id,
            'year' => (int) substr($data['starts_on'], 0, 4),
            'name' => $data['name'],
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => match ($data['status']) {
                'cancelled' => 'cancelled', 'closed', 'archived' => 'completed', 'active' => 'open', default => 'planned'
            },
            'source' => 'events_nwbbc',
        ];
        if ($eventYear && $eventYear->status === 'completed' && data_get($eventReference?->metadata, 'events_status') === 'archived') {
            $attributes['status'] = 'completed';
        }
        if (! $eventYear) {
            $eventYear = EventYear::query()->updateOrCreate(['event_id' => $event->id, 'year' => $attributes['year']], $attributes);
            if ($eventYear->wasRecentlyCreated) {
                $this->summary['event_years_created']++;
            }
        } else {
            $eventYear->update($attributes);
        }
        $this->syncReference($eventYear, 'event:'.$data['id'], ['events_event_id' => $data['id'], 'series_key' => $data['series_key'], 'events_status' => $data['status']]);

        return $eventYear->refresh();
    }

    private function importRegistration(EventYear $eventYear, array $registration, ?ImportRun $run): void
    {
        if (in_array($registration['status'], ['draft', 'pending'], true)) {
            $this->summary['skipped'] += count($registration['party_members']);

            return;
        }

        $church = $this->resolveChurch($registration['church_or_ministry'] ?? null, $run);
        foreach ($registration['party_members'] as $memberData) {
            $person = $this->resolvePerson($memberData, $church, $run);
            if (! $person) {
                $this->summary['skipped']++;

                continue;
            }

            $status = $registration['status'] === 'cancelled' || $memberData['registration_status'] === 'cancelled'
                ? 'cancelled'
                : $memberData['registration_status'];
            if ($status !== 'cancelled' && ($memberData['checked_in_at'] ?? null)) {
                $status = 'attended';
            }
            $occurredAt = $this->statusOccurredAt($status, $memberData, $registration);
            $metadata = [
                'events_registration_id' => $registration['id'],
                'events_member_id' => $memberData['id'],
                'events_person_id' => $memberData['person_id'],
                'service_ids' => $registration['service_ids'] ?? [],
                'age_at_event' => $memberData['age_at_event'] ?? null,
                'age_category' => $memberData['age_category'] ?? null,
                'lodging' => $registration['lodging'] ?? null,
                'management_url' => $registration['management_url'] ?? null,
                'submitted_at' => $registration['submitted_at'] ?? null,
                'cancelled_at' => $registration['cancelled_at'] ?? null,
            ];
            $externalId = 'member:'.$memberData['id'];
            $reference = $this->reference(EventAttendance::class, $externalId);
            $attendance = $reference ? EventAttendance::find($reference->referencable_id) : null;
            $attendance ??= EventAttendance::query()->where('event_year_id', $eventYear->id)->where('person_id', $person->id)->first();
            $created = ! $attendance;
            if (! $attendance) {
                $attendance = EventAttendance::create([
                    'event_id' => $eventYear->event_id, 'event_year_id' => $eventYear->id,
                    'person_id' => $person->id, 'church_id' => $church?->id, 'status' => $status,
                    'occurred_at' => $occurredAt, 'source' => 'events_nwbbc', 'metadata' => $metadata,
                ]);
            } else {
                $effectiveStatus = $attendance->status === 'attended' && $status === 'registered' ? 'attended' : $status;
                $effectiveOccurredAt = $effectiveStatus === $attendance->status ? $attendance->occurred_at : $occurredAt;
                $changed = $attendance->status !== $effectiveStatus || $attendance->metadata !== $metadata || (int) $attendance->church_id !== (int) $church?->id;
                $attendance->update(['church_id' => $church?->id, 'status' => $effectiveStatus, 'occurred_at' => $effectiveOccurredAt, 'metadata' => $metadata]);
                $this->summary[$changed ? 'attendances_updated' : 'duplicates']++;
            }
            $reference = $this->syncReference($attendance, $externalId, $metadata, $registration['management_url'] ?? null);
            if (! $attendance->external_reference_id) {
                $attendance->update(['external_reference_id' => $reference->id]);
            }
            $attendance->refresh();
            app(EventAttendanceStatusRecorder::class)->record($attendance, 'registered', Carbon::parse($registration['submitted_at']), 'events_nwbbc', $reference, metadata: $metadata);
            if ($status !== 'registered') {
                app(EventAttendanceStatusRecorder::class)->record($attendance, $status, $occurredAt, 'events_nwbbc', $reference, metadata: $metadata);
            }
            if ($created) {
                $this->summary['attendances_created']++;
            }

            if ($registration['status'] === 'active' && in_array($status, ['registered', 'attended'], true)) {
                $registeredAt = Carbon::parse($registration['submitted_at']);
                $this->summary['campaign_conversions'] += app(CampaignRegistrationConversionService::class)->convert($eventYear, $person, $registration['id'], $memberData['person_id'], $registeredAt, $run);
            }
        }
    }

    private function resolvePerson(array $data, ?Church $church, ?ImportRun $run): ?Person
    {
        $externalId = filled($data['person_id'] ?? null) ? 'person:'.$data['person_id'] : 'unresolved-member:'.$data['id'];
        if (! $this->dryRun && $this->reviewRun) {
            $this->reviewDecisionHandled = false;
            if ($person = $this->personFromReviewDecision($data, $church, $externalId)) {
                return $person;
            }
            if ($this->reviewDecisionHandled) {
                return null;
            }
        }
        if ($reference = $this->reference(Person::class, $externalId)) {
            $this->summary['people_linked']++;

            return Person::find($reference->referencable_id);
        }

        $queries = collect();
        if (filled($data['email'] ?? null)) {
            $queries->push(Person::query()->whereRaw('lower(email) = ?', [strtolower($data['email'])]));
        }
        if ($phone = PhoneNumber::normalizeForStorage($data['phone'] ?? null)) {
            $queries->push(PersonPhone::whereMatches(Person::query(), $phone));
        }
        $matches = $queries->flatMap(fn ($query) => $query->limit(2)->get())->unique('id');
        $nameAgrees = $matches->count() === 1
            && $this->normalizeName($matches->first()->first_name) === $this->normalizeName($data['first_name'] ?? '')
            && $this->normalizeName($matches->first()->last_name) === $this->normalizeName($data['last_name'] ?? '');
        if ($nameAgrees && filled($data['person_id'] ?? null)) {
            $person = $matches->first();
            if (! $this->dryRun) {
                $this->syncReference($person, $externalId, ['events_person_id' => $data['person_id']]);
            }
            $this->summary['people_linked']++;

            return $person;
        }

        if (! $this->dryRun) {
            $this->reviewDecisionHandled = false;
            if ($person = $this->personFromReviewDecision($data, $church, $externalId)) {
                return $person;
            }
            if ($this->reviewDecisionHandled) {
                return null;
            }
        }

        $this->reviewPerson(
            $data,
            $church,
            $run,
            blank($data['person_id'] ?? null)
                ? 'Missing stable Events person ID; review this registration member identity.'
                : ($matches->isEmpty() ? 'New person requires review.' : ($matches->count() === 1 ? 'Exact contact fields conflict with the source name.' : 'Multiple exact identity matches found.')),
            $matches->isEmpty() ? 'create_person' : 'match_person',
            $matches->map(fn (Person $person) => ['id' => $person->id, 'name' => $person->full_name])->all(),
        );

        return null;
    }

    private function resolveChurch(?array $data, ?ImportRun $run): ?Church
    {
        if (! $data || blank($data['id'] ?? null)) {
            return null;
        }
        $externalId = 'church:'.$data['id'];
        if (! $this->dryRun && $this->reviewRun) {
            $this->reviewDecisionHandled = false;
            if ($church = $this->churchFromReviewDecision($data, $externalId)) {
                return $church;
            }
            if ($this->reviewDecisionHandled) {
                return null;
            }
        }
        if ($reference = $this->reference(Church::class, $externalId)) {
            $this->summary['churches_linked']++;

            return Church::find($reference->referencable_id);
        }
        $matches = Church::query()->whereRaw('lower(name) = ?', [strtolower(trim($data['name']))])
            ->whereRaw('lower(address_city) = ?', [strtolower(trim($data['city'] ?? ''))])
            ->where('address_state', strtoupper(trim($data['state'] ?? '')))->limit(2)->get();
        if ($matches->count() === 1) {
            $church = $matches->first();
            if (! $this->dryRun) {
                $this->syncReference($church, $externalId, ['events_church_id' => $data['id']]);
            }
            $this->summary['churches_linked']++;

            return $church;
        }
        if (! $this->dryRun) {
            $this->reviewDecisionHandled = false;
            if ($church = $this->churchFromReviewDecision($data, $externalId)) {
                return $church;
            }
            if ($this->reviewDecisionHandled) {
                return null;
            }
        }
        $this->summary['churches_needing_review']++;
        if ($run) {
            ImportReviewItem::query()->updateOrCreate(['import_run_id' => $run->id, 'source_key' => $externalId], [
                'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_CHURCH, 'source_id' => $data['id'], 'status' => 'pending',
                'proposed_action' => $matches->isEmpty() ? 'create_church' : 'match_church', 'source_payload' => $data,
                'candidate_payload' => $matches->map(fn (Church $church) => ['id' => $church->id, 'name' => $church->display_name])->all(),
                'warnings' => [$matches->isEmpty() ? 'New church requires review.' : 'Multiple exact church matches found.'],
            ]);
        }

        return null;
    }

    private function churchFromReviewDecision(array $data, string $externalId): ?Church
    {
        if (! $this->reviewRun) {
            return null;
        }
        $item = ImportReviewItem::query()
            ->where('import_run_id', $this->reviewRun->id)
            ->where('type', ImportReviewItem::TYPE_EVENTS_NWBBC_CHURCH)
            ->where('source_key', $externalId)
            ->whereIn('status', ['approved', 'skipped'])
            ->lockForUpdate()
            ->first();
        if (! $item) {
            return null;
        }
        $this->reviewDecisionHandled = true;
        if ($item->status === 'skipped' || $item->selected_action === 'skip') {
            return null;
        }

        $church = in_array($item->selected_action, ['match_church', 'create_church'], true) && $item->selected_church_id
            ? Church::find($item->selected_church_id)
            : null;
        if (! $church && $item->selected_action === 'create_church' && filled($data['name'] ?? null)) {
            $church = Church::create([
                'name' => trim($data['name']),
                'address_city' => filled($data['city'] ?? null) ? trim($data['city']) : null,
                'address_state' => filled($data['state'] ?? null) ? strtoupper(trim($data['state'])) : null,
            ]);
            $item->selected_church_id = $church->id;
        }
        if (! $church) {
            return null;
        }

        $this->syncReference($church, $externalId, ['events_church_id' => $data['id'], 'review_item_id' => $item->id]);
        $item->applied_at = now();
        $item->save();
        $this->summary['churches_linked']++;

        return $church;
    }

    private function reviewPerson(array $data, ?Church $church, ?ImportRun $run, string $warning, string $proposedAction = 'match_person', array $candidates = []): void
    {
        $this->summary['people_needing_review']++;
        if (! $run) {
            return;
        }
        ImportReviewItem::query()->updateOrCreate(['import_run_id' => $run->id, 'source_key' => filled($data['person_id'] ?? null) ? 'person:'.$data['person_id'] : 'unresolved-member:'.$data['id']], [
            'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON, 'source_id' => $data['person_id'] ?? $data['id'], 'status' => 'pending',
            'proposed_action' => $proposedAction, 'source_payload' => ['person' => $data, 'church_id' => $church?->id],
            'proposed_payload' => $this->personAttributes($data, $church), 'candidate_payload' => $candidates, 'warnings' => [$warning],
        ]);
    }

    private function personFromReviewDecision(array $data, ?Church $church, string $externalId): ?Person
    {
        if (! $this->reviewRun) {
            return null;
        }
        $item = ImportReviewItem::query()
            ->where('import_run_id', $this->reviewRun->id)
            ->where('type', ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON)
            ->where('source_key', $externalId)
            ->whereIn('status', ['approved', 'skipped'])
            ->lockForUpdate()
            ->first();
        if (! $item || $item->status === 'skipped' || $item->selected_action === 'skip') {
            if ($item) {
                $this->reviewDecisionHandled = true;
            }

            return null;
        }

        $this->reviewDecisionHandled = true;

        $attributes = $this->personAttributes($data, $church);
        $person = in_array($item->selected_action, ['match_person', 'create_person'], true) && $item->selected_person_id
            ? Person::find($item->selected_person_id)
            : null;
        if (! $person && $item->selected_action === 'create_person' && filled($attributes['first_name']) && filled($attributes['last_name'])
            && collect([$attributes['email'], $attributes['phone'], $attributes['birthday'], $attributes['home_church_id']])->filter()->isNotEmpty()) {
            $person = Person::create($attributes);
            if ($person->home_church_id) {
                $person->syncChurchAffiliationFromLegacy();
            }
            $this->summary['people_created']++;
            $item->selected_person_id = $person->id;
        }
        if (! $person) {
            return null;
        }

        $this->syncReference($person, $externalId, ['events_person_id' => $data['person_id'] ?? null, 'events_member_id' => $data['id'], 'review_item_id' => $item->id]);
        $item->applied_at = now();
        $item->save();
        $this->summary['people_linked']++;

        return $person;
    }

    private function normalizeName(mixed $value): string
    {
        return Str::lower(trim(preg_replace('/\s+/', ' ', (string) $value) ?? ''));
    }

    private function personAttributes(array $data, ?Church $church): array
    {
        return [
            'first_name' => trim((string) ($data['first_name'] ?? '')) ?: null,
            'last_name' => trim((string) ($data['last_name'] ?? '')) ?: null,
            'email' => filled($data['email'] ?? null) ? strtolower(trim($data['email'])) : null,
            'phone' => PhoneNumber::normalizeForStorage($data['phone'] ?? null),
            'birthday' => $data['birthdate'] ?? null,
            'gender' => $data['gender'] ?? null,
            'home_church_id' => $church?->id,
        ];
    }

    private function statusOccurredAt(string $status, array $member, array $registration): Carbon
    {
        $timestamp = match ($status) {
            'registered' => $registration['submitted_at'],
            'attended' => $member['checked_in_at'] ?? $member['status_changed_at'] ?? null,
            'cancelled' => $registration['status'] === 'cancelled'
                ? ($registration['cancelled_at'] ?? null)
                : ($member['status_changed_at'] ?? null),
            'no_show' => $member['status_changed_at'] ?? null,
        };
        if (blank($timestamp)) {
            throw ValidationException::withMessages(['registrations' => "A semantic timestamp is required for {$status} status."]);
        }

        return Carbon::parse($timestamp);
    }

    private function reviewSnapshot(array $snapshot, ?ImportRun $run): void
    {
        $this->summary['events_processed']++;
        foreach ($snapshot['registrations'] as $registration) {
            if (in_array($registration['status'], ['draft', 'pending'], true)) {
                continue;
            }
            $church = $this->resolveChurch($registration['church_or_ministry'] ?? null, $run);
            foreach ($registration['party_members'] as $member) {
                $this->resolvePerson($member, $church, $run);
            }
        }
    }

    private function reference(string $type, string $externalId): ?ExternalReference
    {
        return ExternalReference::query()->where('source', 'events_nwbbc')->where('referencable_type', $type)->where('external_id', $externalId)->first();
    }

    private function syncReference(Model $model, string $externalId, array $metadata = [], ?string $url = null): ExternalReference
    {
        return ExternalReference::query()->updateOrCreate([
            'source' => 'events_nwbbc', 'external_id' => $externalId, 'referencable_type' => $model::class,
        ], ['referencable_id' => $model->getKey(), 'external_url' => $url, 'metadata' => $metadata, 'last_synced_at' => now()]);
    }

    private function recursiveKeys(array $value): array
    {
        $keys = [];
        foreach ($value as $key => $item) {
            if (is_string($key)) {
                $keys[] = $key;
            }
            if (is_array($item)) {
                $keys = array_merge($keys, $this->recursiveKeys($item));
            }
        }

        return $keys;
    }
}

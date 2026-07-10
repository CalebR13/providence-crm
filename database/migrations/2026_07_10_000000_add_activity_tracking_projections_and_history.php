<?php

use App\Models\Church;
use App\Models\Person;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            if (Schema::hasColumn('people', 'last_activity_date')) {
                $table->dropColumn('last_activity_date');
            }
        });

        Schema::table('people', function (Blueprint $table) {
            if (! Schema::hasColumn('people', 'last_contacted_at')) {
                $table->timestamp('last_contacted_at')->nullable()->after('notes')->index();
            }

            if (! Schema::hasColumn('people', 'last_engagement_at')) {
                $table->timestamp('last_engagement_at')->nullable()->after('last_contacted_at')->index();
            }

            if (! Schema::hasColumn('people', 'last_timeline_at')) {
                $table->timestamp('last_timeline_at')->nullable()->after('last_engagement_at')->index();
            }
        });

        if (! Schema::hasTable('event_attendance_status_events')) {
            Schema::create('event_attendance_status_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_attendance_id')->nullable()->constrained('event_attendances')->cascadeOnDelete();
                $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
                $table->foreignId('event_year_id')->nullable()->constrained('event_years')->nullOnDelete();
                $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
                $table->foreignId('church_id')->nullable()->constrained('churches')->nullOnDelete();
                $table->string('status')->index();
                $table->timestamp('occurred_at')->nullable()->index();
                $table->string('source')->nullable()->index();
                $table->foreignId('external_reference_id')->nullable()->constrained('external_references')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['person_id', 'occurred_at'], 'event_status_events_person_occurred_index');
                $table->index(['church_id', 'occurred_at'], 'event_status_events_church_occurred_index');
                $table->index(['event_year_id', 'status'], 'event_status_events_year_status_index');
            });
        }

        if (! Schema::hasTable('person_change_events')) {
            Schema::create('person_change_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
                $table->string('event_type')->index();
                $table->nullableMorphs('subject');
                $table->string('field')->nullable()->index();
                $table->json('old_value')->nullable();
                $table->json('new_value')->nullable();
                $table->string('summary');
                $table->timestamp('occurred_at')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('source')->nullable()->index();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['person_id', 'occurred_at'], 'person_change_events_person_occurred_index');
            });
        }

        $this->backfillEventStatusEvents();
        $this->backfillPersonProjections();
    }

    public function down(): void
    {
        Schema::dropIfExists('person_change_events');
        Schema::dropIfExists('event_attendance_status_events');

        Schema::table('people', function (Blueprint $table) {
            foreach (['last_contacted_at', 'last_engagement_at', 'last_timeline_at'] as $column) {
                if (Schema::hasColumn('people', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('people', function (Blueprint $table) {
            if (! Schema::hasColumn('people', 'last_activity_date')) {
                $table->date('last_activity_date')->nullable()->after('notes');
            }
        });
    }

    private function backfillEventStatusEvents(): void
    {
        DB::table('event_attendances')
            ->leftJoin('event_years', 'event_years.id', '=', 'event_attendances.event_year_id')
            ->select([
                'event_attendances.id',
                'event_attendances.event_id',
                'event_attendances.event_year_id',
                'event_attendances.person_id',
                'event_attendances.church_id',
                'event_attendances.status',
                'event_attendances.occurred_at',
                'event_attendances.source',
                'event_attendances.external_reference_id',
                'event_attendances.created_at',
                'event_attendances.updated_at',
                'event_years.starts_at as event_starts_at',
            ])
            ->orderBy('event_attendances.id')
            ->chunk(500, function ($attendances): void {
                $now = now();

                foreach ($attendances as $attendance) {
                    DB::table('event_attendance_status_events')->insert([
                        'event_attendance_id' => $attendance->id,
                        'event_id' => $attendance->event_id,
                        'event_year_id' => $attendance->event_year_id,
                        'person_id' => $attendance->person_id,
                        'church_id' => $attendance->church_id,
                        'status' => $attendance->status,
                        'occurred_at' => $attendance->occurred_at ?: ($attendance->event_starts_at ?: $attendance->created_at),
                        'source' => $attendance->source,
                        'external_reference_id' => $attendance->external_reference_id,
                        'metadata' => json_encode(['backfilled' => true]),
                        'created_at' => $attendance->created_at ?: $now,
                        'updated_at' => $attendance->updated_at ?: $now,
                    ]);
                }
            });
    }

    private function backfillPersonProjections(): void
    {
        DB::table('people')
            ->select('id')
            ->orderBy('id')
            ->chunkById(500, function ($people): void {
                foreach ($people as $person) {
                    $lastContactedAt = $this->latestActivityAt($person->id, communicationOnly: true);
                    $lastEngagementAt = collect([
                        $this->latestActivityAt($person->id),
                        $this->latestEventStatusAt($person->id),
                        $this->latestSpeakerAt($person->id),
                    ])->filter()->max();
                    $lastTimelineAt = collect([
                        $lastEngagementAt,
                        $this->latestNoteAt($person->id),
                        $this->latestChurchAffiliationAt($person->id),
                    ])->filter()->max();

                    DB::table('people')
                        ->where('id', $person->id)
                        ->update([
                            'last_contacted_at' => $lastContactedAt,
                            'last_engagement_at' => $lastEngagementAt,
                            'last_timeline_at' => $lastTimelineAt,
                        ]);
                }
            });
    }

    private function latestActivityAt(int $personId, bool $communicationOnly = false): ?string
    {
        return DB::table('activity_targets')
            ->join('activities', 'activities.id', '=', 'activity_targets.activity_id')
            ->where('activity_targets.target_type', Person::class)
            ->where('activity_targets.target_id', $personId)
            ->when($communicationOnly, fn ($query) => $query->where('activities.category', 'communication'))
            ->max('activities.occurred_at');
    }

    private function latestEventStatusAt(int $personId): ?string
    {
        return DB::table('event_attendance_status_events')
            ->where('person_id', $personId)
            ->max('occurred_at');
    }

    private function latestSpeakerAt(int $personId): ?string
    {
        return DB::table('event_speakers')
            ->leftJoin('event_years', 'event_years.id', '=', 'event_speakers.event_year_id')
            ->where('event_speakers.person_id', $personId)
            ->whereIn('event_speakers.status', ['confirmed', 'pending'])
            ->selectRaw('MAX(COALESCE(event_years.starts_at, event_speakers.updated_at, event_speakers.created_at)) as latest_at')
            ->value('latest_at');
    }

    private function latestNoteAt(int $personId): ?string
    {
        return DB::table('notes')
            ->where('notable_type', Person::class)
            ->where('notable_id', $personId)
            ->max('created_at');
    }

    private function latestChurchAffiliationAt(int $personId): ?string
    {
        return DB::table('church_affiliations')
            ->where('person_id', $personId)
            ->selectRaw('MAX(COALESCE(started_at, ended_at, updated_at, created_at)) as latest_at')
            ->value('latest_at');
    }
};

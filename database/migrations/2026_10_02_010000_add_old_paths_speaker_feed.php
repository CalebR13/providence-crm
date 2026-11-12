<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Each step is skipped when it already exists: production databases were
        // left with this migration partly applied (MariaDB DDL is not
        // transactional), which made every later `migrate` fail here.
        if (! Schema::hasColumn('event_speakers', 'public_uuid')) {
            Schema::table('event_speakers', function (Blueprint $table): void {
                $table->uuid('public_uuid')->nullable()->unique()->after('id');
            });
        }

        if (! Schema::hasColumn('event_speakers', 'assignment_revision')) {
            Schema::table('event_speakers', function (Blueprint $table): void {
                $table->unsignedInteger('assignment_revision')->default(0)->after('public_uuid');
            });
        }

        DB::table('event_speakers')->whereNull('public_uuid')->orderBy('id')->eachById(function (object $speaker): void {
            DB::table('event_speakers')->where('id', $speaker->id)->update(['public_uuid' => (string) Str::uuid()]);
        });

        if (! Schema::hasTable('old_paths_speaker_assignment_history')) {
            $this->createAssignmentHistory();
        } else {
            $this->addMissingAssignmentHistoryIndexes();
        }

        if (! Schema::hasTable('old_paths_speaker_feed_snapshots')) {
            $this->createFeedSnapshots();
        }

        if (! Schema::hasTable('old_paths_speaker_feed_items')) {
            $this->createFeedItems();
        }
    }

    private function createAssignmentHistory(): void
    {
        Schema::create('old_paths_speaker_assignment_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_speaker_id')->nullable()->constrained('event_speakers')->nullOnDelete();
            $table->foreignId('event_year_id')->nullable()->constrained('event_years')->nullOnDelete();
            $table->uuid('occurrence_public_uuid')->index('old_paths_speaker_history_occurrence_uuid_index');
            $table->uuid('assignment_public_uuid')->index('old_paths_speaker_history_assignment_uuid_index');
            $table->uuid('person_public_uuid')->index('old_paths_speaker_history_person_uuid_index');
            $table->unsignedInteger('assignment_revision');
            $table->string('status', 20);
            $table->json('projection');
            $table->timestamp('projected_at');
            $table->timestamps();

            $table->unique(
                ['assignment_public_uuid', 'assignment_revision'],
                'old_paths_speaker_history_assignment_revision_unique'
            );
        });
    }

    /**
     * The original run created this table, then failed on its first index:
     * the default index name was longer than MariaDB's 64-character limit.
     */
    private function addMissingAssignmentHistoryIndexes(): void
    {
        $indexes = [
            'old_paths_speaker_history_occurrence_uuid_index' => 'occurrence_public_uuid',
            'old_paths_speaker_history_assignment_uuid_index' => 'assignment_public_uuid',
            'old_paths_speaker_history_person_uuid_index' => 'person_public_uuid',
        ];

        foreach ($indexes as $name => $column) {
            if (! Schema::hasIndex('old_paths_speaker_assignment_history', $name)) {
                Schema::table('old_paths_speaker_assignment_history', fn (Blueprint $table) => $table->index($column, $name));
            }
        }

        if (! Schema::hasIndex('old_paths_speaker_assignment_history', 'old_paths_speaker_history_assignment_revision_unique')) {
            Schema::table('old_paths_speaker_assignment_history', fn (Blueprint $table) => $table->unique(
                ['assignment_public_uuid', 'assignment_revision'],
                'old_paths_speaker_history_assignment_revision_unique'
            ));
        }
    }

    private function createFeedSnapshots(): void
    {
        Schema::create('old_paths_speaker_feed_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_year_id')->nullable()->constrained('event_years')->nullOnDelete();
            $table->uuid('occurrence_public_uuid')->index();
            $table->unsignedInteger('occurrence_revision');
            $table->unsignedInteger('feed_revision');
            $table->char('projection_hash', 64);
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->unique(
                ['occurrence_public_uuid', 'feed_revision'],
                'old_paths_speaker_feed_occurrence_revision_unique'
            );
        });
    }

    private function createFeedItems(): void
    {
        Schema::create('old_paths_speaker_feed_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feed_snapshot_id')->constrained('old_paths_speaker_feed_snapshots')->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->uuid('assignment_public_uuid')->index();
            $table->uuid('person_public_uuid')->index();
            $table->json('projection');
            $table->timestamps();

            $table->unique(['feed_snapshot_id', 'position'], 'old_paths_speaker_feed_snapshot_position_unique');
        });
    }

    public function down(): void
    {
        // Assignment identities, projection history, and delivered feed snapshots are durable integration records.
    }
};

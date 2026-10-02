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
        Schema::table('event_speakers', function (Blueprint $table): void {
            $table->uuid('public_uuid')->nullable()->unique()->after('id');
            $table->unsignedInteger('assignment_revision')->default(0)->after('public_uuid');
        });

        DB::table('event_speakers')->whereNull('public_uuid')->orderBy('id')->eachById(function (object $speaker): void {
            DB::table('event_speakers')->where('id', $speaker->id)->update(['public_uuid' => (string) Str::uuid()]);
        });

        Schema::create('old_paths_speaker_assignment_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_speaker_id')->nullable()->constrained('event_speakers')->nullOnDelete();
            $table->foreignId('event_year_id')->nullable()->constrained('event_years')->nullOnDelete();
            $table->uuid('occurrence_public_uuid')->index();
            $table->uuid('assignment_public_uuid')->index();
            $table->uuid('person_public_uuid')->index();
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

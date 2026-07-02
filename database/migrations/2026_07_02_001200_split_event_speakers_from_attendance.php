<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_speakers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('event_year_id')->constrained('event_years')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('status')->default('potential')->index();
            $table->text('notes')->nullable();
            $table->string('source')->nullable()->index();
            $table->timestamps();
            $table->unique(['event_year_id', 'person_id'], 'event_speakers_event_year_person_unique');
        });

        $now = now();

        DB::table('event_attendances')
            ->where('role', 'speaker')
            ->whereNotNull('person_id')
            ->whereNotNull('event_year_id')
            ->orderBy('id')
            ->get()
            ->each(function (object $attendance) use ($now) {
                DB::table('guest_speaker_profiles')->insertOrIgnore([
                    'person_id' => $attendance->person_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('event_speakers')->updateOrInsert([
                    'event_year_id' => $attendance->event_year_id,
                    'person_id' => $attendance->person_id,
                ], [
                    'event_id' => $attendance->event_id,
                    'status' => match ($attendance->status) {
                        'declined' => 'declined',
                        default => 'confirmed',
                    },
                    'source' => $attendance->source,
                    'created_at' => $attendance->created_at ?? $now,
                    'updated_at' => $attendance->updated_at ?? $now,
                ]);
            });

        DB::table('event_attendances')->where('role', 'speaker')->delete();

        Schema::table('event_attendances', function (Blueprint $table) {
            $table->dropIndex('event_attendances_role_index');
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('event_attendances', function (Blueprint $table) {
            $table->string('role')->default('attendee')->index()->after('status');
        });

        Schema::dropIfExists('event_speakers');
    }
};

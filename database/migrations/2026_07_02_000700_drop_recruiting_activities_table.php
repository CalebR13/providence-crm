<?php

use App\Models\Church;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('recruiting_activities')) {
            return;
        }

        DB::table('recruiting_activities')
            ->orderBy('id')
            ->chunk(500, function ($legacyActivities) {
                foreach ($legacyActivities as $legacyActivity) {
                    $activityId = $legacyActivity->activity_id ?? null;

                    if (! $activityId) {
                        $activityId = DB::table('activities')->insertGetId([
                            'type' => str($legacyActivity->type)->replace(' ', '_')->lower()->toString(),
                            'category' => 'recruiting',
                            'title' => $legacyActivity->name,
                            'body' => $legacyActivity->notes,
                            'occurred_at' => $legacyActivity->date,
                            'created_by' => null,
                            'source' => 'legacy_recruiting_activity',
                            'source_reference' => 'recruiting_activities:'.$legacyActivity->id,
                            'score_weight' => null,
                            'score_category' => null,
                            'decays' => false,
                            'decay_floor' => null,
                            'created_at' => $legacyActivity->created_at,
                            'updated_at' => $legacyActivity->updated_at,
                        ]);
                    }

                    if ($legacyActivity->church_id) {
                        DB::table('activity_targets')->updateOrInsert([
                            'activity_id' => $activityId,
                            'target_type' => Church::class,
                            'target_id' => $legacyActivity->church_id,
                            'role' => 'church',
                        ], [
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            });

        Schema::dropIfExists('recruiting_activities');
    }

    public function down(): void
    {
        Schema::create('recruiting_activities', function ($table) {
            $table->id();
            $table->foreignId('activity_id')->nullable()->constrained('activities')->nullOnDelete();
            $table->string('name');
            $table->string('type');
            $table->date('date');
            $table->foreignId('church_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location')->nullable();
            $table->unsignedInteger('attendee_count')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }
};

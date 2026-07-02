<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('target_audience')->nullable()->after('type')->index();
            $table->string('default_location')->nullable()->after('target_audience');
            $table->boolean('active')->default(true)->after('default_location')->index();
        });

        Schema::create('event_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->unsignedSmallInteger('year')->index();
            $table->string('name')->nullable();
            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('ends_at')->nullable();
            $table->string('location')->nullable();
            $table->string('status')->default('planned')->index();
            $table->string('source')->nullable()->index();
            $table->timestamps();
            $table->unique(['event_id', 'year']);
        });

        Schema::table('event_attendances', function (Blueprint $table) {
            $table->foreignId('event_year_id')->nullable()->after('event_id')->constrained('event_years')->nullOnDelete();
        });

        $events = DB::table('events')->get();

        foreach ($events as $event) {
            $year = $this->yearFor($event);

            $eventYearId = DB::table('event_years')->insertGetId([
                'event_id' => $event->id,
                'year' => $year,
                'name' => $event->season ?: null,
                'starts_at' => $event->starts_at,
                'ends_at' => $event->ends_at,
                'location' => $event->location,
                'status' => $event->starts_at && strtotime($event->starts_at) < time() ? 'completed' : 'planned',
                'source' => $event->source,
                'created_at' => $event->created_at,
                'updated_at' => $event->updated_at,
            ]);

            DB::table('event_attendances')
                ->where('event_id', $event->id)
                ->update(['event_year_id' => $eventYearId]);
        }
    }

    public function down(): void
    {
        Schema::table('event_attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('event_year_id');
        });

        Schema::dropIfExists('event_years');

        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['target_audience']);
            $table->dropIndex(['active']);
            $table->dropColumn(['target_audience', 'default_location', 'active']);
        });
    }

    private function yearFor(object $event): int
    {
        if ($event->starts_at) {
            return (int) date('Y', strtotime($event->starts_at));
        }

        if ($event->season && preg_match('/\b(19|20)\d{2}\b/', $event->season, $matches)) {
            return (int) $matches[0];
        }

        return (int) date('Y');
    }
};

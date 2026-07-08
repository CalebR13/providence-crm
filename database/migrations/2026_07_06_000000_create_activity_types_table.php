<?php

use App\Models\ActivityType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('category')->index();
            $table->string('status')->default(ActivityType::STATUS_ACTIVE)->index();
            $table->timestamps();
        });

        $now = now();
        $defaultTypes = ActivityType::defaultTypes()->keyBy('slug');
        $existingTypes = DB::table('activities')
            ->select('type')
            ->distinct()
            ->whereNotNull('type')
            ->pluck('type')
            ->filter()
            ->map(fn (string $slug) => [
                'slug' => $slug,
                'name' => $defaultTypes->get($slug)['name'] ?? str($slug)->replace('_', ' ')->title()->toString(),
                'category' => $defaultTypes->get($slug)['category'] ?? 'activity',
            ]);

        ActivityType::defaultTypes()
            ->merge($existingTypes)
            ->unique('slug')
            ->values()
            ->each(function (array $type) use ($now): void {
                DB::table('activity_types')->insert([
                    'name' => $type['name'],
                    'slug' => $type['slug'],
                    'description' => null,
                    'category' => $type['category'],
                    'status' => ActivityType::STATUS_ACTIVE,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_types');
    }
};

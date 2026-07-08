<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('recruiting_profiles')) {
            return;
        }

        DB::table('recruiting_profiles')
            ->where('engagement_stage', 'declined')
            ->update(['engagement_stage' => 'not_interested']);

        if (! Schema::hasColumn('recruiting_profiles', 'inactive_at')) {
            Schema::table('recruiting_profiles', function (Blueprint $table) {
                $table->timestamp('inactive_at')->nullable()->index()->after('recruiter_id');
            });
        }

        if (! Schema::hasColumn('recruiting_profiles', 'inactive_reason')) {
            Schema::table('recruiting_profiles', function (Blueprint $table) {
                $table->string('inactive_reason')->nullable()->index()->after('inactive_at');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('recruiting_profiles')) {
            return;
        }

        if (Schema::hasColumn('recruiting_profiles', 'inactive_reason')) {
            Schema::table('recruiting_profiles', function (Blueprint $table) {
                $table->dropColumn('inactive_reason');
            });
        }

        if (Schema::hasColumn('recruiting_profiles', 'inactive_at')) {
            Schema::table('recruiting_profiles', function (Blueprint $table) {
                $table->dropColumn('inactive_at');
            });
        }
    }
};

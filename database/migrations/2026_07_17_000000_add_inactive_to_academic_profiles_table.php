<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('academic_profiles')) {
            return;
        }

        if (! Schema::hasColumn('academic_profiles', 'inactive_at')) {
            Schema::table('academic_profiles', function (Blueprint $table) {
                $table->timestamp('inactive_at')->nullable()->index()->after('completion_status');
            });
        }

        if (! Schema::hasColumn('academic_profiles', 'inactive_reason')) {
            Schema::table('academic_profiles', function (Blueprint $table) {
                $table->string('inactive_reason')->nullable()->after('inactive_at');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('academic_profiles')) {
            return;
        }

        if (Schema::hasColumn('academic_profiles', 'inactive_reason')) {
            Schema::table('academic_profiles', function (Blueprint $table) {
                $table->dropColumn('inactive_reason');
            });
        }

        if (Schema::hasColumn('academic_profiles', 'inactive_at')) {
            Schema::table('academic_profiles', function (Blueprint $table) {
                $table->dropColumn('inactive_at');
            });
        }
    }
};

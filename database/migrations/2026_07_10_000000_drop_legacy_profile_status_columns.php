<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('recruiting_profiles') && Schema::hasColumn('recruiting_profiles', 'profile_status')) {
            Schema::table('recruiting_profiles', function (Blueprint $table) {
                try {
                    $table->dropIndex('recruiting_profiles_profile_status_index');
                } catch (Throwable) {
                    // The index may already be gone in environments that ran partial cleanup.
                }

                $table->dropColumn('profile_status');
            });
        }

        if (Schema::hasTable('people') && Schema::hasColumn('people', 'relationship_status')) {
            Schema::table('people', function (Blueprint $table) {
                try {
                    $table->dropIndex('people_status_created_index');
                } catch (Throwable) {
                    // The index may already be gone in environments that ran the prior cleanup.
                }

                $table->dropColumn('relationship_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('people') && ! Schema::hasColumn('people', 'relationship_status')) {
            Schema::table('people', function (Blueprint $table) {
                $table->string('relationship_status')->default('never_attended')->after('major_studied');
            });
        }

        if (Schema::hasTable('recruiting_profiles') && ! Schema::hasColumn('recruiting_profiles', 'profile_status')) {
            Schema::table('recruiting_profiles', function (Blueprint $table) {
                $table->string('profile_status')->nullable()->index()->after('person_id');
            });
        }
    }
};

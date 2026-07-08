<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('recruiting_profiles') || Schema::hasColumn('recruiting_profiles', 'recruiter_id')) {
            return;
        }

        Schema::table('recruiting_profiles', function (Blueprint $table) {
            $table->foreignId('recruiter_id')
                ->nullable()
                ->after('recruited_church_id')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('recruiting_profiles') || ! Schema::hasColumn('recruiting_profiles', 'recruiter_id')) {
            return;
        }

        Schema::table('recruiting_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recruiter_id');
        });
    }
};

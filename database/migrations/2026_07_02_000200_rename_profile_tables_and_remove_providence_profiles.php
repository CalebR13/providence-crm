<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('providence_profiles');

        if (Schema::hasTable('prospect_profiles') && ! Schema::hasTable('recruiting_profiles')) {
            Schema::rename('prospect_profiles', 'recruiting_profiles');
        }

        if (Schema::hasTable('student_profiles') && ! Schema::hasTable('academic_profiles')) {
            Schema::rename('student_profiles', 'academic_profiles');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('academic_profiles') && ! Schema::hasTable('student_profiles')) {
            Schema::rename('academic_profiles', 'student_profiles');
        }

        if (Schema::hasTable('recruiting_profiles') && ! Schema::hasTable('prospect_profiles')) {
            Schema::rename('recruiting_profiles', 'prospect_profiles');
        }
    }
};

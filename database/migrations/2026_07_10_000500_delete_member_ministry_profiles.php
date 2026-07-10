<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ministry_profiles') || ! Schema::hasColumn('ministry_profiles', 'primary_role')) {
            return;
        }

        DB::table('ministry_profiles')
            ->where('primary_role', 'member')
            ->delete();
    }

    public function down(): void
    {
        // Deleted member-only ministry profiles cannot be restored safely.
    }
};

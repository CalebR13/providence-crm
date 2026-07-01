<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->boolean('has_providence_profile')->default(false)->after('notes');
            $table->boolean('has_ministry_profile')->default(false)->after('has_providence_profile');
            $table->string('ministry_role')->nullable()->after('has_ministry_profile');
        });

        DB::table('people')
            ->whereIn('relationship_status', ['prospect', 'applicant', 'current_student', 'alumni', 'former_student'])
            ->update(['has_providence_profile' => true]);

        DB::table('people')
            ->whereIn('relationship_status', ['prospect', 'applicant'])
            ->whereIn('recruiting_status', ['not_interested', 'declined'])
            ->update(['relationship_status' => 'did_not_attend']);
    }

    public function down(): void
    {
        DB::table('people')
            ->where('relationship_status', 'did_not_attend')
            ->update(['relationship_status' => 'prospect']);

        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn(['has_providence_profile', 'has_ministry_profile', 'ministry_role']);
        });
    }
};

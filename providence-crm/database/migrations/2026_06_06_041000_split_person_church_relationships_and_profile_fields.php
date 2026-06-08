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
            $table->foreignId('home_church_id')->nullable()->after('phone')->constrained('churches')->nullOnDelete();
            $table->foreignId('current_church_id')->nullable()->after('home_church_id')->constrained('churches')->nullOnDelete();
            $table->foreignId('primary_ministry_church_id')->nullable()->after('current_church_id')->constrained('churches')->nullOnDelete();
            $table->string('assigned_recruiter')->nullable()->after('campus_visit');
            $table->date('follow_up_date')->nullable()->after('assigned_recruiter');
            $table->date('last_activity_date')->nullable()->after('follow_up_date');
            $table->string('major_studied')->nullable()->after('pbc_grad_year');
            $table->string('address_street')->nullable()->after('birthday');
            $table->string('address_city')->nullable()->after('address_street');
            $table->string('address_state', 2)->nullable()->after('address_city');
            $table->string('address_zip', 20)->nullable()->after('address_state');
        });

        DB::table('people')->update([
            'home_church_id' => DB::raw('church_id'),
        ]);

        Schema::table('people', function (Blueprint $table) {
            $table->dropConstrainedForeignId('church_id');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->foreignId('church_id')->nullable()->after('phone')->constrained('churches')->nullOnDelete();
        });

        DB::table('people')->update([
            'church_id' => DB::raw('home_church_id'),
        ]);

        Schema::table('people', function (Blueprint $table) {
            $table->dropConstrainedForeignId('primary_ministry_church_id');
            $table->dropConstrainedForeignId('current_church_id');
            $table->dropConstrainedForeignId('home_church_id');
            $table->dropColumn([
                'assigned_recruiter',
                'follow_up_date',
                'last_activity_date',
                'major_studied',
                'address_street',
                'address_city',
                'address_state',
                'address_zip',
            ]);
        });
    }
};

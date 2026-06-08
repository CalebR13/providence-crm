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
            $table->renameColumn('recruiting_status', 'interest_level');
        });

        DB::table('people')
            ->where('interest_level', 'awareness')
            ->update(['interest_level' => 'Aware']);

        DB::table('people')
            ->where('interest_level', 'engaged')
            ->update(['interest_level' => 'Engaged']);

        DB::table('people')
            ->whereIn('interest_level', ['committed', 'applied', 'accepted', 'enrolled'])
            ->update(['interest_level' => 'Committed']);

        DB::table('people')
            ->where('interest_level', 'not_interested')
            ->update(['interest_level' => 'Not Interested']);

        DB::table('people')
            ->where('interest_level', 'declined')
            ->update(['interest_level' => 'Declined']);
    }

    public function down(): void
    {
        DB::table('people')
            ->where('interest_level', 'Aware')
            ->update(['interest_level' => 'awareness']);

        DB::table('people')
            ->where('interest_level', 'Engaged')
            ->update(['interest_level' => 'engaged']);

        DB::table('people')
            ->where('interest_level', 'Committed')
            ->update(['interest_level' => 'committed']);

        DB::table('people')
            ->where('interest_level', 'Not Interested')
            ->update(['interest_level' => 'not_interested']);

        DB::table('people')
            ->where('interest_level', 'Declined')
            ->update(['interest_level' => 'declined']);

        Schema::table('people', function (Blueprint $table) {
            $table->renameColumn('interest_level', 'recruiting_status');
        });
    }
};

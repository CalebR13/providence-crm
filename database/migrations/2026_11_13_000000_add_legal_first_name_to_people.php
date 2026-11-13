<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * first_name is the name a person goes by. legal_first_name is filled only when the legal
 * first name differs (Raymond for someone who goes by Max); null means first_name is legal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->string('legal_first_name')->nullable()->after('first_name');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn('legal_first_name');
        });
    }
};

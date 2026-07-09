<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('church_affiliations', function (Blueprint $table) {
            $table->string('started_at_precision', 10)->nullable()->after('started_at');
            $table->string('ended_at_precision', 10)->nullable()->after('ended_at');
        });
    }

    public function down(): void
    {
        Schema::table('church_affiliations', function (Blueprint $table) {
            $table->dropColumn(['started_at_precision', 'ended_at_precision']);
        });
    }
};

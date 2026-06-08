<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->renameColumn('spouse_name', 'spouse_name_unlisted');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->renameColumn('spouse_name_unlisted', 'spouse_name');
        });
    }
};

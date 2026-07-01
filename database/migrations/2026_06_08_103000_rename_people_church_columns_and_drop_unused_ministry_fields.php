<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropConstrainedForeignId('primary_ministry_church_id');
            $table->dropColumn('has_ministry_profile');
        });

        Schema::table('people', function (Blueprint $table) {
            $table->dropForeign(['home_church_id']);
            $table->dropForeign(['current_church_id']);
        });

        Schema::table('people', function (Blueprint $table) {
            $table->renameColumn('home_church_id', 'recruited_church_id');
            $table->renameColumn('current_church_id', 'home_church_id');
        });

        Schema::table('people', function (Blueprint $table) {
            $table->foreign('recruited_church_id')->references('id')->on('churches')->nullOnDelete();
            $table->foreign('home_church_id')->references('id')->on('churches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropForeign(['recruited_church_id']);
            $table->dropForeign(['home_church_id']);
        });

        Schema::table('people', function (Blueprint $table) {
            $table->renameColumn('recruited_church_id', 'home_church_id');
            $table->renameColumn('home_church_id', 'current_church_id');
        });

        Schema::table('people', function (Blueprint $table) {
            $table->foreign('home_church_id')->references('id')->on('churches')->nullOnDelete();
            $table->foreign('current_church_id')->references('id')->on('churches')->nullOnDelete();
            $table->foreignId('primary_ministry_church_id')->nullable()->after('current_church_id')->constrained('churches')->nullOnDelete();
            $table->boolean('has_ministry_profile')->default(false)->after('has_providence_profile');
        });
    }
};

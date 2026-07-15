<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('churches', function (Blueprint $table): void {
            $table->unsignedBigInteger('senior_pastor_id')->nullable()->after('pastor');
            $table->unique('senior_pastor_id', 'churches_senior_pastor_unique');
        });

        Schema::table('people', function (Blueprint $table): void {
            $table->unique(['id', 'home_church_id'], 'people_id_home_church_unique');
        });

        Schema::table('churches', function (Blueprint $table): void {
            $table->foreign(['senior_pastor_id', 'id'], 'churches_senior_pastor_home_church_foreign')
                ->references(['id', 'home_church_id'])
                ->on('people')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('churches', function (Blueprint $table): void {
            $table->dropForeign('churches_senior_pastor_home_church_foreign');
            $table->dropUnique('churches_senior_pastor_unique');
            $table->dropColumn('senior_pastor_id');
        });

        Schema::table('people', function (Blueprint $table): void {
            $table->dropUnique('people_id_home_church_unique');
        });
    }
};

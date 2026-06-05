<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('churches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('pastor')->nullable();
            $table->string('denomination')->nullable();
            $table->string('city')->nullable();
            $table->string('state', 2)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('nationality')->nullable();
            $table->string('christian_school')->nullable();
            $table->string('po_box')->nullable();
            $table->unsignedBigInteger('pipedrive_id')->nullable()->unique();
            $table->unsignedTinyInteger('latest_soul_winning_rating')->nullable();
            $table->unsignedTinyInteger('latest_recommend_returning')->nullable();
            $table->unsignedInteger('total_visits')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('churches');
    }
};

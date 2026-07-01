<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('church_visits');
    }

    public function down(): void
    {
        Schema::create('church_visits', function ($table) {
            $table->id();
            $table->foreignId('church_id')->constrained()->cascadeOnDelete();
            $table->date('visit_date');
            $table->string('tour_group');
            $table->string('submitted_by')->nullable();
            $table->string('teenagers_in_attendance')->nullable();
            $table->boolean('pbc_connections')->default(false);
            $table->text('pbc_connection_details')->nullable();
            $table->json('pbc_connected_people')->nullable();
            $table->text('other_bible_college_connections')->nullable();
            $table->json('provided_by_church')->nullable();
            $table->unsignedTinyInteger('soul_winning_rating')->nullable();
            $table->text('differences_from_standards')->nullable();
            $table->text('notes_for_future_visits')->nullable();
            $table->unsignedTinyInteger('recommend_returning')->nullable();
            $table->string('source_timestamp')->nullable();
            $table->timestamps();
            $table->index(['church_id', 'visit_date']);
        });
    }
};

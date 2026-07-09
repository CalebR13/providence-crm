<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_duplicate_decisions', function (Blueprint $table) {
            $table->id();
            $table->string('group_key')->unique();
            $table->json('person_ids');
            $table->string('decision')->index();
            $table->text('notes')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('person_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survivor_person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->unsignedBigInteger('duplicate_person_id');
            $table->foreignId('merged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('merged_at');
            $table->json('field_decisions')->nullable();
            $table->json('survivor_snapshot')->nullable();
            $table->json('duplicate_snapshot')->nullable();
            $table->json('related_summary')->nullable();
            $table->timestamps();

            $table->index('duplicate_person_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_merges');
        Schema::dropIfExists('person_duplicate_decisions');
    }
};

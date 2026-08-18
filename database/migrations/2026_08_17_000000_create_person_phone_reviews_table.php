<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_phone_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->json('person_snapshot');
            $table->foreignId('selected_church_id')->nullable()->constrained('churches')->nullOnDelete();
            $table->string('phone_snapshot', 50);
            $table->json('evidence');
            $table->boolean('has_exact_church_match')->default(false);
            $table->string('evidence_hash', 64);
            $table->string('status')->default('pending');
            $table->string('decision')->nullable();
            $table->string('classified_phone_type')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['person_id', 'evidence_hash']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_phone_reviews');
    }
};

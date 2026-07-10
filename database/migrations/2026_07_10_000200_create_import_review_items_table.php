<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_review_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_run_id')->constrained('import_runs')->cascadeOnDelete();
            $table->string('type')->index();
            $table->string('source_key');
            $table->string('source_id')->nullable();
            $table->string('status')->index();
            $table->string('proposed_action')->index();
            $table->string('selected_action')->nullable()->index();
            $table->foreignId('selected_person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->json('source_payload')->nullable();
            $table->json('proposed_payload')->nullable();
            $table->json('candidate_payload')->nullable();
            $table->json('warnings')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->unique(['import_run_id', 'source_key'], 'import_review_items_run_source_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_review_items');
    }
};

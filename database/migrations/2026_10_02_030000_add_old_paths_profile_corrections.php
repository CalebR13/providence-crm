<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->unsignedInteger('profile_revision')->default(1)->after('public_uuid');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('public_uuid')->nullable()->unique()->after('id');
        });
        DB::table('users')->whereNull('public_uuid')->orderBy('id')->eachById(function (object $user): void {
            DB::table('users')->where('id', $user->id)->update(['public_uuid' => (string) Str::uuid()]);
        });

        Schema::create('old_paths_profile_correction_receipts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_uuid')->unique();
            $table->uuid('message_id')->unique();
            $table->longText('canonical_body');
            $table->char('body_digest', 64);
            $table->uuid('aggregate_id')->index();
            $table->unsignedInteger('aggregate_revision');
            $table->uuid('occurrence_public_uuid')->index('old_paths_corr_receipts_occurrence_uuid_index');
            $table->uuid('person_public_uuid')->index();
            $table->uuid('proposal_public_uuid')->nullable()->index();
            $table->string('processing_result', 40)->index();
            $table->unsignedSmallInteger('response_status');
            $table->unsignedInteger('highest_applied_revision')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->json('failure_evidence')->nullable();
            $table->string('first_request_id', 128);
            $table->foreignId('integration_credential_id')->nullable()->constrained('integration_credentials', indexName: 'old_paths_corr_receipts_credential_foreign')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('old_paths_profile_correction_receipt_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('receipt_id')->constrained('old_paths_profile_correction_receipts')->restrictOnDelete();
            $table->foreignId('integration_credential_id')->nullable()->constrained('integration_credentials', indexName: 'old_paths_corr_attempts_credential_foreign')->nullOnDelete();
            $table->string('request_id', 128);
            $table->string('processing_result', 40)->index('old_paths_corr_attempts_processing_result_index');
            $table->unsignedSmallInteger('response_status');
            $table->unsignedInteger('highest_applied_revision')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->json('failure_evidence')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('old_paths_profile_correction_proposals', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_uuid')->unique();
            $table->foreignId('receipt_id')->unique()->constrained('old_paths_profile_correction_receipts')->restrictOnDelete();
            $table->uuid('aggregate_id');
            $table->unsignedInteger('aggregate_revision');
            $table->char('proposal_digest', 64);
            $table->foreignId('event_year_id')->nullable()->constrained('event_years')->nullOnDelete();
            $table->uuid('occurrence_public_uuid')->index('old_paths_corr_proposals_occurrence_uuid_index');
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->uuid('person_public_uuid')->index();
            $table->unsignedInteger('observed_profile_revision');
            $table->uuid('source_record_id');
            $table->string('actor_type', 32);
            $table->uuid('actor_reference_id');
            $table->string('field', 32);
            $table->text('from_value')->nullable();
            $table->text('to_value')->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['aggregate_id', 'aggregate_revision'], 'old_paths_profile_corrections_aggregate_revision_unique');
        });

        Schema::create('old_paths_profile_correction_review_actions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_uuid')->unique();
            $table->foreignId('proposal_id')->unique()->constrained('old_paths_profile_correction_proposals')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('reviewer_public_uuid');
            $table->string('decision', 20);
            $table->string('field', 32);
            $table->text('reason');
            $table->unsignedInteger('prior_profile_revision')->nullable();
            $table->unsignedInteger('current_profile_revision');
            $table->unsignedInteger('resulting_profile_revision')->nullable();
            $table->timestamp('reviewed_at');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        // Profile identities, revisions, proposals, receipts, attempts, and review evidence are durable records.
    }
};

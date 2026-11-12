<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('old_paths_registration_receipts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_uuid')->unique();
            $table->uuid('message_id')->unique();
            $table->longText('canonical_body');
            $table->char('body_digest', 64);
            $table->uuid('aggregate_id')->index();
            $table->unsignedInteger('aggregate_revision');
            $table->uuid('old_paths_event_id');
            $table->uuid('occurrence_public_uuid')->index();
            $table->string('processing_result', 40)->index();
            $table->unsignedSmallInteger('response_status');
            $table->unsignedInteger('highest_applied_revision')->nullable();
            $table->boolean('retryable')->default(false);
            $table->string('failure_code', 80)->nullable();
            $table->json('failure_evidence')->nullable();
            $table->unsignedInteger('gap_from_revision')->nullable();
            $table->unsignedInteger('gap_to_revision')->nullable();
            $table->string('first_request_id', 128);
            $table->foreignId('integration_credential_id')->nullable()->constrained('integration_credentials', indexName: 'old_paths_reg_receipts_credential_foreign')->nullOnDelete();
            $table->json('affected_stable_ids');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('old_paths_registration_receipt_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('receipt_id')->constrained('old_paths_registration_receipts')->restrictOnDelete();
            $table->foreignId('integration_credential_id')->nullable()->constrained('integration_credentials', indexName: 'old_paths_reg_attempts_credential_foreign')->nullOnDelete();
            $table->string('request_id', 128);
            $table->string('processing_result', 40)->index();
            $table->unsignedSmallInteger('response_status');
            $table->unsignedInteger('highest_applied_revision')->nullable();
            $table->boolean('retryable')->default(false);
            $table->string('failure_code', 80)->nullable();
            $table->json('failure_evidence')->nullable();
            $table->unsignedInteger('gap_from_revision')->nullable();
            $table->unsignedInteger('gap_to_revision')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('old_paths_registration_projection_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('receipt_id')->unique()->constrained('old_paths_registration_receipts')->restrictOnDelete();
            $table->uuid('aggregate_id')->index();
            $table->unsignedInteger('aggregate_revision');
            $table->uuid('old_paths_event_id');
            $table->foreignId('event_year_id')->nullable()->constrained('event_years')->nullOnDelete();
            $table->uuid('occurrence_public_uuid')->index('old_paths_reg_history_occurrence_uuid_index');
            $table->char('projection_digest', 64);
            $table->json('projection');
            $table->timestamp('applied_at');

            $table->unique(['aggregate_id', 'aggregate_revision'], 'old_paths_registration_history_aggregate_revision_unique');
        });

        Schema::create('old_paths_registration_projections', function (Blueprint $table): void {
            $table->id();
            $table->uuid('aggregate_id')->unique();
            $table->uuid('old_paths_event_id');
            $table->foreignId('event_year_id')->nullable()->constrained('event_years')->nullOnDelete();
            $table->uuid('occurrence_public_uuid')->index();
            $table->unsignedInteger('highest_applied_revision');
            $table->foreignId('latest_history_id')->constrained('old_paths_registration_projection_history')->restrictOnDelete();
            $table->string('status', 20);
            $table->json('counts');
            $table->timestamps();
        });

        Schema::create('old_paths_registration_linked_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('projection_id')->constrained('old_paths_registration_projections')->cascadeOnDelete();
            $table->uuid('member_id');
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->uuid('person_public_uuid')->index();
            $table->json('roles');
            $table->timestamps();

            $table->unique(['projection_id', 'member_id'], 'old_paths_registration_member_unique');
            $table->unique(['projection_id', 'person_public_uuid'], 'old_paths_registration_person_unique');
        });

        Schema::table('integration_api_audits', function (Blueprint $table): void {
            $table->uuid('message_id')->nullable()->index()->after('resource_public_uuids');
            $table->uuid('aggregate_id')->nullable()->index()->after('message_id');
        });
    }

    public function down(): void
    {
        // Receipts, applied history, current projections, links, and audit evidence are durable records.
    }
};

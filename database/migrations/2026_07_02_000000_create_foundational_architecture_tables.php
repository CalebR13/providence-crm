<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->string('visibility')->default('normal')->after('last_activity_date');
            $table->boolean('is_minor')->default(false)->after('visibility');
            $table->boolean('searchable')->default(true)->after('is_minor');
            $table->index(['visibility', 'searchable'], 'people_visibility_searchable_index');
        });

        Schema::create('providence_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained('people')->cascadeOnDelete();
            $table->string('status')->default('active')->index();
            $table->timestamps();
        });

        Schema::create('prospect_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained('people')->cascadeOnDelete();
            $table->string('engagement_stage')->nullable()->index();
            $table->unsignedSmallInteger('hs_grad_year')->nullable()->index();
            $table->json('majors_of_interest')->nullable();
            $table->string('origin')->nullable()->index();
            $table->foreignId('recruited_church_id')->nullable()->constrained('churches')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained('people')->cascadeOnDelete();
            $table->string('student_status')->nullable()->index();
            $table->unsignedSmallInteger('pbc_grad_year')->nullable()->index();
            $table->string('major_studied')->nullable();
            $table->string('completion_status')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('ministry_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained('people')->cascadeOnDelete();
            $table->string('primary_role')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('guest_speaker_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained('people')->cascadeOnDelete();
            $table->text('bio')->nullable();
            $table->string('headshot_path')->nullable();
            $table->text('snack_preferences')->nullable();
            $table->string('shirt_size')->nullable();
            $table->timestamps();
        });

        Schema::create('households', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->foreignId('church_id')->nullable()->constrained('churches')->nullOnDelete();
            $table->string('address_street')->nullable();
            $table->string('address_city')->nullable();
            $table->string('address_state', 2)->nullable();
            $table->string('address_zip', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('household_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained('households')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('role')->default('adult')->index();
            $table->boolean('is_primary_contact')->default(false);
            $table->date('joined_at')->nullable();
            $table->date('left_at')->nullable();
            $table->timestamps();
            $table->unique(['household_id', 'person_id'], 'household_members_household_person_unique');
            $table->index(['person_id', 'left_at'], 'household_members_person_active_index');
        });

        Schema::create('person_relationships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('related_person_id')->constrained('people')->cascadeOnDelete();
            $table->string('category')->index();
            $table->string('type')->index();
            $table->string('label')->nullable();
            $table->string('inverse_label')->nullable();
            $table->date('started_at')->nullable();
            $table->date('ended_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['person_id', 'related_person_id', 'type'], 'person_relationships_unique_link');
        });

        Schema::create('church_affiliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete();
            $table->string('role')->index();
            $table->string('title')->nullable();
            $table->date('started_at')->nullable();
            $table->date('ended_at')->nullable();
            $table->boolean('is_current')->default(true)->index();
            $table->boolean('is_primary')->default(false);
            $table->string('source')->nullable()->index();
            $table->timestamps();
            $table->index(['church_id', 'role', 'is_current'], 'church_affiliations_current_role_index');
        });

        Schema::create('external_references', function (Blueprint $table) {
            $table->id();
            $table->morphs('referencable');
            $table->string('source')->index();
            $table->string('external_id');
            $table->string('external_url')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['source', 'external_id', 'referencable_type'], 'external_references_source_external_type_unique');
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('type')->index();
            $table->string('category')->index();
            $table->string('title');
            $table->text('body')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source')->nullable()->index();
            $table->string('source_reference')->nullable();
            $table->integer('score_weight')->nullable();
            $table->string('score_category')->nullable()->index();
            $table->boolean('decays')->default(true);
            $table->integer('decay_floor')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->morphs('target');
            $table->string('role')->nullable()->index();
            $table->timestamps();
            $table->unique(['activity_id', 'target_type', 'target_id', 'role'], 'activity_targets_unique_target_role');
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->morphs('notable');
            $table->text('body');
            $table->string('format')->default('plain');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type')->index();
            $table->string('season')->nullable()->index();
            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('ends_at')->nullable();
            $table->string('location')->nullable();
            $table->string('source')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('event_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('church_id')->nullable()->constrained('churches')->nullOnDelete();
            $table->string('status')->index();
            $table->string('role')->index();
            $table->timestamp('occurred_at')->nullable()->index();
            $table->string('source')->nullable()->index();
            $table->foreignId('external_reference_id')->nullable()->constrained('external_references')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_attendances');
        Schema::dropIfExists('events');
        Schema::dropIfExists('notes');
        Schema::dropIfExists('activity_targets');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('external_references');
        Schema::dropIfExists('church_affiliations');
        Schema::dropIfExists('person_relationships');
        Schema::dropIfExists('household_members');
        Schema::dropIfExists('households');
        Schema::dropIfExists('guest_speaker_profiles');
        Schema::dropIfExists('ministry_profiles');
        Schema::dropIfExists('student_profiles');
        Schema::dropIfExists('prospect_profiles');
        Schema::dropIfExists('providence_profiles');

        Schema::table('people', function (Blueprint $table) {
            $table->dropIndex('people_visibility_searchable_index');
            $table->dropColumn(['visibility', 'is_minor', 'searchable']);
        });
    }
};

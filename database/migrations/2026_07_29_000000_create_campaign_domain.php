<?php

use App\Models\Campaign;
use App\Models\CampaignMember;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->default('outreach')->index();
            $table->text('purpose')->nullable();
            $table->foreignId('event_year_id')->nullable()->constrained('event_years')->nullOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('status')->default('draft')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('campaign_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->string('key');
            $table->string('name');
            $table->unsignedInteger('position')->default(0);
            $table->string('reporting_category')->nullable()->index();
            $table->boolean('is_terminal')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['campaign_id', 'key']);
            $table->index(['campaign_id', 'position']);
        });

        Schema::create('campaign_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('church_id')->nullable()->constrained('churches')->nullOnDelete();
            $table->foreignId('current_stage_id')->nullable()->constrained('campaign_stages')->nullOnDelete();
            $table->string('source')->nullable()->index();
            $table->json('context')->nullable();
            $table->timestamp('last_called_at')->nullable()->index();
            $table->timestamp('next_follow_up_at')->nullable()->index();
            $table->timestamp('suppressed_at')->nullable()->index();
            $table->text('suppression_reason')->nullable();
            $table->foreignId('suppressed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('suppression_source')->nullable();
            $table->timestamp('inactive_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['campaign_id', 'person_id']);
            $table->index(['campaign_id', 'current_stage_id']);
            $table->index(['campaign_id', 'inactive_at', 'next_follow_up_at'], 'campaign_members_campaign_inactive_follow_up_index');
        });

        Schema::create('campaign_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_member_id')->constrained('campaign_members')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role')->default('caller')->index();
            $table->timestamp('started_at')->index();
            $table->timestamp('ended_at')->nullable()->index();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source')->nullable()->index();
            $table->timestamps();

            $table->index(['campaign_member_id', 'ended_at']);
        });

        Schema::create('campaign_stage_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_member_id')->constrained('campaign_members')->cascadeOnDelete();
            $table->foreignId('from_stage_id')->nullable()->constrained('campaign_stages')->nullOnDelete();
            $table->foreignId('to_stage_id')->constrained('campaign_stages')->restrictOnDelete();
            $table->timestamp('occurred_at')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source')->nullable()->index();
            $table->string('source_reference')->nullable();
            $table->foreignId('import_run_id')->nullable()->constrained('import_runs')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['campaign_member_id', 'occurred_at'], 'campaign_stage_events_member_time_index');
            $table->unique(['campaign_member_id', 'source', 'source_reference'], 'campaign_stage_events_source_unique');
        });

        Schema::create('campaign_assignment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_member_id')->constrained('campaign_members')->cascadeOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role')->default('caller');
            $table->timestamp('occurred_at')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source')->nullable()->index();
            $table->string('source_reference')->nullable();
            $table->foreignId('import_run_id')->nullable()->constrained('import_runs')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['campaign_member_id', 'occurred_at'], 'campaign_assignment_events_member_time_index');
            $table->unique(['campaign_member_id', 'source', 'source_reference'], 'campaign_assignment_events_source_unique');
        });

        Schema::create('campaign_suppression_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_member_id')->constrained('campaign_members')->cascadeOnDelete();
            $table->boolean('suppressed');
            $table->text('reason')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source')->nullable()->index();
            $table->string('source_reference')->nullable();
            $table->foreignId('import_run_id')->nullable()->constrained('import_runs')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['campaign_member_id', 'occurred_at'], 'campaign_suppression_events_member_time_index');
            $table->unique(['campaign_member_id', 'source', 'source_reference'], 'campaign_suppression_events_source_unique');
        });

    }

    public function down(): void
    {
        DB::table('activity_targets')->where('target_type', CampaignMember::class)->delete();
        DB::table('notes')->where('notable_type', CampaignMember::class)->delete();
        DB::table('external_references')->whereIn('referencable_type', [Campaign::class, CampaignMember::class])->delete();
        Schema::dropIfExists('campaign_suppression_events');
        Schema::dropIfExists('campaign_assignment_events');
        Schema::dropIfExists('campaign_stage_events');
        Schema::dropIfExists('campaign_assignments');
        Schema::dropIfExists('campaign_members');
        Schema::dropIfExists('campaign_stages');
        Schema::dropIfExists('campaigns');
    }
};

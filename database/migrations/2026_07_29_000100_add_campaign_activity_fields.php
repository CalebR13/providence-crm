<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('activities', 'call_outcome')) {
            Schema::table('activities', fn (Blueprint $table) => $table->string('call_outcome')->nullable()->after('body')->index());
        }
        if (! Schema::hasColumn('activities', 'follow_up_at')) {
            Schema::table('activities', fn (Blueprint $table) => $table->timestamp('follow_up_at')->nullable()->after('occurred_at')->index());
        }
        if (! Schema::hasIndex('activities', 'activities_source_reference_index')) {
            Schema::table('activities', fn (Blueprint $table) => $table->index(['source', 'source_reference'], 'activities_source_reference_index'));
        }
        if (! Schema::hasIndex('campaign_members', 'campaign_members_campaign_inactive_follow_up_index')) {
            Schema::table('campaign_members', fn (Blueprint $table) => $table->index(['campaign_id', 'inactive_at', 'next_follow_up_at'], 'campaign_members_campaign_inactive_follow_up_index'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('campaign_members', 'campaign_members_campaign_inactive_follow_up_index')) {
            Schema::table('campaign_members', fn (Blueprint $table) => $table->dropIndex('campaign_members_campaign_inactive_follow_up_index'));
        }
        if (Schema::hasIndex('activities', 'activities_source_reference_index')) {
            Schema::table('activities', fn (Blueprint $table) => $table->dropIndex('activities_source_reference_index'));
        }
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn(['call_outcome', 'follow_up_at']));
    }
};

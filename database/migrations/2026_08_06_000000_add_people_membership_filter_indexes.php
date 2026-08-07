<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_attendances', function (Blueprint $table) {
            $table->index(['person_id', 'event_year_id', 'status'], 'event_attendances_person_event_year_status_index');
        });

        Schema::table('campaign_members', function (Blueprint $table) {
            $table->index(['person_id', 'campaign_id', 'inactive_at'], 'campaign_members_person_campaign_inactive_index');
        });
    }

    public function down(): void
    {
        Schema::table('event_attendances', function (Blueprint $table) {
            $table->dropIndex('event_attendances_person_event_year_status_index');
        });

        Schema::table('campaign_members', function (Blueprint $table) {
            $table->dropIndex('campaign_members_person_campaign_inactive_index');
        });
    }
};

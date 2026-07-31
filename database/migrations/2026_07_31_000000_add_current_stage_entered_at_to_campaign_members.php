<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_members', function (Blueprint $table) {
            $table->timestamp('current_stage_entered_at')->nullable()->after('current_stage_id')->index();
        });

        DB::table('campaign_members')
            ->whereNotNull('current_stage_id')
            ->orderBy('id')
            ->chunkById(500, function ($members): void {
                foreach ($members as $member) {
                    $event = DB::table('campaign_stage_events')
                        ->where('campaign_member_id', $member->id)
                        ->where('to_stage_id', $member->current_stage_id)
                        ->orderByDesc('occurred_at')
                        ->orderByDesc('id')
                        ->first(['occurred_at']);

                    if ($event) {
                        DB::table('campaign_members')->where('id', $member->id)->update([
                            'current_stage_entered_at' => $event->occurred_at,
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('campaign_members', function (Blueprint $table) {
            $table->dropIndex(['current_stage_entered_at']);
            $table->dropColumn('current_stage_entered_at');
        });
    }
};

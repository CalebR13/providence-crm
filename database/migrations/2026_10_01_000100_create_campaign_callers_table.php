<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_callers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['campaign_id', 'user_id']);
        });

        $now = now();
        DB::table('campaign_assignments')
            ->join('campaign_members', 'campaign_members.id', '=', 'campaign_assignments.campaign_member_id')
            ->where('campaign_assignments.role', 'caller')
            ->whereNull('campaign_assignments.ended_at')
            ->whereNotNull('campaign_assignments.user_id')
            ->select([
                'campaign_members.campaign_id',
                'campaign_assignments.user_id',
                DB::raw('MAX(campaign_assignments.assigned_by) as added_by'),
            ])
            ->groupBy('campaign_members.campaign_id', 'campaign_assignments.user_id')
            ->orderBy('campaign_members.campaign_id')
            ->orderBy('campaign_assignments.user_id')
            ->get()
            ->each(fn ($caller) => DB::table('campaign_callers')->insert([
                'campaign_id' => $caller->campaign_id,
                'user_id' => $caller->user_id,
                'added_by' => $caller->added_by,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_callers');
    }
};

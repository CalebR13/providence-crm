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
            $table->dropConstrainedForeignId('church_id');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_members', function (Blueprint $table) {
            $table->foreignId('church_id')->nullable()->after('person_id')->constrained('churches')->nullOnDelete();
        });

        DB::table('campaign_members')->select(['id', 'person_id'])->orderBy('id')->chunkById(500, function ($members): void {
            $homeChurchIds = DB::table('people')->whereIn('id', $members->pluck('person_id'))->pluck('home_church_id', 'id');

            foreach ($members as $member) {
                if ($churchId = $homeChurchIds[$member->person_id] ?? null) {
                    DB::table('campaign_members')->where('id', $member->id)->update(['church_id' => $churchId]);
                }
            }
        });
    }
};

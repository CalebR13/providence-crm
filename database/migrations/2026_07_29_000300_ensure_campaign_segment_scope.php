<?php

use App\Models\SegmentScope;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $timestamp = now();
        DB::table('segment_scopes')->updateOrInsert(
            ['key' => SegmentScope::CAMPAIGNS],
            ['label' => 'Campaigns', 'created_at' => $timestamp, 'updated_at' => $timestamp],
        );
    }

    public function down(): void
    {
        // This scope may predate the migration, so preserve it and its assignments.
    }
};

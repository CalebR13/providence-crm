<?php

use App\Models\Tag;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tags') || ! Schema::hasColumn('tags', 'type')) {
            return;
        }

        DB::table('tags')
            ->whereNull('type')
            ->orWhere('type', '')
            ->update(['type' => Tag::SCOPE_PERSON]);

        DB::table('tags')
            ->whereNotIn('type', Tag::scopes())
            ->update(['type' => Tag::SCOPE_PERSON]);
    }

    public function down(): void
    {
        // Existing blank scopes intentionally remain person-scoped after rollback.
    }
};

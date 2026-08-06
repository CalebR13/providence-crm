<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('people')->whereNull('public_uuid')->orderBy('id')->eachById(function (object $person): void {
            DB::table('people')->where('id', $person->id)->update([
                'public_uuid' => (string) Str::uuid(),
            ]);
        });

        DB::table('churches')->whereNull('public_uuid')->orderBy('id')->eachById(function (object $church): void {
            DB::table('churches')->where('id', $church->id)->update([
                'public_uuid' => (string) Str::uuid(),
            ]);
        });
    }

    public function down(): void
    {
        // Stable public identities are intentionally retained.
    }
};

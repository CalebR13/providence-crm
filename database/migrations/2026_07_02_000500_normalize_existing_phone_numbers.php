<?php

use App\Support\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->normalizeTable('people');
        $this->normalizeTable('churches');
    }

    public function down(): void
    {
        // No-op: this backfill normalizes durable phone data and is not reversible.
    }

    protected function normalizeTable(string $table): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'phone')) {
            return;
        }

        DB::table($table)
            ->select(['id', 'phone'])
            ->whereNotNull('phone')
            ->orderBy('id')
            ->chunkById(500, function ($records) use ($table) {
                foreach ($records as $record) {
                    $normalized = PhoneNumber::normalizeForStorage($record->phone);

                    if ($normalized === $record->phone) {
                        continue;
                    }

                    DB::table($table)
                        ->where('id', $record->id)
                        ->update(['phone' => $normalized]);
                }
            });
    }
};

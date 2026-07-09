<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('first_name')->nullable()->after('name');
            $table->string('last_name')->nullable()->after('first_name');
            $table->string('mail_from_name')->nullable()->after('disabled_at');
            $table->string('mail_from_address')->nullable()->after('mail_from_name');
        });

        DB::table('users')
            ->orderBy('id')
            ->each(function (object $user): void {
                $parts = preg_split('/\s+/', trim((string) $user->name), 2) ?: [];

                DB::table('users')
                    ->where('id', $user->id)
                    ->update([
                        'first_name' => $parts[0] ?? $user->name,
                        'last_name' => $parts[1] ?? '',
                    ]);
            });

        Schema::table('user_invitations', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_invitations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['first_name', 'last_name', 'mail_from_name', 'mail_from_address']);
        });
    }
};

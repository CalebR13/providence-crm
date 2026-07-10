<?php

use App\Models\SegmentScope;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('segment_scopes', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('segment_scope_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('segment_scope_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['segment_scope_id', 'user_id']);
        });

        $timestamp = now();

        DB::table('segment_scopes')->insert(collect(SegmentScope::options())
            ->map(fn (string $label, string $key) => [
                'key' => $key,
                'label' => $label,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])
            ->values()
            ->all());

        $recruitingRoleId = DB::table('roles')->where('name', 'recruiting')->value('id');
        $recruitingScopeId = DB::table('segment_scopes')->where('key', SegmentScope::RECRUITING)->value('id');

        if ($recruitingRoleId && $recruitingScopeId) {
            $rows = DB::table('model_has_roles')
                ->where('role_id', $recruitingRoleId)
                ->where('model_type', User::class)
                ->pluck('model_id')
                ->map(fn (mixed $userId) => [
                    'segment_scope_id' => $recruitingScopeId,
                    'user_id' => (int) $userId,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ])
                ->all();

            if ($rows !== []) {
                DB::table('segment_scope_user')->insertOrIgnore($rows);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('segment_scope_user');
        Schema::dropIfExists('segment_scopes');
    }
};

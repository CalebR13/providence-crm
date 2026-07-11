<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('roles')->insertOrIgnore([
            'name' => 'recruiter',
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $recruitingRoleId = DB::table('roles')
            ->where('name', 'recruiting')
            ->where('guard_name', 'web')
            ->value('id');

        $recruiterRoleId = DB::table('roles')
            ->where('name', 'recruiter')
            ->where('guard_name', 'web')
            ->value('id');

        if ($recruitingRoleId && $recruiterRoleId) {
            DB::table('model_has_roles')
                ->where('role_id', $recruitingRoleId)
                ->orderBy('model_type')
                ->orderBy('model_id')
                ->get(['model_type', 'model_id'])
                ->each(function (object $assignment) use ($recruiterRoleId): void {
                    DB::table('model_has_roles')->insertOrIgnore([
                        'role_id' => $recruiterRoleId,
                        'model_type' => $assignment->model_type,
                        'model_id' => $assignment->model_id,
                    ]);
                });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

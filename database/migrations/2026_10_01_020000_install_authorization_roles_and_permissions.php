<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_invitations', function (Blueprint $table) {
            $table->json('permissions')->nullable()->after('roles');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = collect(PermissionCatalog::all())->mapWithKeys(fn (string $name) => [
            $name => Permission::findOrCreate($name, 'web'),
        ]);

        foreach (PermissionCatalog::roles() as $name => $definition) {
            Role::findOrCreate($name, 'web')->syncPermissions(
                $permissions->only($definition['permissions'])->values(),
            );
        }

        $legacyMappings = [
            'manage users' => PermissionCatalog::USERS_MANAGE,
            'import data' => PermissionCatalog::IMPORTS_MANAGE,
            'view data quality' => PermissionCatalog::DATA_QUALITY_VIEW,
        ];

        foreach ($legacyMappings as $legacy => $replacement) {
            $legacyId = DB::table('permissions')->where('name', $legacy)->where('guard_name', 'web')->value('id');
            $replacementId = $permissions[$replacement]->id;

            if (! $legacyId) {
                continue;
            }

            DB::table('model_has_permissions')->where('permission_id', $legacyId)->get()->each(
                fn ($assignment) => DB::table('model_has_permissions')->updateOrInsert([
                    'permission_id' => $replacementId,
                    'model_type' => $assignment->model_type,
                    'model_id' => $assignment->model_id,
                ]),
            );
        }

        Permission::query()->whereIn('name', ['access admin', ...array_keys($legacyMappings)])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('user_invitations', function (Blueprint $table) {
            $table->dropColumn('permissions');
        });

        Role::query()->whereIn('name', array_diff(array_keys(PermissionCatalog::roles()), ['user', 'recruiter', 'system_admin']))->delete();
        Permission::query()->whereIn('name', PermissionCatalog::all())->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

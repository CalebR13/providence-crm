<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        PermissionCatalog::BROADCASTS_SEND,
        PermissionCatalog::BROADCASTS_VIEW_ALL,
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (['broadcaster', 'system_admin'] as $roleName) {
            $definition = PermissionCatalog::role($roleName);

            Role::findOrCreate($roleName, 'web')->syncPermissions(
                Permission::query()->where('guard_name', 'web')->whereIn('name', $definition['permissions'])->get(),
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::query()->where('name', 'broadcaster')->where('guard_name', 'web')->delete();
        Permission::query()->whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

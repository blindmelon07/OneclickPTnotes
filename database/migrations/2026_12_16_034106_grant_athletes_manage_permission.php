<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Add the permission to the roles that already exist, so a live site gets
     * it without re-running the seeder, which would reset every role.
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::firstOrCreate(['name' => 'athletes.manage', 'guard_name' => 'web']);

        Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', ['admin', 'Biller', 'Office Manager', 'PT Assistant'])
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Permission::query()->where('name', 'athletes.manage')->get()->each->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

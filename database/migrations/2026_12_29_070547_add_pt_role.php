<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Add the PT role on a live site without re-running the seeder, which
     * would reset every role. A PT role the admin already made is left alone.
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::firstOrCreate(['name' => 'PT', 'guard_name' => 'web']);

        if ($role->wasRecentlyCreated) {
            $role->syncPermissions(array_map(
                fn (string $name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']),
                ['patients.manage', 'notes.manage', 'invoices.manage', 'athletes.manage'],
            ));
        }
    }

    /**
     * The role is kept: staff may hold it by now, and it may predate this.
     */
    public function down(): void {}
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class () extends Migration {
    public function up(): void
    {
        DB::table('permissions')->updateOrInsert(
            ['name' => 'compartivo-costos', 'guard_name' => 'web'],
            [
                'modulo' => 'Reporteria',
                'description' => 'Acceso al Reporte Comparativo (Precio de Venta vs Precio de Costo)',
                'sistema' => 'SGT',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perm = Permission::where('name', 'compartivo-costos')
            ->where('guard_name', 'web')
            ->first();

        if ($perm) {
            $roles = Role::whereIn('name', ['Super Admin', 'Administrador', 'Admin'])->get();
            foreach ($roles as $role) {
                if (!$role->hasPermissionTo($perm)) {
                    $role->givePermissionTo($perm);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')
            ->where('name', 'compartivo-costos')
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

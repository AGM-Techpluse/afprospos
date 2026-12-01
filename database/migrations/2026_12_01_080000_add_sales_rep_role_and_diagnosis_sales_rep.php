<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diagnosis_cases', function (Blueprint $table): void {
            $table->foreignId('sales_rep_staff_id')
                ->nullable()
                ->after('diagnosis_technician_staff_id')
                ->constrained('staff')
                ->nullOnDelete()
                ->restrictOnUpdate();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = 'staff';
        $roleName = (string) config('afprospos.sales_rep_role_name', 'Sales Rep');
        $role = Role::query()->firstOrCreate([
            'name' => $roleName,
            'guard_name' => $guard,
        ]);

        if ($role->wasRecentlyCreated) {
            $grants = (array) config("afprospos.role_starting_permissions.{$roleName}", []);
            $permissionNames = [];

            foreach ($grants as $module => $actions) {
                foreach ((array) $actions as $action) {
                    $name = "{$module}.{$action}";
                    Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => $guard]);
                    $permissionNames[] = $name;
                }
            }

            $role->syncPermissions($permissionNames);
        }
    }

    public function down(): void
    {
        Schema::table('diagnosis_cases', function (Blueprint $table): void {
            $table->dropForeign(['sales_rep_staff_id']);
            $table->dropColumn('sales_rep_staff_id');
        });
    }
};

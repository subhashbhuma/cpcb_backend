<?php

use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $group = 'Additional Logo';
        $permissions = [
            'view additional logo',
            'add additional logo',
            'edit additional logo',
            'delete additional logo',
            'publish additional logo',
            'approve additional logo',
        ];

        $permissionIds = [];
        foreach ($permissions as $permissionName) {
            $permission = Permission::updateOrCreate(
                ['name' => $permissionName, 'guard_name' => 'web'],
                ['group' => $group]
            );
            $permissionIds[] = $permission->id;
        }

        // Attach missing permissions to ADMIN and SUPERADMIN roles without altering existing assignments
        $adminRoles = Role::whereIn('name', ['ADMIN', 'SUPERADMIN'])->get();
        foreach ($adminRoles as $role) {
            $existingIds = $role->permissions()->pluck('id')->toArray();
            $missingIds = array_diff($permissionIds, $existingIds);
            if (!empty($missingIds)) {
                $role->permissions()->attach($missingIds);
            }
        }

        // Add the sidebar menu item idempotently without modifying existing sidebar menus
        $existingMenu = Menu::where('location', 'sidebar')
            ->where('url', 'secure/additional-logos')
            ->whereNull('deleted_at')
            ->first();

        if (!$existingMenu) {
            Menu::create([
                'location' => 'sidebar',
                'title' => 'Additional Logo Setup',
                'title_hi' => 'Additional Logo Setup',
                'type' => 'URL',
                'url' => 'secure/additional-logos',
                'icon_type' => 'ICON',
                'icon_png' => 'ti ti-live-photo',
                'parent_id' => null,
                'order' => 45,
                'permission_group' => $group,
                'created_by' => 1,
            ]);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Cache::flush();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Menu::where('location', 'sidebar')
            ->where('url', 'secure/additional-logos')
            ->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Cache::flush();
    }
};

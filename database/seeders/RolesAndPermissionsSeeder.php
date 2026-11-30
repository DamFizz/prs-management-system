<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Support\Access;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public const VERSION_KEY = 'access.defaults_version';

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $existing = Permission::query()->pluck('name')->all();
        $newPermissions = array_values(array_diff(Access::allPermissions(), $existing));

        foreach ($newPermissions as $name) {
            Permission::create(['name' => $name, 'guard_name' => 'web']);
        }

        // One-time upgrade when the defaults were widened: hand every built-in role its full
        // default set once. After that, only brand-new permissions are added (see below).
        $upgrade = (int) Setting::get(self::VERSION_KEY, 1) < Access::DEFAULTS_VERSION;

        foreach (Access::roleDefaults() as $roleName => $defaults) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();

            if (! $role) {
                // Brand-new role: start from the defaults.
                $created = Role::create(['name' => $roleName, 'guard_name' => 'web']);
                $created->forceFill(['label' => Access::ROLES[$roleName]['label'], 'level' => Access::ROLES[$roleName]['level']])->save();
                $created->syncPermissions($defaults);

                continue;
            }

            if (! $role->label) {
                $role->forceFill(['label' => Access::ROLES[$roleName]['label'], 'level' => Access::ROLES[$roleName]['level']])->save();
            }

            // Existing role: only hand out permissions introduced since the last deploy,
            // so permission changes made by an admin are never undone.
            $toAdd = $upgrade ? $defaults : array_values(array_intersect($defaults, $newPermissions));

            if ($toAdd !== []) {
                $role->givePermissionTo($toAdd);
            }
        }

        if ($upgrade) {
            Setting::put(self::VERSION_KEY, Access::DEFAULTS_VERSION);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Access::flush();
    }
}

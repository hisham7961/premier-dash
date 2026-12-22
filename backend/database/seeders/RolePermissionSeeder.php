<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Access\Permissions;
use App\Domain\Access\Roles;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Mirrors the permission and role catalogues into the database.
 *
 * Safe to re-run: it updates the descriptions of system roles and re-syncs their permission
 * sets, but never touches roles an administrator created and never revokes a per-user
 * override.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [];

        foreach (Permissions::catalogue() as $key => [$group, $name, $nameAr, $sensitive, $description]) {
            $permissions[] = [
                'key' => $key,
                'group' => $group,
                'name' => $name,
                'name_ar' => $nameAr,
                'description' => $description,
                'is_sensitive' => $sensitive,
                'sort_order' => (count($permissions) + 1) * 10,
            ];
        }

        $roles = [];

        foreach (Roles::catalogue() as $key => $spec) {
            $roles[] = [
                'key' => $key,
                'name' => $spec['name'],
                'name_ar' => $spec['name_ar'],
                'description' => $spec['description'],
                'is_system' => true,
                'sort_order' => $spec['sort'],
            ];
        }

        // Together, so that no role stands without its permissions for as long as this takes.
        DB::transaction(function () use ($permissions, $roles): void {
            Permission::query()->upsert($permissions, ['key'], ['group', 'name', 'name_ar', 'description', 'is_sensitive', 'sort_order']);
            Role::query()->upsert($roles, ['key'], ['name', 'name_ar', 'description', 'is_system', 'sort_order']);

            $permissionIds = Permission::query()->pluck('id', 'key');
            $roleIds = Role::query()->whereIn('key', array_column($roles, 'key'))->pluck('id', 'key');
            $granted = [];

            foreach (Roles::catalogue() as $key => $spec) {
                // The owner role carries no rows: User::permissionKeys() grants an owner
                // everything, so a newly added permission can never lock the owner out.
                foreach ($spec['permissions'] === '*' ? [] : $spec['permissions'] as $permission) {
                    $granted[] = ['role_id' => $roleIds[$key], 'permission_id' => $permissionIds[$permission]];
                }
            }

            DB::table('permission_role')->whereIn('role_id', $roleIds->values())->delete();
            DB::table('permission_role')->insert($granted);
        });

        $this->command?->info(Permission::count().' permissions and '.Role::count().' roles synced.');
    }
}

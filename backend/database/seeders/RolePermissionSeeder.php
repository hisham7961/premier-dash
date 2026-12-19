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
        $sort = 0;

        foreach (Permissions::catalogue() as $key => [$group, $name, $nameAr, $sensitive, $description]) {
            Permission::updateOrCreate(
                ['key' => $key],
                [
                    'group' => $group,
                    'name' => $name,
                    'name_ar' => $nameAr,
                    'description' => $description,
                    'is_sensitive' => $sensitive,
                    'sort_order' => $sort += 10,
                ],
            );
        }

        $permissionIds = Permission::query()->pluck('id', 'key');

        foreach (Roles::catalogue() as $key => $spec) {
            $role = Role::updateOrCreate(
                ['key' => $key],
                [
                    'name' => $spec['name'],
                    'name_ar' => $spec['name_ar'],
                    'description' => $spec['description'],
                    'is_system' => true,
                    'sort_order' => $spec['sort'],
                ],
            );

            // The owner role carries no rows: User::permissionKeys() grants an owner
            // everything, so a newly added permission can never lock the owner out.
            $keys = $spec['permissions'] === '*' ? [] : $spec['permissions'];

            DB::table('permission_role')->where('role_id', $role->id)->delete();

            if ($keys !== []) {
                DB::table('permission_role')->insert(array_map(
                    fn (string $pk) => ['role_id' => $role->id, 'permission_id' => $permissionIds[$pk]],
                    $keys,
                ));
            }
        }

        $this->command?->info(Permission::count().' permissions and '.Role::count().' roles synced.');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * What this release can ask permission for, brought into the database of an installation in use.
 *
 * It adds and never takes away. A role that is already here keeps what the owner left it with, so a
 * permission that is new is given to nobody: it is named, for the owner to give. Only a role that was
 * never here arrives with the permissions it ships with.
 */
final class CatalogueOnRecord
{
    /** @return list<string> */
    public function missingPermissions(): array
    {
        return array_values(array_diff(array_keys(Permissions::catalogue()), Permission::query()->pluck('key')->all()));
    }

    /** @return list<string> */
    public function missingRoles(): array
    {
        return array_values(array_diff(array_keys(Roles::catalogue()), Role::query()->pluck('key')->all()));
    }

    /**
     * The roles already here that ship with one of these permissions and do not get it by themselves.
     *
     * @param  list<string>  $permissions
     * @return array<string, list<string>>
     */
    public function shippedWith(array $permissions): array
    {
        $here = Role::query()->pluck('key')->all();
        $found = [];

        foreach (Roles::catalogue() as $role => $shipped) {
            $given = $shipped['permissions'] === '*' ? [] : array_values(array_intersect($shipped['permissions'], $permissions));

            if ($given !== [] && in_array($role, $here, true)) {
                $found[$role] = $given;
            }
        }

        return $found;
    }

    /**
     * Those of them a migration gives by itself, to the role whose work it is and to whoever could do the same
     * with what they held. It has nobody to look at where the permission they came out of was never here.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public function carriedOver(array $permissions): array
    {
        return Permission::query()->where('key', Permissions::LEGAL_MANAGE_ENTITIES)->exists()
            ? array_values(array_intersect($permissions, Permissions::givenByEntity()))
            : [];
    }

    /** @return array{permissions: list<string>, roles: list<string>} what was added */
    public function bring(): array
    {
        return DB::transaction(function (): array {
            $permissions = $this->missingPermissions();
            $roles = $this->missingRoles();
            $now = now();

            // At the end of the list people already know, so that nothing on their screen moves.
            $order = (int) Permission::query()->max('sort_order');

            foreach (array_intersect_key(Permissions::catalogue(), array_flip($permissions)) as $key => [$group, $name, $nameAr, $sensitive, $description]) {
                Permission::query()->insertOrIgnore([
                    'key' => $key, 'group' => $group, 'name' => $name, 'name_ar' => $nameAr, 'description' => $description,
                    'is_sensitive' => $sensitive, 'sort_order' => $order += 10, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            foreach (array_intersect_key(Roles::catalogue(), array_flip($roles)) as $key => $shipped) {
                $role = Role::query()->create([
                    'key' => $key, 'name' => $shipped['name'], 'name_ar' => $shipped['name_ar'],
                    'description' => $shipped['description'], 'is_system' => true, 'sort_order' => $shipped['sort'],
                ]);

                // The owner's role holds no rows: an owner may do everything, whatever is written.
                $role->permissions()->sync($shipped['permissions'] === '*' ? [] : Permission::query()->whereIn('key', $shipped['permissions'])->pluck('id')->all());
            }

            return ['permissions' => $permissions, 'roles' => $roles];
        });
    }
}

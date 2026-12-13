<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Seeds only structural data: roles, permissions, currencies and the Odoo connection row.
 *
 * No users are seeded. The owner account is created explicitly by `premier:create-owner`
 * so that no default password ever exists in this repository.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            OdooConnectionSeeder::class,
        ]);
    }
}

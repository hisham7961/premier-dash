<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\Currency;
use App\Models\OdooConnection;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Hash;

abstract class TestCase extends BaseTestCase
{
    /**
     * Build a user with exactly the permissions named and nothing else.
     *
     * Tests state the permissions they need rather than picking a role, because the question
     * being asked is almost always "what happens with and without this one permission", and a
     * role answers a different question.
     *
     * @param  list<string>  $permissions
     * @param  list<int>  $companyIds
     */
    protected function userWith(array $permissions, array $companyIds = [], bool $isOwner = false): User
    {
        static $counter = 0;
        $counter++;

        $role = Role::query()->firstOrCreate(
            ['key' => 'test_role'],
            ['name' => 'Test role', 'name_ar' => 'دور اختباري', 'is_system' => false, 'sort_order' => 900],
        );

        $user = User::query()->create([
            'name' => 'Test User '.$counter,
            'email' => "test{$counter}@premier-dash.test",
            'password' => Hash::make('password-not-used-'.$counter),
            'role_id' => $role->id,
            'locale' => 'en',
            'timezone' => 'Asia/Kuwait',
            'is_owner' => $isOwner,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        if ($companyIds !== []) {
            $user->companies()->sync($companyIds);
        }

        if ($permissions !== []) {
            $ids = Permission::query()->whereIn('key', $permissions)->pluck('id')->all();

            self::assertCount(
                count($permissions),
                $ids,
                'A test asked for a permission that is not in the catalogue: '.implode(', ', $permissions),
            );

            $user->permissionOverrides()->sync($ids);
        }

        return $user->fresh(['companies', 'permissionOverrides']);
    }

    /** Every permission there is, for tests about something other than permissions. */
    protected function userWithEverything(array $companyIds = []): User
    {
        return $this->userWith(array_keys(Permissions::catalogue()), $companyIds);
    }

    /**
     * Seed the permission catalogue. Required by anything that touches authorisation.
     */
    protected function seedPermissions(): void
    {
        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * A connection and companies to hang records off. Always the mock provider: no test may
     * open a socket to Odoo.
     *
     * @return array{0: OdooConnection, 1: Company, 2: Company}
     */
    protected function seedCompanies(): array
    {
        foreach ([['KWD', 3], ['AED', 2], ['SAR', 2], ['USD', 2], ['EUR', 2]] as [$code, $decimals]) {
            Currency::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'symbol' => $code, 'decimal_places' => $decimals, 'is_active' => true],
            );
        }

        $connection = OdooConnection::query()->create([
            'name' => 'Test',
            'base_url' => 'https://premier-care.odoo.com',
            'provider' => 'mock',
            'is_active' => true,
            'timeout_seconds' => 30,
            'max_concurrency' => 2,
            'max_retries' => 1,
            'page_size' => 100,
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        $first = Company::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 1,
            'name' => 'First Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 1,
        ]);

        $second = Company::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 2,
            'name' => 'Second Company',
            'currency_code' => 'AED',
            'country_code' => 'AE',
            'is_active' => true,
            'sequence' => 2,
        ]);

        return [$connection, $first, $second];
    }

    /**
     * Resolve the company context for a user, the way the middleware does.
     *
     * @param  list<int>|null  $requested
     */
    protected function contextFor(User $user, ?array $requested = null): CompanyContext
    {
        $this->actingAs($user);

        return app(CompanyContext::class)->resolve($user, $requested);
    }
}

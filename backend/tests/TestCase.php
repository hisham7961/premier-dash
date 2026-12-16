<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\HostApprovals;
use App\Domain\Odoo\ProviderFactory;
use App\Models\Company;
use App\Models\Currency;
use App\Models\OdooConnection;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\FixedProviderFactory;
use Tests\Support\PerConnectionProviderFactory;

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
     * Ask a URL about every company the caller may see.
     *
     * Since V3 §7 a request that names no company is answered for ONE company — the one the
     * user last chose, or the first they may see. A test whose fixtures deliberately span
     * companies has to say so, and saying so is what this does. The caller also needs
     * `reports.view_combined`; `userWith` does not add it, because which permissions a user
     * holds is the subject of too many tests here to quietly widen.
     */
    protected function acrossCompanies(string $url): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').'companies='.ScopeSelection::ALL;
    }

    /**
     * Seed the permission catalogue. Required by anything that touches authorisation.
     */
    protected function seedPermissions(): void
    {
        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * Make every account answer with this reader.
     *
     * Both bindings are set: the ambient `OdooProvider`, for callers that genuinely mean
     * "the installed account", and the factory, for the jobs and endpoints that name the
     * account they mean. A test that installs two accounts should bind
     * {@see PerConnectionProviderFactory} itself instead.
     */
    protected function useOdooProvider(OdooProvider $provider): void
    {
        $this->app->instance(OdooProvider::class, $provider);
        $this->app->instance(ProviderFactory::class, new FixedProviderFactory($provider));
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
     * Two independent Odoo accounts whose records collide on every id that matters.
     *
     * Both connections hold a company with odoo_id 1 and 2, and the callers here go on to
     * create partners, products, orders and invoices with the same odoo_ids in both. That
     * collision is the whole point: it is the state V3 §4 says must never let one account's
     * records overwrite or expose the other's, and nothing proves isolation unless the ids
     * actually clash.
     *
     * @return array{0: OdooConnection, 1: Company, 2: Company, 3: OdooConnection, 4: Company, 5: Company}
     */
    protected function seedTwoConnections(): array
    {
        [$alpha, $alphaFirst, $alphaSecond] = $this->seedCompanies();

        $beta = OdooConnection::query()->create([
            'name' => 'Second account',
            'base_url' => 'https://second-account.odoo.com',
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

        // The same two Odoo company ids, in a different database.
        $betaFirst = Company::query()->create([
            'odoo_connection_id' => $beta->id,
            'odoo_id' => 1,
            'name' => 'Beta First Company',
            'currency_code' => 'SAR',
            'country_code' => 'SA',
            'is_active' => true,
            'sequence' => 1,
        ]);

        $betaSecond = Company::query()->create([
            'odoo_connection_id' => $beta->id,
            'odoo_id' => 2,
            'name' => 'Beta Second Company',
            'currency_code' => 'USD',
            'country_code' => 'US',
            'is_active' => true,
            'sequence' => 2,
        ]);

        return [$alpha, $alphaFirst, $alphaSecond, $beta, $betaFirst, $betaSecond];
    }

    /**
     * Put this connection's host on its approval record — V3 §12.
     *
     * `OdooClient` refuses a request to a host this account has not been approved for, so a
     * test that means to exercise a real request has to say that the destination was approved,
     * the same as the owner does in the Integration Center. Tests that mean the opposite leave
     * it off and assert the refusal; `HostApprovalTest` does both.
     */
    protected function approveHost(OdooConnection $connection, ?string $host = null): void
    {
        HostApprovals::approve(
            $connection,
            $host ?? HostApprovals::hostOf((string) $connection->base_url),
            null,
            'Approved by a test.',
        );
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

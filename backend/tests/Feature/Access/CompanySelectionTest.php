<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Odoo\ProviderFactory;
use App\Jobs\SyncOdooStep;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PerConnectionProviderFactory;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * Which companies the owner wants in Premier, and the sync's inability to overrule them.
 *
 * V3 §9 lists "selected companies" among the things each connection must carry, and §11's
 * step 8 is "select the companies to import". Neither existed: every company the sync found
 * was mirrored, scoped and offered in every picker, and an owner with twelve Odoo companies
 * and three that matter had no way to say so.
 *
 * `companies.is_active` could not be that way of saying so, and the first test here is about
 * exactly why: it is Odoo's answer, mirrored by `CompanyMapper` from `res.company.active`, so
 * anything the owner set there would be overwritten by the next sync — silently, at whatever
 * hour the scheduler next ran. `is_selected` is a column of its own that nothing in the sync
 * path writes.
 */
final class CompanySelectionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_sync_does_not_undo_the_owners_choice(): void
    {
        [$connection, $first, $second] = $this->seedCompanies();

        $second->forceFill(['is_selected' => false, 'deselected_at' => now()])->save();

        // Odoo reports both companies as perfectly active, which is true of Odoo and says
        // nothing about what the owner wants to look at.
        $this->app->instance(ProviderFactory::class, new PerConnectionProviderFactory([
            $connection->id => new TableOdooProvider(['res.company' => [
                $this->company(1, 'First Company', 'KWD'),
                $this->company(2, 'Second Company', 'AED'),
            ]]),
        ]));

        (new SyncOdooStep(connectionId: $connection->id, stepKey: 'companies', mode: 'initial'))->handle();

        self::assertTrue($first->fresh()->is_selected);
        self::assertFalse(
            $second->fresh()->is_selected,
            'the sync mirrors Odoo\'s active flag; it must not touch the owner\'s own choice',
        );
        self::assertNotNull($second->fresh()->deselected_at);
        self::assertTrue($second->fresh()->is_active, 'Odoo still says the company is active, and that is recorded');
    }

    #[Test]
    public function a_deselected_company_is_not_in_the_owners_scope(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $this->seedPermissions();

        $owner = $this->userWith([Permissions::SALES_VIEW], [], isOwner: true);

        self::assertSame(
            [$first->id, $second->id],
            $this->contextFor($owner, null)->grantedIds(),
        );

        $second->forceFill(['is_selected' => false])->save();

        self::assertSame(
            [$first->id],
            $this->contextFor($owner, null)->grantedIds(),
            'the owner sees every company Odoo has, except the ones they removed',
        );
    }

    #[Test]
    public function a_deselected_company_is_not_in_a_staff_members_scope_either(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $this->seedPermissions();

        // Granted both, so the grant is not what changes.
        $staff = $this->userWith([Permissions::SALES_VIEW], [$first->id, $second->id]);

        self::assertSame([$first->id, $second->id], $this->contextFor($staff, null)->grantedIds());

        $second->forceFill(['is_selected' => false])->save();

        self::assertSame(
            [$first->id],
            $this->contextFor($staff, null)->grantedIds(),
            'a grant to a company the owner removed from Premier does not bring it back',
        );
    }

    #[Test]
    public function a_deselected_company_cannot_be_asked_for_by_name(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $this->seedPermissions();

        $second->forceFill(['is_selected' => false])->save();

        $staff = $this->userWith([Permissions::SALES_VIEW], [$first->id, $second->id]);

        // Naming it explicitly must not be a way around the owner's choice: a frontend filter
        // is not a boundary (V3 §58), so the boundary is the resolved scope itself. The
        // request intersects with nothing, and an empty scope fails closed — it does not
        // quietly fall back to whatever the user may see.
        $context = $this->contextFor($staff, [$second->id]);

        self::assertSame([], $context->ids());
        self::assertTrue($context->isEmpty());
        self::assertFalse($context->allows($second->id));
        self::assertFalse($context->isGranted($second->id));

        // And the company they may still see is reached by asking for it, not by accident.
        self::assertSame([$first->id], $this->contextFor($staff, [$first->id])->ids());
    }

    #[Test]
    public function reselecting_puts_it_back(): void
    {
        [, , $second] = $this->seedCompanies();
        $this->seedPermissions();

        $second->forceFill(['is_selected' => false, 'deselected_at' => now()])->save();

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/companies/{$second->id}", ['is_selected' => true])
            ->assertOk()
            ->assertJsonPath('data.is_selected', true)
            ->assertJsonPath('data.deselected_at', null);

        self::assertTrue($second->fresh()->is_selected);
    }

    #[Test]
    public function removing_a_company_is_recorded_and_the_cached_totals_are_dropped(): void
    {
        [, , $second] = $this->seedCompanies();
        $this->seedPermissions();

        $before = KpiCacheVersion::current();

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/companies/{$second->id}", ['is_selected' => false])
            ->assertOk()
            ->assertJsonPath('data.is_selected', false);

        self::assertNotNull($second->fresh()->deselected_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.company_deselected']);

        self::assertGreaterThan(
            $before,
            KpiCacheVersion::current(),
            'a combined total computed over the old set of companies must not keep being served',
        );
    }

    #[Test]
    public function the_last_company_cannot_be_removed(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $this->seedPermissions();

        $second->forceFill(['is_selected' => false])->save();

        // An empty scope fails closed, so the dashboard would be blank with nothing to say
        // why. Refused rather than allowed and then explained.
        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/companies/{$first->id}", ['is_selected' => false])
            ->assertStatus(422)
            ->assertJsonPath('error', 'last_selected_company');

        self::assertTrue($first->fresh()->is_selected);
    }

    #[Test]
    public function the_admin_list_says_which_companies_are_in(): void
    {
        [, , $second] = $this->seedCompanies();
        $this->seedPermissions();
        $second->forceFill(['is_selected' => false, 'deselected_at' => now()])->save();

        $response = $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/companies')
            ->assertOk();

        self::assertSame([true, false], $response->json('data.*.is_selected'));
        self::assertNotNull($response->json('data.1.deselected_at'));
        self::assertSame(1, $response->json('meta.selected'));
        self::assertContains('is_selected', $response->json('meta.editable_fields'));
        self::assertNotEmpty($response->json('meta.note_ar'));
    }

    #[Test]
    public function removing_a_company_deletes_none_of_its_data(): void
    {
        [, , $second] = $this->seedCompanies();
        $this->seedPermissions();

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/companies/{$second->id}", ['is_selected' => false])
            ->assertOk();

        self::assertDatabaseHas('companies', ['id' => $second->id, 'is_selected' => false]);
        self::assertSame(
            2,
            Company::withoutGlobalScopes()->count(),
            'selection hides a company; the Integration Center\'s purge is the only thing that deletes',
        );
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function admin(): User
    {
        $admin = $this->userWith([Permissions::ADMIN_MANAGE_COMPANIES], [], isOwner: true);
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }

    /** @return array<string, mixed> */
    private function company(int $id, string $name, string $currency): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'currency_id' => [$id, $currency],
            'country_id' => false,
            'parent_id' => false,
            'active' => true,
            'sequence' => $id,
            'write_date' => '2026-06-01 08:00:00',
        ];
    }
}

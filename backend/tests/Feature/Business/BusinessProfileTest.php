<?php

declare(strict_types=1);

namespace Tests\Feature\Business;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Business\Profiles\ActivityDetector;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessProfile;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Odoo\ProviderFactory;
use App\Jobs\SyncOdooStep;
use App\Models\Company;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PerConnectionProviderFactory;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * What kind of business a company is, and what that is allowed to change — V3 §15.
 *
 * §15 asks for configurable profiles per company, several activities within one company, no
 * permanent binding to a preset, confirmation of a detected type, and — the sentence these tests
 * are built around — "The profile changes presentation and feature availability. It must not
 * change accounting facts."
 *
 * So the properties under test are: a profile narrows and never widens; it survives a sync; an
 * unclassified company sees everything, exactly as every install did before this existed; and a
 * figure asked for by id is still answered whatever the profile says, because a saved report must
 * not stop working when the owner reclassifies the business.
 */
final class BusinessProfileTest extends TestCase
{
    use RefreshDatabase;

    // ── The failure mode this had to avoid ────────────────────────────────────────────

    #[Test]
    public function a_sync_does_not_overwrite_what_the_owner_said_the_business_is(): void
    {
        [$connection, $first] = $this->seedCompanies();

        BusinessProfile::set($first, [ActivityRegistry::SERVICES], null);

        $this->app->instance(ProviderFactory::class, new PerConnectionProviderFactory([
            $connection->id => new TableOdooProvider(['res.company' => [
                $this->odooCompany(1, 'First Company', 'KWD'),
                $this->odooCompany(2, 'Second Company', 'AED'),
            ]]),
        ]));

        (new SyncOdooStep(connectionId: $connection->id, stepKey: 'companies', mode: 'initial'))->handle();

        // The same trap `companies.is_active` falls into: a column the sync writes cannot hold an
        // answer the owner gave. Nothing in the sync path touches either of the profile tables.
        self::assertSame([ActivityRegistry::SERVICES], BusinessProfile::for($first->fresh())->activities);
        self::assertTrue(BusinessProfile::for($first->fresh())->isConfirmed());
    }

    // ── Narrowing, and only narrowing ─────────────────────────────────────────────────

    #[Test]
    public function an_unclassified_company_narrows_nothing(): void
    {
        [, $first] = $this->seedCompanies();

        $profile = BusinessProfile::for($first);
        $ids = array_keys(MetricRegistry::all());

        self::assertFalse($profile->isConfigured());
        self::assertSame($ids, $profile->metricIds($ids), 'nobody has said what this business is, so nothing is irrelevant to it');
        self::assertFalse($profile->filtersAnything($ids));
        self::assertSame('unclassified', $profile->describe()['kind']);
    }

    #[Test]
    public function a_services_company_is_not_offered_stock_figures(): void
    {
        [, $first] = $this->seedCompanies();
        BusinessProfile::set($first, [ActivityRegistry::SERVICES], null);

        $ids = array_keys(MetricRegistry::all());
        $relevant = BusinessProfile::for($first->fresh())->metricIds($ids);

        self::assertNotContains('inventory_value', $relevant);
        self::assertNotContains('stock_quantity', $relevant);
        self::assertContains('revenue', $relevant);
        self::assertContains('collections', $relevant);
    }

    #[Test]
    public function narrowing_can_only_ever_return_a_subset(): void
    {
        [, $first] = $this->seedCompanies();
        $ids = array_keys(MetricRegistry::all());

        // The property that makes a profile safe: whatever is enabled, the answer is contained in
        // what the caller already held. There is no path through this class that adds an id.
        foreach (ActivityRegistry::keys() as $activity) {
            BusinessProfile::set($first, [$activity], null);
            $relevant = BusinessProfile::for($first->fresh())->metricIds($ids);

            self::assertSame([], array_diff($relevant, $ids), "[{$activity}] produced an id its caller did not have");
            self::assertLessThanOrEqual(count($ids), count($relevant));
        }
    }

    #[Test]
    public function a_profile_cannot_offer_a_figure_the_reader_may_not_see(): void
    {
        [, $first] = $this->seedCompanies();
        $this->seedPermissions();
        BusinessProfile::set($first, [ActivityRegistry::TRADING], null);

        // Trading is the activity that filters nothing, so if a profile could widen, this is
        // where it would show: a reader with only sales permissions, under the broadest profile
        // there is, must still not be offered a profit figure.
        $user = $this->userWith([Permissions::SALES_VIEW], [$first->id]);
        $permitted = array_keys(MetricRegistry::permitted($user));
        $relevant = BusinessProfile::for($first->fresh())->metricIds($permitted);

        self::assertNotContains('gross_profit', $relevant);
        self::assertSame([], array_diff($relevant, $permitted));
    }

    #[Test]
    public function the_catalogue_endpoint_narrows_and_says_what_it_set_aside(): void
    {
        [, $first] = $this->seedCompanies();
        $this->seedPermissions();
        BusinessProfile::set($first, [ActivityRegistry::SERVICES], null);

        $user = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW_VALUATION, Permissions::SALES_VIEW],
            [$first->id],
        );

        $response = $this->actingAs($user)
            ->getJson('/api/v1/analytics/metrics?companies[]='.$first->id)
            ->assertOk();

        $shown = collect($response->json('data'))->pluck('id')->all();

        self::assertNotContains('inventory_value', $shown);
        self::assertContains('inventory_value', $response->json('meta.off_profile'));
        self::assertSame(['services'], $response->json('meta.profile.activities'));
        self::assertGreaterThan($response->json('meta.total'), $response->json('meta.permitted'));
    }

    #[Test]
    public function a_figure_outside_the_profile_is_still_answered_when_it_is_asked_for(): void
    {
        [, $first] = $this->seedCompanies();
        $this->seedPermissions();
        BusinessProfile::set($first, [ActivityRegistry::SERVICES], null);

        // A saved report built in March must not stop working in April because the owner
        // reclassified the business. Relevance is the shape of the product; the boundary is
        // permission and scope, and those are untouched.
        $this->actingAs($this->userWithEverything([$first->id]))
            ->postJson('/api/v1/analytics/query', [
                'metrics' => ['inventory_value'],
                'companies' => [$first->id],
                'range' => 'last_30_days',
            ])
            ->assertOk();
    }

    // ── Several activities, and no binding to a preset ────────────────────────────────

    #[Test]
    public function a_company_can_be_more_than_one_kind_of_business(): void
    {
        [, $first] = $this->seedCompanies();
        BusinessProfile::set($first, [ActivityRegistry::TRADING, ActivityRegistry::SERVICES], null);

        $profile = BusinessProfile::for($first->fresh());

        self::assertSame([ActivityRegistry::TRADING, ActivityRegistry::SERVICES], $profile->activities);
        self::assertTrue($profile->isMixed());
        self::assertSame(ActivityRegistry::MIXED_PRESET, $profile->describe()['kind']);

        // The union: a company that distributes products and bills for installation sees both.
        $ids = array_keys(MetricRegistry::all());
        self::assertContains('inventory_value', $profile->metricIds($ids));
        self::assertContains('collections', $profile->metricIds($ids));
    }

    #[Test]
    public function a_preset_is_a_starting_point_and_not_a_binding(): void
    {
        [, $first] = $this->seedCompanies();
        $this->seedPermissions();

        $this->actingAs($this->admin())
            ->putJson("/api/v1/admin/companies/{$first->id}/profile", ['preset' => ActivityRegistry::MIXED_PRESET])
            ->assertOk()
            ->assertJsonPath('data.profile.activities', ActivityRegistry::MIXED_ENABLES);

        // Turned off again afterwards: §15 says a company is not permanently bound to one preset,
        // so what is stored is the expanded set and the preset itself is not kept.
        $this->actingAs($this->admin())
            ->putJson("/api/v1/admin/companies/{$first->id}/profile", ['activities' => [ActivityRegistry::TRADING]])
            ->assertOk()
            ->assertJsonPath('data.profile.activities', [ActivityRegistry::TRADING]);
    }

    #[Test]
    public function activities_are_reported_in_registry_order_however_they_were_set(): void
    {
        [, $first] = $this->seedCompanies();

        BusinessProfile::set($first, [ActivityRegistry::SERVICES, ActivityRegistry::TRADING], null);

        // The list is shown to people, and "services, trading" reads as though one came first for
        // a reason.
        self::assertSame(
            [ActivityRegistry::TRADING, ActivityRegistry::SERVICES],
            BusinessProfile::for($first->fresh())->activities,
        );
    }

    #[Test]
    public function one_companys_profile_is_not_anothers(): void
    {
        [, $first, $second] = $this->seedCompanies();

        BusinessProfile::set($first, [ActivityRegistry::TRADING], null);
        BusinessProfile::set($second, [ActivityRegistry::SERVICES], null);

        self::assertSame([ActivityRegistry::TRADING], BusinessProfile::for($first->fresh())->activities);
        self::assertSame([ActivityRegistry::SERVICES], BusinessProfile::for($second->fresh())->activities);

        // A scope over both is relevant to the union, which is the only answer that does not hide
        // one of them from its own owner.
        $both = BusinessProfile::forCompanies([$first->id, $second->id]);
        self::assertSame([ActivityRegistry::TRADING, ActivityRegistry::SERVICES], $both->activities);
        self::assertTrue($both->isMixed());
    }

    // ── Confirmation ──────────────────────────────────────────────────────────────────

    #[Test]
    public function saying_what_the_business_is_counts_as_confirming_it(): void
    {
        [, $first] = $this->seedCompanies();

        self::assertFalse(BusinessProfile::for($first)->isConfirmed());
        self::assertSame([$first->id], BusinessProfile::for($first)->unconfirmedCompanyIds);

        BusinessProfile::set($first, [ActivityRegistry::RETAIL], null);

        self::assertTrue(BusinessProfile::for($first->fresh())->isConfirmed());
        self::assertNotNull($first->fresh()->profile_confirmed_at);
    }

    #[Test]
    public function clearing_the_profile_clears_the_confirmation_with_it(): void
    {
        [, $first] = $this->seedCompanies();
        BusinessProfile::set($first, [ActivityRegistry::RETAIL], null);

        BusinessProfile::set($first->fresh(), [], null);

        // A company with nothing enabled has not been classified, and recording that as confirmed
        // would stop the wizard ever asking again.
        self::assertSame([], BusinessProfile::for($first->fresh())->activities);
        self::assertFalse(BusinessProfile::for($first->fresh())->isConfirmed());
        self::assertNull($first->fresh()->profile_confirmed_at);
    }

    #[Test]
    public function setting_a_profile_is_audited_and_drops_the_cached_catalogue(): void
    {
        [, $first] = $this->seedCompanies();
        $this->seedPermissions();

        $before = KpiCacheVersion::current();

        $this->actingAs($this->admin())
            ->putJson("/api/v1/admin/companies/{$first->id}/profile", ['activities' => [ActivityRegistry::WHOLESALE]])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.company_profile_set']);
        self::assertGreaterThan($before, KpiCacheVersion::current());
    }

    #[Test]
    public function an_unknown_activity_is_refused(): void
    {
        [, $first] = $this->seedCompanies();
        $this->seedPermissions();

        $this->actingAs($this->admin())
            ->putJson("/api/v1/admin/companies/{$first->id}/profile", ['activities' => ['pharmacy-chain']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('activities.0');
    }

    #[Test]
    public function a_request_that_says_nothing_is_refused_rather_than_read_as_clear_everything(): void
    {
        [, $first] = $this->seedCompanies();
        $this->seedPermissions();
        BusinessProfile::set($first, [ActivityRegistry::TRADING], null);

        $this->actingAs($this->admin())
            ->putJson("/api/v1/admin/companies/{$first->id}/profile", [])
            ->assertStatus(422)
            ->assertJsonPath('error', 'nothing_to_set');

        self::assertSame([ActivityRegistry::TRADING], BusinessProfile::for($first->fresh())->activities);
    }

    // ── Detection ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_company_with_nothing_mirrored_gets_no_guess(): void
    {
        [, $first] = $this->seedCompanies();

        $suggestion = ActivityDetector::suggest($first);

        // A company whose first sync has not finished would otherwise be classified as a services
        // business for having no stock.
        self::assertSame([], $suggestion['suggested']);
        self::assertFalse($suggestion['confident']);
        self::assertStringContainsString('nothing to go on', $suggestion['reason']);
        self::assertNotEmpty($suggestion['reason_ar']);
    }

    #[Test]
    public function a_company_holding_stock_is_suggested_as_trading_and_asked_which_kind(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->seedStock($connection, $first, 6);

        $suggestion = ActivityDetector::suggest($first);

        self::assertSame([ActivityRegistry::TRADING], $suggestion['suggested']);
        self::assertTrue($suggestion['confident']);

        // Retail, wholesale and e-commerce all raise orders and ship from warehouses: the mirror
        // cannot tell them apart, so the detector asks instead of guessing.
        self::assertSame(
            [ActivityRegistry::RETAIL, ActivityRegistry::WHOLESALE, ActivityRegistry::ECOMMERCE],
            $suggestion['ask'],
        );
        self::assertSame(5, $suggestion['evidence']['stock_on_hand'], 'counted up to five, which answers the question asked');
    }

    #[Test]
    public function a_company_that_invoices_but_holds_nothing_is_suggested_as_services(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->seedInvoices($connection, $first, 6);

        $suggestion = ActivityDetector::suggest($first);

        self::assertSame([ActivityRegistry::SERVICES], $suggestion['suggested']);
        self::assertTrue($suggestion['confident']);
        self::assertSame(0, $suggestion['evidence']['stock_on_hand']);
    }

    #[Test]
    public function stock_that_odoo_has_since_removed_does_not_make_a_trading_company(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->seedStock($connection, $first, 6, removed: true);
        $this->seedInvoices($connection, $first, 6);

        // Counted over present records only, so a company whose stock was all archived in Odoo
        // last year does not still read as a warehouse operation.
        self::assertSame([ActivityRegistry::SERVICES], ActivityDetector::suggest($first)['suggested']);
    }

    #[Test]
    public function one_companys_evidence_is_not_anothers(): void
    {
        [$connection, $first, $second] = $this->seedCompanies();
        $this->seedStock($connection, $first, 6);

        self::assertSame(5, ActivityDetector::evidence($first)['stock_on_hand']);
        self::assertSame(0, ActivityDetector::evidence($second)['stock_on_hand']);
    }

    #[Test]
    public function the_suggestion_endpoint_reads_and_decides_nothing(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->seedPermissions();
        $this->seedStock($connection, $first, 6);

        $this->actingAs($this->admin())
            ->getJson("/api/v1/admin/companies/{$first->id}/profile/suggestion")
            ->assertOk()
            ->assertJsonPath('data.suggested', [ActivityRegistry::TRADING])
            ->assertJsonPath('data.current.configured', false)
            ->assertJsonPath('data.evidence.stock_on_hand', 5);

        // §15 asks for the owner to confirm a detected type. Reading the suggestion is not
        // confirming it, and must change nothing.
        self::assertSame([], BusinessProfile::for($first->fresh())->activities);
        self::assertNull($first->fresh()->profile_confirmed_at);
        $this->assertDatabaseCount('company_business_activities', 0);
    }

    // ── Presentation ──────────────────────────────────────────────────────────────────

    #[Test]
    public function a_business_is_told_what_it_calls_things(): void
    {
        [, $first] = $this->seedCompanies();
        BusinessProfile::set($first, [ActivityRegistry::SAAS], null);

        $profile = BusinessProfile::for($first->fresh());

        self::assertSame('Subscription', $profile->terminology()['order']);
        self::assertSame('اشتراك', $profile->terminology('ar')['order']);
    }

    #[Test]
    public function two_activities_that_disagree_about_a_word_are_reported_rather_than_resolved_by_order(): void
    {
        [, $first] = $this->seedCompanies();
        BusinessProfile::set($first, [ActivityRegistry::RETAIL, ActivityRegistry::SERVICES], null);

        $profile = BusinessProfile::for($first->fresh());

        // Retail calls an order a Sale and services calls it an Engagement. Registry order gives
        // one of them the word, and `disputedTerms()` names it so an interface can simply not
        // rename that one rather than pick a side the owner did not.
        self::assertSame('Sale', $profile->terminology()['order']);
        self::assertContains('order', $profile->disputedTerms());
    }

    #[Test]
    public function the_specialists_two_activities_agree_on_come_first(): void
    {
        [, $first] = $this->seedCompanies();
        BusinessProfile::set($first, [ActivityRegistry::WHOLESALE, ActivityRegistry::SERVICES], null);

        $priority = BusinessProfile::for($first->fresh())->agentPriority();

        self::assertSame('executive', $priority[0]);
        self::assertContains('cfo', array_slice($priority, 0, 3));
    }

    #[Test]
    public function the_admin_list_carries_each_companys_profile_and_the_activities_on_offer(): void
    {
        [, $first] = $this->seedCompanies();
        $this->seedPermissions();
        BusinessProfile::set($first, [ActivityRegistry::ECOMMERCE], null);

        $response = $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/companies')
            ->assertOk();

        self::assertSame(['ecommerce'], $response->json('data.0.profile.activities'));
        self::assertSame('unclassified', $response->json('data.1.profile.kind'));

        /*
         * R15.1's acceptance: all thirteen activities V4 §15 names reach the screen the owner
         * chooses on, not only the registry. `projects` is V3's own fourteenth; `mixed` is the
         * preset for a company that has several and is deliberately not an activity.
         */
        $offered = array_column($response->json('meta.activities'), 'key');

        foreach ([
            'trading', 'retail', 'wholesale', 'ecommerce', 'services', 'saas', 'software',
            'cosmetics', 'food_supplements', 'import_export', 'hosting', 'mobile_apps',
            'logistics', 'digital_services',
        ] as $key) {
            self::assertContains($key, $offered, "§15 names [{$key}] and the owner is not offered it");
        }

        self::assertCount(15, $response->json('meta.activities'));
        self::assertCount(16, $response->json('meta.presets'));
        self::assertContains('mixed', $response->json('meta.presets'));
        self::assertNotContains('mixed', $offered);

        // §15's legal dimension travels with the activity it belongs to, so the screen that asks
        // the owner what the business does can say what each answer brings into play.
        $cosmetics = collect($response->json('meta.activities'))->firstWhere('key', 'cosmetics');

        self::assertContains('sector_specific', $cosmetics['obligation_families']);
        self::assertContains('overview', $cosmetics['legal_sections']);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function admin(): User
    {
        $admin = $this->userWith([Permissions::ADMIN_MANAGE_COMPANIES], [], isOwner: true);
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }

    /** @return array<string, mixed> */
    private function odooCompany(int $id, string $name, string $currency): array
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

    /** Stock on hand, as the mirror holds it: the detector only asks whether any exists. */
    private function seedStock(OdooConnection $connection, Company $company, int $rows, bool $removed = false): void
    {
        for ($i = 1; $i <= $rows; $i++) {
            InventoryBalance::query()->create([
                'odoo_connection_id' => $connection->id,
                'odoo_id' => $i,
                'company_id' => $company->id,
                'product_odoo_id' => $i,
                'location_odoo_id' => 8,
                'location_usage' => 'internal',
                'quantity' => '10.000000',
                'reserved_quantity' => '0.000000',
                'available_quantity' => '10.000000',
                'removed_at' => $removed ? now() : null,
            ]);
        }
    }

    private function seedInvoices(OdooConnection $connection, Company $company, int $rows): void
    {
        for ($i = 1; $i <= $rows; $i++) {
            Invoice::query()->create([
                'odoo_connection_id' => $connection->id,
                'odoo_id' => $i,
                'company_id' => $company->id,
                'name' => "INV/{$i}",
                'partner_odoo_id' => 1,
                'commercial_partner_odoo_id' => 1,
                'move_type' => 'out_invoice',
                'state' => 'posted',
                'payment_state' => 'paid',
                'invoice_date' => now()->toDateString(),
                'date' => now()->toDateString(),
                'amount_untaxed' => '100.000',
                'amount_tax' => '0.000',
                'amount_total' => '100.000',
                'amount_untaxed_signed' => '100.000',
                'amount_total_signed' => '100.000',
                'amount_residual' => '0.000',
                'amount_residual_signed' => '0.000',
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
            ]);
        }
    }
}

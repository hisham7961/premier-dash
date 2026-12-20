<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Business\Profiles\BusinessProfile;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Odoo\Contracts\SubscriptionBillingProvider;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\SubscriptionConnectors;
use App\Domain\Odoo\SubscriptionSource;
use App\Domain\Sync\MapperRegistry;
use App\Jobs\RefreshOdooCapabilities;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §17: whether this Odoo has subscriptions in it, asked rather than assumed.
 *
 * The requirement is one sentence and it rules out the obvious implementation: "Discover whether
 * the connected Odoo deployment exposes subscription, recurring revenue, sales plan, contract, or
 * equivalent models. Model names and fields differ by version and installed modules. Discover the
 * actual source rather than hardcoding assumptions."
 *
 * There are four answers worth telling apart, and the tests below are organised around them. A
 * database that has subscriptions. One that has none — which is most of them, and is not a
 * failure. One that has them behind an access right the integration user does not hold, which the
 * owner can fix. And one that has not been asked, which is the answer that must never be dressed
 * up as any of the other three: "we found no subscriptions" and "we never looked" are different
 * sentences, and only one of them is evidence.
 *
 * What is deliberately not here is a subscription figure derived from anything but a subscription.
 * The mirror reads the 17-and-newer shape (`SubscriptionMirrorTest`) and `MetricRegistry` now
 * produces recurring revenue from it (`RecurringRevenueQueryTest`), so `reports_figures` is true
 * for that one shape and false for every other state, each of which carries
 * `no_subscription_source`. §17 is explicit that active subscriptions must not be inferred from
 * repeated invoices, and this platform is full of invoices — so the one thing this module must not
 * do is produce a number from them.
 */
final class SubscriptionSourceTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection] = $this->seedCompanies();
    }

    private function source(): SubscriptionSource
    {
        return app(SubscriptionSource::class);
    }

    /**
     * A capability row, the way `CapabilityDiscovery` would have stored it.
     *
     * @param  list<string>  $fields
     */
    private function probed(
        OdooConnection $connection,
        string $model,
        array $fields = ['id', 'name'],
        bool $available = true,
        bool $readable = true,
    ): OdooCapability {
        return OdooCapability::query()->create([
            'odoo_connection_id' => $connection->id,
            'model' => $model,
            'available' => $available,
            'readable' => $readable,
            'fields' => array_fill_keys($fields, ['type' => 'char', 'store' => true]),
            'missing_fields' => [],
            'notes' => null,
            'probed_at' => CarbonImmutable::now(),
        ]);
    }

    /** Every candidate asked, every one a 404: the ordinary trading company. */
    private function probedWithNothing(OdooConnection $connection): void
    {
        foreach (SubscriptionSource::probeModels() as $model) {
            $this->probed(
                $connection,
                $model,
                $model === 'sale.order' ? ['id', 'name', 'partner_id', 'amount_total'] : [],
                available: $model === 'sale.order' || $model === 'sale.order.line',
            );
        }
    }

    // ── The candidates can be asked about at all ───────────────────────────────────────

    /**
     * The transport refuses any model the registry does not name, so an unregistered candidate
     * is a probe that throws instead of a probe that answers.
     */
    #[Test]
    public function every_candidate_model_is_registered_so_the_probe_can_be_issued(): void
    {
        self::assertNotSame([], SubscriptionSource::probeModels());

        foreach (SubscriptionSource::probeModels() as $model) {
            self::assertTrue(
                ModelRegistry::isKnown($model),
                "{$model} would be refused by the transport before Odoo was asked",
            );
        }
    }

    /**
     * Registered to be asked about, and deliberately not mirrored.
     *
     * Registering a model is what makes it reachable; it must not also make it synced. Four of the
     * candidates are here for the question alone — the two `sale.subscription*` models of the
     * Odoo 16 shape and the two `contract.*` models of the community module. Their field names
     * cannot be checked against anything public, and §58 forbids inventing an Odoo capability, so
     * a database on one of those shapes is told which shape it has and that this platform does not
     * read it, rather than being read from guesswork.
     *
     * This is the half of the boundary that has to hold after the mirror arrived: a model moving
     * from "asked about" to "mirrored" is a reviewable change — a table, a mapper and a migration
     * — and not something a field list quietly acquires.
     */
    #[Test]
    public function the_discovery_models_are_not_mirrored_by_any_sync_step(): void
    {
        $synced = array_map(fn (array $step): string => $step['model'], MapperRegistry::steps());

        self::assertSame(
            ['sale.subscription', 'sale.subscription.template', 'contract.contract', 'contract.line'],
            ModelRegistry::modelsForTier('discovery'),
            'a candidate that stopped being discovery-only needs a mapper, a table and a line in this test',
        );

        foreach (ModelRegistry::modelsForTier('discovery') as $model) {
            self::assertNotContains($model, $synced, "{$model} is registered for discovery and must not be mirrored");
            self::assertNotContains($model, ModelRegistry::syncOrder(), "{$model} must not be in the sync order");
        }

        // And the models the mirrored shape leans on are mirrored, plans included.
        foreach (['sale.order', 'sale.order.line', 'sale.subscription.plan'] as $model) {
            self::assertContains($model, $synced);
            self::assertContains($model, ModelRegistry::syncOrder());
        }
    }

    /**
     * Found and read are two claims, and the report makes both.
     *
     * A shape this platform recognises but does not read must not be reported as though its
     * records were in the mirror. `mirrored` is how the difference is said, per candidate and for
     * the account as a whole, and it is what a screen has to read before it offers a subscription
     * figure at all.
     */
    #[Test]
    public function the_report_says_which_shapes_the_mirror_actually_reads(): void
    {
        self::assertTrue(SubscriptionSource::mirrors(SubscriptionSource::ORDER_FLAG));
        self::assertFalse(SubscriptionSource::mirrors(SubscriptionSource::SUBSCRIPTION_MODEL));
        self::assertFalse(SubscriptionSource::mirrors(SubscriptionSource::CONTRACT_MODEL));
        self::assertFalse(SubscriptionSource::mirrors(SubscriptionSource::EXTERNAL));
        self::assertFalse(SubscriptionSource::mirrors(null));

        $report = $this->source()->report($this->connection);

        self::assertTrue($report['candidates'][SubscriptionSource::ORDER_FLAG]['mirrored']);
        self::assertFalse($report['candidates'][SubscriptionSource::SUBSCRIPTION_MODEL]['mirrored']);
        self::assertFalse($report['candidates'][SubscriptionSource::CONTRACT_MODEL]['mirrored']);

        // Nothing has been probed, so no shape was found, so nothing is being read.
        self::assertFalse($report['mirrored']);

        // Nothing read, so no figures are claimed either.
        self::assertFalse($report['reports_figures']);
    }

    /**
     * The figures landed, so the claim flipped — for the one shape, and only that one.
     *
     * `reports_figures` was false through the whole of the mirror commit even though the records
     * were being read, because reading records and producing figures from them are different
     * claims and a screen reading the first as the second would offer an MRR tile nothing
     * computed. §17's figures now exist, so it is true here. It is still a separate key, because
     * mirroring a second shape would make `mirrored` true before any figure read it.
     */
    #[Test]
    public function an_account_on_the_shape_the_mirror_reads_now_reports_figures_too(): void
    {
        $this->probedWithNothing($this->connection);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'sale.order')
            ->update(['fields' => json_encode(['id' => [], 'is_subscription' => ['type' => 'boolean']])]);

        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::ORDER_FLAG, $report['shape']);
        self::assertTrue($report['mirrored']);
        self::assertTrue($report['reports_figures']);

        // And the figures it is claiming are registered, under the one group that names them.
        $subscriptionFigures = array_keys(array_filter(
            MetricRegistry::all(),
            static fn ($metric): bool => $metric->group === 'subscriptions',
        ));

        self::assertSame([
            'recurring_revenue',
            'annual_recurring_revenue',
            'active_subscriptions',
            'subscribed_customers',
            // `billing_customers` joined the group on 2026-12-19, by the owner's decision on the
            // board's recommendation for `arpa-numerator-and-denominator-span-different-populations`:
            // the customers a subscription is actually billing, published beside the wider live
            // count that `revenue_per_subscribed_customer` divides by, so the paused-only share is
            // a visible difference between two figures rather than a sentence in a description.
            // This list asserted five before it and asserts six now.
            'billing_customers',
            'revenue_per_subscribed_customer',
        ], $subscriptionFigures);
    }

    // ── Nobody has asked ───────────────────────────────────────────────────────────────

    #[Test]
    public function a_connection_that_has_never_been_probed_says_so_rather_than_saying_no(): void
    {
        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::NOT_PROBED, $report['state']);
        self::assertNull($report['shape']);
        self::assertSame(Unavailable::NO_SUBSCRIPTION_SOURCE, $report['reason']);
        self::assertStringContainsString('has not been asked yet', $report['message']['en']);
        self::assertStringNotContainsString('records no subscriptions', $report['message']['en']);

        foreach ($report['candidates'] as $candidate) {
            self::assertSame(SubscriptionSource::NOT_PROBED, $candidate['state']);
        }
    }

    /** The two answers are not the same answer, and do not read as the same answer. */
    #[Test]
    public function never_asked_and_asked_and_absent_are_different_reports(): void
    {
        $never = $this->source()->report($this->connection);

        $this->probedWithNothing($this->connection);

        $asked = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::NOT_PROBED, $never['state']);
        self::assertSame(SubscriptionSource::ABSENT, $asked['state']);
        self::assertNotSame($never['message']['en'], $asked['message']['en']);
        self::assertNotSame($never['message']['ar'], $asked['message']['ar']);
    }

    // ── This database has none ─────────────────────────────────────────────────────────

    #[Test]
    public function a_database_with_no_subscription_model_reports_absent_and_no_figures(): void
    {
        $this->probedWithNothing($this->connection);

        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::ABSENT, $report['state']);
        self::assertNull($report['shape']);
        self::assertFalse($report['reports_figures']);
        self::assertSame(Unavailable::NO_SUBSCRIPTION_SOURCE, $report['reason']);
        self::assertStringContainsString('no subscriptions', $report['message']['en']);
        self::assertNotSame('', trim($report['message']['ar']));
    }

    /**
     * An Odoo 19 database has `sale.order`, and `sale.order` has no `is_subscription` on it.
     *
     * That is the single most likely shape of this answer in the field, and the candidate says
     * which field it looked for rather than only that it failed.
     */
    #[Test]
    public function a_sale_order_without_the_subscription_flag_names_the_field_it_looked_for(): void
    {
        $this->probedWithNothing($this->connection);

        $candidate = $this->source()->report($this->connection)['candidates'][SubscriptionSource::ORDER_FLAG];

        self::assertSame(SubscriptionSource::ABSENT, $candidate['state']);
        self::assertSame(['is_subscription'], $candidate['fields_missing']);
        self::assertStringContainsString('is_subscription', (string) $candidate['note']);
    }

    // ── This database has them ─────────────────────────────────────────────────────────

    #[Test]
    public function an_odoo_17_database_is_discovered_through_the_order_flag(): void
    {
        $this->probedWithNothing($this->connection);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'sale.order')
            ->update(['fields' => json_encode([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'char'],
                'is_subscription' => ['type' => 'boolean'],
                'subscription_state' => ['type' => 'selection'],
                'plan_id' => ['type' => 'many2one'],
                'recurring_monthly' => ['type' => 'monetary'],
            ])]);

        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::DISCOVERED, $report['state']);
        self::assertSame(SubscriptionSource::ORDER_FLAG, $report['shape']);
        self::assertNotNull($report['probed_at']);
        self::assertStringContainsString('Odoo 17', (string) $report['label']);
        self::assertNull($report['reason']);

        $candidate = $report['candidates'][SubscriptionSource::ORDER_FLAG];
        self::assertSame(['is_subscription'], $candidate['fields_present']);
        self::assertContains('recurring_monthly', $candidate['supports_present']);
        self::assertContains('next_invoice_date', $candidate['supports_missing']);
    }

    #[Test]
    public function an_odoo_16_database_is_discovered_through_its_own_model(): void
    {
        $this->probedWithNothing($this->connection);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->whereIn('model', ['sale.subscription', 'sale.subscription.template'])
            ->update(['available' => true, 'fields' => json_encode([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'char'],
                'recurring_total' => ['type' => 'monetary'],
                'recurring_rule_type' => ['type' => 'selection'],
                'recurring_interval' => ['type' => 'integer'],
            ])]);

        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::DISCOVERED, $report['state']);
        self::assertSame(SubscriptionSource::SUBSCRIPTION_MODEL, $report['shape']);
        self::assertSame(
            SubscriptionSource::DISCOVERED,
            $report['candidates'][SubscriptionSource::SUBSCRIPTION_MODEL]['plan_state'],
        );
    }

    #[Test]
    public function a_community_database_is_discovered_through_the_contract_module(): void
    {
        $this->probedWithNothing($this->connection);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->whereIn('model', ['contract.contract', 'contract.line'])
            ->update(['available' => true, 'fields' => json_encode([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'char'],
                'recurring_next_date' => ['type' => 'date'],
            ])]);

        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::DISCOVERED, $report['state']);
        self::assertSame(SubscriptionSource::CONTRACT_MODEL, $report['shape']);
        self::assertSame('contract.line', $report['candidates'][SubscriptionSource::CONTRACT_MODEL]['line_model']);
    }

    /**
     * A database migrated from 16 to 17 can have both. It is one subscription business.
     */
    #[Test]
    public function the_newest_shape_wins_when_a_migrated_database_carries_two(): void
    {
        $this->probedWithNothing($this->connection);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'sale.order')
            ->update(['fields' => json_encode(['id' => [], 'is_subscription' => ['type' => 'boolean']])]);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->whereIn('model', ['sale.subscription', 'contract.contract'])
            ->update(['available' => true, 'fields' => json_encode(['id' => [], 'name' => []])]);

        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::ORDER_FLAG, $report['shape']);

        // The leftovers are still reported as found, so nobody has to guess why they were passed
        // over — they are simply not the shape this database is read through.
        self::assertSame(SubscriptionSource::DISCOVERED, $report['candidates'][SubscriptionSource::SUBSCRIPTION_MODEL]['state']);
        self::assertSame(SubscriptionSource::DISCOVERED, $report['candidates'][SubscriptionSource::CONTRACT_MODEL]['state']);
    }

    // ── Installed, and not readable ────────────────────────────────────────────────────

    /**
     * The one answer the owner can act on, and so the one that must not be reported as absence.
     */
    #[Test]
    public function a_model_the_integration_user_cannot_read_is_not_reported_as_having_none(): void
    {
        $this->probedWithNothing($this->connection);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'sale.subscription')
            ->update(['available' => true, 'readable' => false, 'fields' => json_encode(['id' => [], 'name' => []])]);

        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::NOT_READABLE, $report['state']);
        self::assertNull($report['shape']);
        self::assertStringContainsString('not allowed to read', $report['message']['en']);
        self::assertStringContainsString(
            'may not read sale.subscription',
            (string) $report['candidates'][SubscriptionSource::SUBSCRIPTION_MODEL]['note'],
        );
    }

    /** And a readable shape outranks an unreadable one: there is a source, so it is used. */
    #[Test]
    public function a_readable_shape_is_preferred_over_one_that_cannot_be_read(): void
    {
        $this->probedWithNothing($this->connection);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'sale.subscription')
            ->update(['available' => true, 'readable' => false]);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'contract.contract')
            ->update(['available' => true, 'readable' => true, 'fields' => json_encode(['id' => [], 'name' => []])]);

        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::DISCOVERED, $report['state']);
        self::assertSame(SubscriptionSource::CONTRACT_MODEL, $report['shape']);
    }

    // ── One account's answer is not another's ──────────────────────────────────────────

    #[Test]
    public function what_one_account_exposes_says_nothing_about_another(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $this->probedWithNothing($alpha);
        $this->probedWithNothing($beta);

        OdooCapability::query()
            ->where('odoo_connection_id', $beta->id)
            ->where('model', 'sale.order')
            ->update(['fields' => json_encode(['id' => [], 'is_subscription' => ['type' => 'boolean']])]);

        self::assertSame(SubscriptionSource::ABSENT, $this->source()->report($alpha)['state']);
        self::assertSame(SubscriptionSource::DISCOVERED, $this->source()->report($beta)['state']);
        self::assertSame(SubscriptionSource::ORDER_FLAG, $this->source()->shapeFor($beta));
        self::assertNull($this->source()->shapeFor($alpha));
    }

    // ── Billing somewhere else ─────────────────────────────────────────────────────────

    #[Test]
    public function no_external_billing_connector_is_registered_by_default(): void
    {
        $connectors = app(SubscriptionConnectors::class);

        self::assertSame([], $connectors->all());
        self::assertSame([], $connectors->configured());
        self::assertFalse($connectors->hasConfigured());
        self::assertSame(['registered' => 0, 'configured' => []], $connectors->describe());
    }

    #[Test]
    public function a_registered_connector_with_no_credential_is_not_a_source(): void
    {
        $this->probedWithNothing($this->connection);

        app(SubscriptionConnectors::class)->register($this->billingProvider('Named but not connected', configured: false));

        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::ABSENT, $report['state']);
        self::assertNull($report['shape']);
        self::assertSame(1, $report['connector']['registered']);
        self::assertSame([], $report['connector']['configured']);
    }

    #[Test]
    public function an_authorised_external_billing_system_is_a_discovered_source(): void
    {
        $this->probedWithNothing($this->connection);

        app(SubscriptionConnectors::class)->register($this->billingProvider('Example Billing', configured: true));

        $report = $this->source()->report($this->connection);

        self::assertSame(SubscriptionSource::DISCOVERED, $report['state']);
        self::assertSame(SubscriptionSource::EXTERNAL, $report['shape']);
        self::assertSame(['Example Billing'], $report['connector']['configured']);
        self::assertStringContainsString('external billing system', $report['message']['en']);
        self::assertNull($report['reason']);

        // Still nothing is read: a seam is not an implementation.
        self::assertFalse($report['reports_figures']);
    }

    /** Odoo's own records win: a company that has both is read from the database it accounts in. */
    #[Test]
    public function odoos_own_subscriptions_are_preferred_over_an_external_connector(): void
    {
        $this->probedWithNothing($this->connection);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'sale.order')
            ->update(['fields' => json_encode(['id' => [], 'is_subscription' => ['type' => 'boolean']])]);

        app(SubscriptionConnectors::class)->register($this->billingProvider('Example Billing', configured: true));

        self::assertSame(SubscriptionSource::ORDER_FLAG, $this->source()->report($this->connection)['shape']);
    }

    private function billingProvider(string $name, bool $configured): SubscriptionBillingProvider
    {
        return new FakeBillingProvider($name, $configured);
    }

    // ── The owner's screen ─────────────────────────────────────────────────────────────

    /** @param  list<int>  $companyIds */
    private function admin(array $companyIds = []): User
    {
        $admin = $this->userWithEverything($companyIds);
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }

    #[Test]
    public function the_report_is_published_without_touching_odoo(): void
    {
        $this->probedWithNothing($this->connection);
        $this->actingAs($this->admin());

        $response = $this->getJson("/api/v1/admin/odoo/{$this->connection->id}/subscriptions")
            ->assertOk()
            ->assertJsonPath('data.state', SubscriptionSource::ABSENT)
            ->assertJsonPath('data.reports_figures', false)
            ->assertJsonPath('data.reason', Unavailable::NO_SUBSCRIPTION_SOURCE);

        self::assertSame(SubscriptionSource::probeModels(), $response->json('meta.models'));

        // The billing cycles the platform can restate, each saying whether it is exact.
        $periods = collect($response->json('meta.periods'));
        self::assertSame(['day', 'week', 'month', 'year'], $periods->pluck('unit')->all());
        self::assertSame([false, false, true, true], $periods->pluck('exact')->all());
    }

    #[Test]
    public function the_probe_asks_odoo_and_records_what_it_found(): void
    {
        $this->actingAs($this->admin());

        $this->postJson("/api/v1/admin/odoo/{$this->connection->id}/subscriptions/probe", ['confirm' => true])
            ->assertOk()
            // The demo fixtures carry no subscription model, which is the honest answer for them.
            ->assertJsonPath('data.state', SubscriptionSource::ABSENT)
            ->assertJsonPath('data.shape', null);

        foreach (SubscriptionSource::probeModels() as $model) {
            self::assertDatabaseHas('odoo_capabilities', [
                'odoo_connection_id' => $this->connection->id,
                'model' => $model,
            ]);
        }

        self::assertDatabaseHas('audit_logs', ['action' => 'odoo.subscription_source_probed']);
        self::assertSame(
            SubscriptionSource::ABSENT,
            AuditLog::query()->where('action', 'odoo.subscription_source_probed')->sole()->context['state'] ?? null,
        );
    }

    #[Test]
    public function the_probe_will_not_run_without_being_asked_for_in_so_many_words(): void
    {
        $this->actingAs($this->admin());

        $this->postJson("/api/v1/admin/odoo/{$this->connection->id}/subscriptions/probe")
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm');

        self::assertDatabaseMissing('odoo_capabilities', [
            'odoo_connection_id' => $this->connection->id,
            'model' => 'sale.subscription',
        ]);
    }

    #[Test]
    public function reading_the_report_needs_the_permission_to_manage_connections(): void
    {
        $this->actingAs($this->userWith([]));

        $this->getJson("/api/v1/admin/odoo/{$this->connection->id}/subscriptions")->assertForbidden();
        $this->postJson("/api/v1/admin/odoo/{$this->connection->id}/subscriptions/probe", ['confirm' => true])
            ->assertForbidden();
    }

    // ── The analytics surface ──────────────────────────────────────────────────────────

    #[Test]
    public function a_saas_profile_is_told_whether_recurring_revenue_is_possible_at_all(): void
    {
        $company = Company::query()->where('odoo_connection_id', $this->connection->id)->orderBy('id')->firstOrFail();
        $admin = $this->admin([$company->id]);

        BusinessProfile::set($company, ['saas'], $admin);
        $this->probedWithNothing($this->connection);
        $this->source()->record($this->connection);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/analytics/metrics')
            ->assertOk();

        self::assertSame(['saas'], $response->json('meta.profile.activities'));
        self::assertTrue($response->json('meta.subscriptions.relevant'));

        $connections = $response->json('meta.subscriptions.connections');
        self::assertCount(1, $connections);
        self::assertSame($this->connection->id, $connections[0]['connection_id']);
        self::assertSame(SubscriptionSource::ABSENT, $connections[0]['state']);
        self::assertNull($connections[0]['shape']);
        self::assertSame(Unavailable::NO_SUBSCRIPTION_SOURCE, $connections[0]['reason']);
        self::assertStringContainsString('no subscriptions', $connections[0]['message']['en']);
        self::assertNotNull($connections[0]['probed_at']);
    }

    /**
     * The screen reads the recorded fact, so before anyone has asked it says exactly that.
     *
     * This is the case the state machine exists for. An owner who has just set up a SaaS profile
     * must not be told their Odoo has no subscriptions when nothing has looked.
     */
    #[Test]
    public function a_saas_profile_on_an_unprobed_account_is_told_nobody_has_looked(): void
    {
        $company = Company::query()->where('odoo_connection_id', $this->connection->id)->orderBy('id')->firstOrFail();
        $admin = $this->admin([$company->id]);

        BusinessProfile::set($company, ['saas'], $admin);

        $connections = $this->actingAs($admin)
            ->getJson('/api/v1/analytics/metrics')
            ->assertOk()
            ->json('meta.subscriptions.connections');

        self::assertSame(SubscriptionSource::NOT_PROBED, $connections[0]['state']);
        self::assertNull($connections[0]['probed_at']);
        self::assertStringContainsString('has not been asked yet', $connections[0]['message']['en']);
    }

    /**
     * The screen does not derive the answer; it reads what was written.
     *
     * Proved by writing capability rows that *would* discover a shape and not recording them: the
     * screen keeps saying what the account says, which is what keeps the Odoo layer out of a
     * request someone is waiting on.
     */
    #[Test]
    public function the_screen_reports_the_recorded_answer_and_does_not_recompute_it(): void
    {
        $company = Company::query()->where('odoo_connection_id', $this->connection->id)->orderBy('id')->firstOrFail();
        $admin = $this->admin([$company->id]);

        BusinessProfile::set($company, ['saas'], $admin);
        $this->probedWithNothing($this->connection);
        $this->source()->record($this->connection);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'sale.order')
            ->update(['fields' => json_encode(['id' => [], 'is_subscription' => ['type' => 'boolean']])]);

        $connections = $this->actingAs($admin)
            ->getJson('/api/v1/analytics/metrics')
            ->assertOk()
            ->json('meta.subscriptions.connections');

        self::assertSame(SubscriptionSource::ABSENT, $connections[0]['state'], 'the screen must read the record, not the capability rows');

        // And once the account is asked again, the recorded answer changes.
        $this->source()->record($this->connection->fresh());

        $connections = $this->actingAs($admin)
            ->getJson('/api/v1/analytics/metrics')
            ->assertOk()
            ->json('meta.subscriptions.connections');

        self::assertSame(SubscriptionSource::DISCOVERED, $connections[0]['state']);
        self::assertSame(SubscriptionSource::ORDER_FLAG, $connections[0]['shape']);
        self::assertStringContainsString('Odoo 17', (string) $connections[0]['label']);
        self::assertNull($connections[0]['reason']);
    }

    // ── What the probe writes down ─────────────────────────────────────────────────────

    #[Test]
    public function recording_writes_the_state_the_shape_and_when_it_was_asked(): void
    {
        $this->probedWithNothing($this->connection);

        OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'contract.contract')
            ->update(['available' => true, 'fields' => json_encode(['id' => [], 'name' => []])]);

        $availability = $this->source()->record($this->connection);

        self::assertSame(SubscriptionSource::DISCOVERED, $availability->state);
        self::assertSame(SubscriptionSource::CONTRACT_MODEL, $availability->shape);

        $this->connection->refresh();

        self::assertSame(SubscriptionSource::DISCOVERED, $this->connection->subscription_state);
        self::assertSame(SubscriptionSource::CONTRACT_MODEL, $this->connection->subscription_shape);
        self::assertNotNull($this->connection->subscription_probed_at);
    }

    /** Nothing is written down about an account nobody has asked. */
    #[Test]
    public function recording_an_unprobed_account_writes_no_answer(): void
    {
        $availability = $this->source()->record($this->connection);

        self::assertSame(SubscriptionSource::NOT_PROBED, $availability->state);

        $this->connection->refresh();

        self::assertNull($this->connection->subscription_state);
        self::assertNull($this->connection->subscription_shape);
        self::assertNull($this->connection->subscription_probed_at);
    }

    #[Test]
    public function the_nightly_capability_refresh_records_the_answer_too(): void
    {
        (new RefreshOdooCapabilities($this->connection->id))->handle();

        $this->connection->refresh();

        // The demo fixtures have no subscription model, which is an answer, and it is recorded.
        self::assertSame(SubscriptionSource::ABSENT, $this->connection->subscription_state);
        self::assertNull($this->connection->subscription_shape);
        self::assertNotNull($this->connection->subscription_probed_at);
    }

    #[Test]
    public function the_probe_endpoint_records_what_it_found(): void
    {
        $this->actingAs($this->admin());

        $this->postJson("/api/v1/admin/odoo/{$this->connection->id}/subscriptions/probe", ['confirm' => true])
            ->assertOk();

        self::assertSame(SubscriptionSource::ABSENT, $this->connection->fresh()->subscription_state);
    }

    #[Test]
    public function a_trading_profile_is_not_asked_a_subscription_question(): void
    {
        $company = Company::query()->where('odoo_connection_id', $this->connection->id)->orderBy('id')->firstOrFail();
        $admin = $this->admin([$company->id]);

        BusinessProfile::set($company, ['trading'], $admin);

        $this->actingAs($admin)
            ->getJson('/api/v1/analytics/metrics')
            ->assertOk()
            ->assertJsonPath('meta.subscriptions', null);
    }
}

/**
 * A billing system that is not Odoo, for the tests that prove the seam is only a seam.
 *
 * Named rather than anonymous, and declared outside the test class, because a method called
 * `testConnection` inside one reads as a PHPUnit test to the formatter and gets renamed.
 */
final class FakeBillingProvider implements SubscriptionBillingProvider
{
    public function __construct(private readonly string $label, private readonly bool $configured) {}

    public function name(): string
    {
        return $this->label;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function plans(): array
    {
        return [];
    }

    public function subscriptions(string $changedSince, int $offset = 0, int $limit = 200): array
    {
        return [];
    }

    public function testConnection(): array
    {
        return ['ok' => true, 'message' => 'Nothing is reached; this provider reads nothing.'];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Definitions\AuditTool;
use App\Domain\Ai\Tools\Definitions\SyncStatusTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\Subscriptions\RenewalSchedule;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Dashboards\DashboardTemplates;
use App\Domain\Intelligence\Insights\Detectors\StaleData;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\LargeOrderDetector;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\Dashboard;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\SalesOrder;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Scope boundaries that are not the company filter, and that the company filter cannot hold.
 *
 * {@see CompanyIsolationTest} and {@see ConnectionIsolationTest} cover the ordinary case: a
 * reader asks for their own companies and gets their own figures. The defects here are the ones
 * that survive that, and they come in three shapes.
 *
 * **A join that walks an Odoo id.** Odoo numbers every database from one, so two connected
 * accounts collide on every id as a matter of course — which is why each mirrored table is
 * unique on `(odoo_connection_id, odoo_id)` rather than on the id. A join that matches on the id
 * alone reaches the other account whatever the company filter says, because the filter is on the
 * row the join started from, not on the row it landed on.
 *
 * **A scope resolved again.** `CompanyContext` is bound `scoped`, so re-resolving it with no ids
 * does not compute a local answer — it widens the shared instance to every company the reader
 * may see, for the rest of the request, past the §7 selection and the §8 combined check.
 *
 * **A background job with no scope at all.** A queue worker forgets scoped instances between
 * jobs and a scheduled command never had a request, so neither inherits the selection a reader
 * made. One of those directions is safe and the other is not; both are wrong.
 *
 * Every test here was written against a fixture where the two accounts hold the same Odoo id,
 * because nothing below proves anything unless the ids actually clash.
 */
final class ScopeBoundaryTest extends TestCase
{
    use RefreshDatabase;

    /** Held by a partner in BOTH accounts. */
    private const SHARED_PARTNER = 6100;

    private OdooConnection $alpha;

    private OdooConnection $beta;

    private Company $alphaCompany;

    private Company $betaCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$alpha, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        $this->alpha = $alpha;
        $this->beta = $beta;
        $this->alphaCompany = $alphaFirst;
        $this->betaCompany = $betaFirst;
    }

    // ── A join that walks an Odoo id ───────────────────────────────────────────────────

    /**
     * A renewal names its own account's customer.
     *
     * `dueWithin()` left-joins `partners` on the order's commercial partner id and then takes
     * `coalesce(max(c.name), max(o.partner_name))`. With both accounts holding partner 6100 and
     * no connection predicate, two rows matched and `max()` took whichever name sorted highest —
     * so the owner read a renewal of theirs under a customer belonging to somebody else.
     */
    #[Test]
    public function a_renewal_names_the_customer_from_its_own_account(): void
    {
        $this->rate('KWD', '1');

        // Zebra sorts above Alpha's own name, so an unscoped max() would take it.
        $this->partner($this->beta, self::SHARED_PARTNER, 'Zebra Pharmacy (Beta)');
        $this->partner($this->alpha, self::SHARED_PARTNER, 'Alpha Hospital');

        $this->subscription($this->alpha, $this->alphaCompany, self::SHARED_PARTNER);

        $answer = app(RenewalSchedule::class)->dueWithin([$this->alphaCompany->id], 30, 'KWD');

        self::assertCount(1, $answer['renewals']);
        self::assertSame('Alpha Hospital', $answer['renewals'][0]['customer_name']);
    }

    /** And the same join still finds the name when there is only one account to find it in. */
    #[Test]
    public function a_renewal_still_names_its_customer_when_only_one_account_holds_the_id(): void
    {
        $this->rate('KWD', '1');
        $this->partner($this->alpha, self::SHARED_PARTNER, 'Alpha Hospital');
        $this->subscription($this->alpha, $this->alphaCompany, self::SHARED_PARTNER);

        $answer = app(RenewalSchedule::class)->dueWithin([$this->alphaCompany->id], 30, 'KWD');

        self::assertSame('Alpha Hospital', $answer['renewals'][0]['customer_name']);
    }

    /** A partner row the mirror has since dropped does not name a live contract. */
    #[Test]
    public function a_removed_partner_row_does_not_name_a_renewal(): void
    {
        $this->rate('KWD', '1');
        $this->partner($this->alpha, self::SHARED_PARTNER, 'Alpha Hospital', removed: true);
        $this->subscription($this->alpha, $this->alphaCompany, self::SHARED_PARTNER, partnerName: 'As the order has it');

        $answer = app(RenewalSchedule::class)->dueWithin([$this->alphaCompany->id], 30, 'KWD');

        self::assertSame('As the order has it', $answer['renewals'][0]['customer_name']);
    }

    // ── A scope resolved again ─────────────────────────────────────────────────────────

    /**
     * An AI tool leaves the request's scope as it found it.
     *
     * `AuditTool` resolved `CompanyContext` afresh with no ids, which sets the shared instance to
     * every company the reader may see. The audit then ran across all of them, and so did
     * everything else in the request after it. This asserts the property rather than the call:
     * the scope before and the scope after are the same scope.
     */
    #[Test]
    public function an_ai_tool_does_not_widen_the_requests_company_scope(): void
    {
        $user = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::REPORTS_VIEW_COMBINED,
        ], [$this->alphaCompany->id, $this->betaCompany->id]);

        /** @var CompanyContext $context */
        $context = app(CompanyContext::class);
        $context->resolve($user, [$this->alphaCompany->id]);

        self::assertSame([$this->alphaCompany->id], $context->ids());

        try {
            app(AuditTool::class)->run(['period' => 'last_30_days'], new ToolContext($user, $context, 'en'));
        } catch (ToolRefused) {
            // What the audit answers is not the subject. Whether it leaves the scope alone is.
        }

        self::assertSame(
            [$this->alphaCompany->id],
            app(CompanyContext::class)->ids(),
            'the tool widened the scope of the request it was called in',
        );
        self::assertSame([$this->alphaCompany->id], $context->ids(), 'the shared instance was mutated');
    }

    // ── A background run with no scope ─────────────────────────────────────────────────

    /**
     * A deselected company raises no alert about itself.
     *
     * A detector runs for no reader, so it drops the global company scope — correctly, it has no
     * request scope to read. Three of the five then filtered on nothing at all, and the
     * dispatcher's gate is `canAccessCompany()`, which checks the grant and `is_active` and never
     * `is_selected`. So a company the owner had taken out of Premier went on sending its orders
     * to their phone. V3 §9, and the trait already had `activeCompanyIds()` for it.
     */
    #[Test]
    public function a_deselected_company_raises_no_alert_about_its_own_orders(): void
    {
        $this->order($this->alpha, $this->alphaCompany, 'SO/ALPHA/0001', '5000');
        $this->order($this->beta, $this->betaCompany, 'SO/BETA/0001', '9000');

        Company::query()->whereKey($this->betaCompany->id)->update(['is_selected' => false]);

        $found = iterator_to_array(app(LargeOrderDetector::class)->detect(DetectionWindow::firstRun()));
        $companies = array_map(static fn ($candidate): int => $candidate->companyId, $found);

        self::assertContains($this->alphaCompany->id, $companies);
        self::assertNotContains(
            $this->betaCompany->id,
            $companies,
            'a company the owner took out of Premier still raised an alert about itself',
        );
    }

    /** With both companies selected, both are still detected — the filter narrows and nothing more. */
    #[Test]
    public function both_companies_raise_alerts_while_both_are_selected(): void
    {
        $this->order($this->alpha, $this->alphaCompany, 'SO/ALPHA/0001', '5000');
        $this->order($this->beta, $this->betaCompany, 'SO/BETA/0001', '9000');

        $found = iterator_to_array(app(LargeOrderDetector::class)->detect(DetectionWindow::firstRun()));
        $companies = array_map(static fn ($candidate): int => $candidate->companyId, $found);

        self::assertContains($this->alphaCompany->id, $companies);
        self::assertContains($this->betaCompany->id, $companies);
    }

    // ── A label is business information too ────────────────────────────────────────────

    /**
     * A dashboard cannot be filed against an Odoo account the reader holds nothing in.
     *
     * `company_id` went through a guard that drops an unheld id; `odoo_connection_id`, the field
     * beside it, was validated as an integer and stored as given. The dashboard then came back
     * with `connection.name` — the owner-given name of somebody else's Odoo account. The
     * builder's own documentation answers that a dashboard's connection is a label and isolation
     * is enforced by company, which is true of the figures and is exactly the point: what leaks
     * here is the label.
     */
    #[Test]
    public function a_dashboard_cannot_name_an_odoo_account_the_reader_holds_nothing_in(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->alphaCompany->id]);

        $response = $this->actingAs($user)->postJson('/api/v1/dashboards', [
            'name' => 'Mine',
            'template' => DashboardTemplates::EXECUTIVE,
            'odoo_connection_id' => $this->beta->id,
        ])->assertCreated();

        self::assertNull($response->json('data.connection'), "another account's name was echoed back");
        self::assertNull(
            Dashboard::query()->findOrFail($response->json('data.id'))->odoo_connection_id,
            'an unheld connection id was stored',
        );
    }

    /** The reader's own account is still accepted: the guard narrows and nothing more. */
    #[Test]
    public function a_dashboard_may_name_the_readers_own_odoo_account(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->alphaCompany->id]);

        $response = $this->actingAs($user)->postJson('/api/v1/dashboards', [
            'name' => 'Mine',
            'template' => DashboardTemplates::EXECUTIVE,
            'odoo_connection_id' => $this->alpha->id,
        ])->assertCreated();

        self::assertSame($this->alpha->id, $response->json('data.connection.id'));
    }

    /** And `update` goes through the same guard, which it did not when it ran in the blind loop. */
    #[Test]
    public function updating_a_dashboard_cannot_move_it_to_another_odoo_account(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->alphaCompany->id]);

        $id = $this->actingAs($user)->postJson('/api/v1/dashboards', [
            'name' => 'Mine',
            'template' => DashboardTemplates::EXECUTIVE,
        ])->assertCreated()->json('data.id');

        $this->actingAs($user)
            ->patchJson('/api/v1/dashboards/'.$id, ['odoo_connection_id' => $this->beta->id])
            ->assertOk();

        self::assertNull(Dashboard::query()->findOrFail($id)->odoo_connection_id);
    }

    /**
     * A shared dashboard from another Odoo account is not listed.
     *
     * `shared` is the author's decision to let colleagues reuse an arrangement, and the renderer
     * re-asks the authorisation question per widget on every open, so the figures were safe. The
     * row was not: every row carries `company.name` and `connection.name`, so the listing handed
     * over the names of a company and an account the reader has nothing in.
     */
    #[Test]
    public function a_shared_dashboard_from_another_account_is_not_listed(): void
    {
        $author = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->betaCompany->id]);

        // Shared through `update`, because `store` does not take the flag — a board created with
        // `shared: true` is created private, and a test that only posted would prove nothing.
        $id = $this->actingAs($author)->postJson('/api/v1/dashboards', [
            'name' => 'Beta board',
            'template' => DashboardTemplates::EXECUTIVE,
            'company_id' => $this->betaCompany->id,
        ])->assertCreated()->json('data.id');

        $this->actingAs($author)->patchJson('/api/v1/dashboards/'.$id, ['shared' => true])->assertOk();

        self::assertTrue(Dashboard::query()->findOrFail($id)->shared, 'the fixture was never actually shared');

        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->alphaCompany->id]);
        $listed = $this->actingAs($reader)->getJson('/api/v1/dashboards')->assertOk()->json('data');

        self::assertSame([], array_column($listed, 'name'), "another account's shared board was listed");
    }

    /** A shared dashboard filed against no company is for everybody, which is what sharing is for. */
    #[Test]
    public function a_shared_dashboard_with_no_company_is_listed_for_everybody(): void
    {
        $author = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->betaCompany->id]);

        $id = $this->actingAs($author)->postJson('/api/v1/dashboards', [
            'name' => 'Anyone board',
            'template' => DashboardTemplates::EXECUTIVE,
        ])->assertCreated()->json('data.id');

        $this->actingAs($author)->patchJson('/api/v1/dashboards/'.$id, ['shared' => true])->assertOk();

        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->alphaCompany->id]);
        $listed = $this->actingAs($reader)->getJson('/api/v1/dashboards')->assertOk()->json('data');

        self::assertContains('Anyone board', array_column($listed, 'name'));
    }

    // ── Sync freshness ─────────────────────────────────────────────────────────────────

    /**
     * How fresh this account's figures are, answered by this account's own sync.
     *
     * A checkpoint records one step of one connection's read. Most steps belong to no single
     * company — the sync runs per connection, and only a company-bound step carries a company —
     * so both readers of this table allow `company_id IS NULL` beside the company filter. That
     * branch is correct and it is also the hole: a null company matched **every** connection's
     * checkpoints, so a second Odoo account's sync decided how fresh the first account's screens
     * were. `Freshness::hasEverSynced()` had the connection predicate; these two did not.
     *
     * Beta syncs on the hour here and Alpha has never synced at all. Alpha's reader should be
     * told that nothing has been read — the loudest sentence the detector has — rather than
     * reassured by a mirror belonging to a business they cannot see.
     */
    #[Test]
    public function freshness_is_not_read_from_the_other_accounts_sync(): void
    {
        $this->checkpoint($this->beta, 'sales_orders', CarbonImmutable::now());

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->alphaCompany->id]);
        $insights = app(StaleData::class)->detect($this->metricContext($user), $user);

        self::assertIsArray($insights);
        self::assertCount(1, $insights, "the other account's checkpoint answered for this one");
        self::assertSame('No data has been synchronised yet', $insights[0]->title['en']);
    }

    /** The control: this account's own sync still answers, and answers that all is well. */
    #[Test]
    public function freshness_is_still_read_from_this_accounts_own_sync(): void
    {
        $this->checkpoint($this->alpha, 'sales_orders', CarbonImmutable::now());

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->alphaCompany->id]);

        self::assertSame([], app(StaleData::class)->detect($this->metricContext($user), $user));
    }

    /**
     * The same rule, in the tool the assistant calls.
     *
     * `SyncStatusTool` answers "when did we last read this" in a chat reply, and it read the same
     * table the same way. A tool that reports another account's cadence is §41's grounding rule
     * broken with a true-looking number.
     */
    #[Test]
    public function the_sync_tool_does_not_report_the_other_accounts_cadence(): void
    {
        $this->checkpoint($this->beta, 'sales_orders', CarbonImmutable::now());

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->alphaCompany->id]);
        $result = app(SyncStatusTool::class)->run([], new ToolContext($user, $this->contextFor($user), 'en'));

        self::assertSame(
            'never_synced',
            $result->data['state'] ?? null,
            "the assistant was handed the other account's synchronisation state",
        );
        self::assertFalse($result->data['synced']);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    private function partner(OdooConnection $connection, int $odooId, string $name, bool $removed = false): void
    {
        Partner::query()->insert([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => null,
            'name' => $name,
            'display_name' => $name,
            'is_company' => true,
            'is_customer' => true,
            'is_supplier' => false,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'active' => true,
            'removed_at' => $removed ? now() : null,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function subscription(
        OdooConnection $connection,
        Company $company,
        int $partnerOdooId,
        string $partnerName = 'From the order',
    ): SalesOrder {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 70000 + $connection->id,
            'company_id' => $company->id,
            'name' => 'SUB/'.$connection->id,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'partner_name' => $partnerName,
            'date_order' => CarbonImmutable::now()->subMonth()->toDateTimeString(),
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0',
            'amount_tax' => '0',
            'amount_total' => '0',
            'is_subscription' => true,
            'subscription_state' => SubscriptionState::RUNNING,
            'recurring_monthly' => '100',
            'next_invoice_date' => CarbonImmutable::now()->addDays(7)->toDateString(),
            'synced_at' => now(),
        ]);
    }

    private function order(OdooConnection $connection, Company $company, string $name, string $total): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => crc32($name),
            'company_id' => $company->id,
            'name' => $name,
            'partner_odoo_id' => 5000,
            'commercial_partner_odoo_id' => 5000,
            'partner_name' => 'A Customer',
            'date_order' => CarbonImmutable::now()->subDay()->toDateTimeString(),
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $total,
            'amount_tax' => '0',
            'amount_total' => $total,
            'amount_untaxed_company' => $total,
            'amount_total_company' => $total,
            'synced_at' => now(),
        ]);
    }

    private function checkpoint(OdooConnection $connection, string $stepKey, CarbonImmutable $at): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $connection->id,
            // Null on purpose: the branch that allows a connection-wide checkpoint through is
            // exactly the branch that let another connection's through.
            'company_id' => null,
            'model' => 'sale.order',
            'step_key' => $stepKey,
            'last_success_at' => $at,
            'last_attempt_at' => $at,
            'consecutive_failures' => 0,
            'backfill_complete' => true,
        ]);
    }

    private function metricContext(User $user): MetricContext
    {
        return MetricContext::from(
            $this->contextFor($user),
            DateRange::preset('last_30_days'),
        );
    }

    private function rate(string $currency, string $rate): void
    {
        foreach (range(-2, 2) as $month) {
            CurrencyRate::query()->updateOrCreate(
                [
                    'odoo_connection_id' => $this->alpha->id,
                    'currency_code' => $currency,
                    'base_currency_code' => 'KWD',
                    'rate_date' => CarbonImmutable::now()->addMonths($month)->startOfMonth()->toDateString(),
                ],
                ['rate' => $rate, 'inverse_rate' => $rate],
            );
        }
    }
}

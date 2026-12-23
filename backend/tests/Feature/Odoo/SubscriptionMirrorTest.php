<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\SubscriptionSource;
use App\Domain\Sync\SyncRunner;
use App\Jobs\RefreshOdooCapabilities;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SubscriptionPlan;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §17: reading the subscriptions the probe found.
 *
 * `SubscriptionSourceTest` covers the question — which shape, if any, does this database record
 * subscriptions in. This covers the answer being acted on for the one shape the mirror reads: Odoo
 * 17 and newer, where a subscription is not a record of its own but a `sale.order` carrying
 * `is_subscription` and pointing at a `sale.subscription.plan` for its billing cycle.
 *
 * The same codebase has to be right on three databases, and each gets its own tests here:
 *
 *   - **With Odoo's subscription module.** The fields are requested, the orders are mirrored with
 *     their state, plan, cycle dates and Odoo's own monthly figure, and the plans arrive as master
 *     data ahead of the orders that point at them.
 *   - **Without it.** Not one of the fields is requested — the request is the same request as
 *     before any of this existed — the plan step is reported *skipped* with the model named, and
 *     every subscription column stays null.
 *   - **On 16.4, which named the plan field differently.** The id and the label are kept; the
 *     foreign key is not invented, because the model behind `recurrence_id` is not mirrored.
 *
 * The distinction the whole file turns on is null against false. A database without the module
 * does not have `is_subscription`, so the mirror does not have an answer, and recording `false`
 * would be stating a fact nobody read — the shape of "never treat missing data as zero" (§58) one
 * column down. A figure built on these columns must ask whether `is_subscription` is true, never
 * whether it is not false.
 *
 * Every Odoo call goes to `Http::fake`. Nothing here contacts the owner's installation, and every
 * method used is a read.
 */
final class SubscriptionMirrorTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://odoo.example.test';

    private const KEY = 'subscription-test-key-not-real-0000000000';

    private OdooConnection $connection;

    /** @var list<array{model: string, method: string, body: array<string, mixed>}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        [$this->connection] = $this->seedCompanies();

        config(['odoo.allowed_hosts' => ['odoo.example.test'], 'odoo.resolve_dns' => false]);

        $this->connection->forceFill([
            'base_url' => self::BASE,
            'provider' => 'json2',
            'database_name' => null,
            'max_retries' => 1,
        ]);
        $this->connection->setApiKey(self::KEY);
        $this->connection->save();

        $this->approveHost($this->connection);
    }

    // ── A database with Odoo's subscription module ─────────────────────────────────────

    #[Test]
    public function a_subscription_order_is_mirrored_with_its_state_plan_and_cycle(): void
    {
        $this->withSubscriptionModule();
        $this->fakeOdoo([
            'sale.subscription.plan/search_read' => fn () => [$this->plan()],
            'sale.order/search_read' => fn () => [$this->subscriptionOrder()],
        ]);

        self::assertSame('succeeded', $this->sync('subscription_plans')->status);
        self::assertSame('succeeded', $this->sync('sales_orders')->status);

        $plan = SubscriptionPlan::query()->where('odoo_id', 7)->firstOrFail();
        self::assertSame('Monthly', $plan->name);
        self::assertSame(1, $plan->billing_period_value);
        self::assertSame('month', $plan->billing_period_unit);
        self::assertSame(2, $plan->auto_close_limit);
        self::assertTrue($plan->user_closable);

        $order = DB::table('sales_orders')->where('odoo_id', 500)->first();

        self::assertTrue((bool) $order->is_subscription);
        self::assertSame('3_progress', $order->subscription_state);
        self::assertSame($plan->id, (int) $order->subscription_plan_id, 'the plan is resolved to the mirrored row');
        self::assertSame(7, (int) $order->subscription_plan_odoo_id);
        self::assertSame('Monthly', $order->subscription_plan_name);
        self::assertTrue(BigDecimal::of((string) $order->recurring_monthly)->isEqualTo('120'), "Odoo's own monthly figure is read, not derived");
        self::assertSame('2027-02-01', substr((string) $order->next_invoice_date, 0, 10));
        self::assertSame('2026-02-01', substr((string) $order->subscription_start_date, 0, 10));
        self::assertSame('2025-06-01', substr((string) $order->first_contract_date, 0, 10));
        self::assertNull($order->subscription_end_date, 'an open-ended subscription has no end date, and none is invented');
    }

    #[Test]
    public function the_subscription_fields_are_requested_only_where_the_database_has_them(): void
    {
        $this->withSubscriptionModule();
        $this->fakeOdoo(['sale.order/search_read' => fn () => []]);

        $this->sync('sales_orders');

        $requested = $this->callsTo('sale.order', 'search_read')[0]['body']['fields'];

        foreach (['is_subscription', 'subscription_state', 'plan_id', 'recurring_monthly', 'next_invoice_date', 'start_date', 'end_date', 'first_contract_date', 'subscription_id'] as $field) {
            self::assertContains($field, $requested, "{$field} is in this database's field map and must be read");
        }

        // 16.4's name for the plan is not in this database's map, so it is not asked for.
        self::assertNotContains('recurrence_id', $requested);
    }

    /**
     * The order a renewal came from, so revenue that moved is not read as revenue that left.
     *
     * `subscription_id` is Odoo's "Parent Contract" — the many2one the SUCCESSOR carries back to
     * the order it renews. Without it `SubscriptionMovement::bridge()` can see only that one
     * contract stopped billing and another started, and publishes a renewed month as 100% churn.
     *
     * Both halves are asserted: the successor carries the id, and the first order of a chain —
     * which renews nothing — stays null rather than being given one.
     */
    #[Test]
    public function the_order_a_renewal_came_from_is_mirrored(): void
    {
        $this->withSubscriptionModule();
        $this->fakeOdoo([
            'sale.order/search_read' => fn () => [
                $this->subscriptionOrder(),
                $this->order(502, [
                    'is_subscription' => true,
                    'subscription_state' => '3_progress',
                    'plan_id' => [7, 'Monthly'],
                    'recurring_monthly' => 130.0,
                    'next_invoice_date' => '2027-03-01',
                    'start_date' => '2027-02-01',
                    'end_date' => false,
                    'first_contract_date' => '2025-06-01',
                    // Odoo names the parent as a many2one pair, like every other relation.
                    'subscription_id' => [500, 'SO500'],
                ]),
            ],
        ]);

        self::assertSame('succeeded', $this->sync('sales_orders')->status);

        self::assertSame(
            500,
            (int) DB::table('sales_orders')->where('odoo_id', 502)->value('subscription_parent_odoo_id'),
            'the successor names the order it renews',
        );
        self::assertNull(
            DB::table('sales_orders')->where('odoo_id', 500)->value('subscription_parent_odoo_id'),
            'the first contract of a chain renews nothing, and no parent is invented for it',
        );
    }

    /**
     * A database without the Subscriptions app is asked for nothing new.
     *
     * The whole safety of adding `subscription_id` rests on this: the field is optional in
     * `ModelRegistry`, so `CapabilityDiscovery::fieldsFor()` asks for it only where `fields_get`
     * returned it. A wrong or absent field name therefore degrades to a null column, never to a
     * failed read or a wrong figure.
     */
    #[Test]
    public function a_database_without_the_module_is_not_asked_for_the_renewal_link(): void
    {
        $this->withoutSubscriptionModule();
        $this->fakeOdoo(['sale.order/search_read' => fn () => []]);

        $this->sync('sales_orders');

        self::assertNotContains(
            'subscription_id',
            $this->callsTo('sale.order', 'search_read')[0]['body']['fields'],
        );
    }

    #[Test]
    public function an_ordinary_order_on_a_subscription_database_is_false_and_not_null(): void
    {
        $this->withSubscriptionModule();
        $this->fakeOdoo([
            'sale.order/search_read' => fn () => [$this->order(501, [
                'is_subscription' => false,
                'subscription_state' => false,
                'plan_id' => false,
                'recurring_monthly' => 0.0,
                'next_invoice_date' => false,
                'start_date' => false,
                'end_date' => false,
                'first_contract_date' => false,
            ])],
        ]);

        self::assertSame('succeeded', $this->sync('sales_orders')->status);

        $order = DB::table('sales_orders')->where('odoo_id', 501)->first();

        self::assertNotNull($order->is_subscription, 'the field was read, so the answer is known');
        self::assertFalse((bool) $order->is_subscription);
        self::assertNull($order->subscription_state);
        self::assertNull($order->subscription_plan_id);
        self::assertNull($order->next_invoice_date);
    }

    #[Test]
    public function the_plans_sync_before_the_orders_that_point_at_them(): void
    {
        // Master data before transactions, or an order's plan would resolve to nothing on the
        // first cycle of a fresh account and need a second pass to repair.
        $order = array_search('sale.order', ModelRegistry::syncOrder(), true);
        $plans = array_search('sale.subscription.plan', ModelRegistry::syncOrder(), true);

        self::assertIsInt($plans);
        self::assertIsInt($order);
        self::assertLessThan($order, $plans);
    }

    #[Test]
    public function a_plans_billing_cycle_is_restated_per_month_rather_than_stored_that_way(): void
    {
        $this->withSubscriptionModule();
        $this->fakeOdoo([
            'sale.subscription.plan/search_read' => fn () => [
                $this->plan(7, 'Monthly', 1, 'month'),
                $this->plan(8, 'Yearly', 1, 'year'),
                $this->plan(9, 'Fortnightly', 2, 'week'),
                $this->plan(10, 'Unknown cycle', false, false),
            ],
        ]);

        self::assertSame('succeeded', $this->sync('subscription_plans')->status);

        $period = fn (int $odooId) => SubscriptionPlan::query()->where('odoo_id', $odooId)->firstOrFail()->period();

        // A yearly plan restates into months by arithmetic; a fortnightly one by a calendar
        // convention. `BillingPeriod` says which, and nothing in the mirror flattens the two.
        self::assertTrue(BigDecimal::of((string) $period(8)->monthlyFrom('1200'))->isEqualTo('100'));
        self::assertTrue($period(8)->isExactInMonths());
        self::assertFalse($period(9)->isExactInMonths());
        self::assertTrue(BigDecimal::of((string) $period(7)->monthlyFrom('120'))->isEqualTo('120'));

        // And a plan whose cycle this database did not give us has none. Null, not monthly.
        self::assertNull($period(10));
    }

    // ── A database without it ──────────────────────────────────────────────────────────

    #[Test]
    public function without_the_module_not_one_subscription_field_is_requested(): void
    {
        $this->withoutSubscriptionModule();
        $this->fakeOdoo(['sale.order/search_read' => fn () => []]);

        $this->sync('sales_orders');

        $requested = $this->callsTo('sale.order', 'search_read')[0]['body']['fields'];

        foreach (['is_subscription', 'subscription_state', 'plan_id', 'recurrence_id', 'recurring_monthly', 'next_invoice_date', 'start_date', 'end_date', 'first_contract_date'] as $field) {
            self::assertNotContains($field, $requested, "{$field} is not in this database and asking for it is how Odoo answers 500");
        }
    }

    #[Test]
    public function without_the_module_every_subscription_column_stays_null(): void
    {
        $this->withoutSubscriptionModule();
        $this->fakeOdoo(['sale.order/search_read' => fn () => [$this->order(502)]]);

        self::assertSame('succeeded', $this->sync('sales_orders')->status);

        $order = DB::table('sales_orders')->where('odoo_id', 502)->first();

        // Null, not false. Nobody asked this database whether the order is a subscription, and
        // "not read" is a different fact from "not a subscription".
        self::assertNull($order->is_subscription);
        self::assertNull($order->subscription_state);
        self::assertNull($order->subscription_plan_id);
        self::assertNull($order->subscription_plan_odoo_id);
        self::assertNull($order->recurring_monthly);
        self::assertNull($order->next_invoice_date);
        self::assertNull($order->first_contract_date);
    }

    #[Test]
    public function without_the_module_the_plan_step_is_skipped_and_names_the_model(): void
    {
        $this->withoutSubscriptionModule();
        $this->fakeOdoo();

        $job = $this->sync('subscription_plans');

        self::assertSame('skipped', $job->status, 'a module that is not installed is skipped, never failed and never succeeded');
        self::assertStringContainsString('sale.subscription.plan', (string) $job->error_summary);
        self::assertSame(0, SubscriptionPlan::query()->count());
        self::assertSame([], $this->callsTo('sale.subscription.plan', 'search_read'), 'nothing is read from a model that is not there');
    }

    // ── A database on 16.4, which named the plan field differently ──────────────────────

    #[Test]
    public function the_older_recurrence_field_is_read_without_inventing_a_foreign_key(): void
    {
        // 16.4 called it `recurrence_id`, pointing at `sale.temporal.recurrence` — a model this
        // mirror does not hold, and must not pretend to.
        $this->capability('sale.order', $this->orderFields([
            'is_subscription', 'subscription_state', 'recurrence_id', 'recurring_monthly', 'next_invoice_date',
        ]));
        $this->capability('sale.subscription.plan', [], available: false);

        // A plan already mirrored under the same id, from the other model. Two Odoo models number
        // their rows from one alike, exactly as two databases do, so an id read out of
        // `recurrence_id` must not be looked up among plans at all — finding one would attach a
        // subscription to a billing cycle it has nothing to do with.
        $decoy = SubscriptionPlan::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 4,
            'name' => 'Not this one',
            'billing_period_value' => 1,
            'billing_period_unit' => 'month',
            'active' => true,
        ]);

        $this->fakeOdoo([
            'sale.order/search_read' => fn () => [$this->order(503, [
                'is_subscription' => true,
                'subscription_state' => '3_progress',
                'recurrence_id' => [4, 'Every 2 Weeks'],
                'recurring_monthly' => 70.0,
                'next_invoice_date' => '2027-01-15',
            ])],
        ]);

        self::assertSame('succeeded', $this->sync('sales_orders')->status);
        $requested = $this->callsTo('sale.order', 'search_read')[0]['body']['fields'];

        self::assertContains('recurrence_id', $requested);
        self::assertNotContains('plan_id', $requested);

        $order = DB::table('sales_orders')->where('odoo_id', 503)->first();

        self::assertTrue((bool) $order->is_subscription);
        self::assertSame(4, (int) $order->subscription_plan_odoo_id, 'the id is kept, so the order can still say which plan it is on');
        self::assertSame('Every 2 Weeks', $order->subscription_plan_name);
        self::assertNull($order->subscription_plan_id, 'the model behind this id is not mirrored, so no link is fabricated');
        self::assertNotSame($decoy->id, $order->subscription_plan_id);
    }

    // ── Reading the history again, once, when the answer changes ────────────────────────

    #[Test]
    public function an_account_that_becomes_a_subscription_account_reads_its_orders_again(): void
    {
        $checkpoint = $this->ordersCheckpoint();
        $this->withSubscriptionModule();
        $this->fakeOdoo();

        self::assertNull($this->connection->fresh()->subscription_shape);

        (new RefreshOdooCapabilities($this->connection->id))->handle();

        self::assertSame(SubscriptionSource::ORDER_FLAG, $this->connection->fresh()->subscription_shape);

        // The subscription columns live on orders that incremental synchronisation will never
        // read again by itself: without this they stay null for the whole history.
        $checkpoint->refresh();
        self::assertNull($checkpoint->cursor_write_date);
        self::assertFalse($checkpoint->backfill_complete);
        // The completeness claim goes with the cursor: the step has not read this model whole
        // since the columns changed, and a screen must not report that it has.
        self::assertNull($checkpoint->full_import_completed_at);
        self::assertNull($checkpoint->full_import_provider);

        // And the account's own first full import is not unmade by one step reading again.
        self::assertNotNull($this->connection->fresh()->initial_sync_completed_at);
    }

    #[Test]
    public function an_account_whose_answer_has_not_changed_reads_nothing_again(): void
    {
        $this->connection->forceFill([
            'subscription_state' => SubscriptionSource::DISCOVERED,
            'subscription_shape' => SubscriptionSource::ORDER_FLAG,
            'subscription_probed_at' => now()->subDay(),
        ])->save();

        $checkpoint = $this->ordersCheckpoint();
        $this->withSubscriptionModule();
        $this->fakeOdoo();

        (new RefreshOdooCapabilities($this->connection->id))->handle();

        // A nightly refresh finding yesterday's answer must not re-read the largest table in the
        // mirror every night.
        self::assertNotNull($checkpoint->refresh()->cursor_write_date);
        self::assertTrue($checkpoint->backfill_complete);
        self::assertNotNull($checkpoint->full_import_completed_at);
    }

    #[Test]
    public function an_account_on_a_shape_the_mirror_does_not_read_reads_nothing_again(): void
    {
        $checkpoint = $this->ordersCheckpoint();

        // Odoo 16's own subscription model: discovered, and deliberately not mirrored.
        $this->capability('sale.order', $this->orderFields());
        $this->capability('sale.subscription', ['id' => [], 'name' => [], 'recurring_total' => []]);
        $this->fakeOdoo();

        (new RefreshOdooCapabilities($this->connection->id))->handle();

        self::assertSame(SubscriptionSource::SUBSCRIPTION_MODEL, $this->connection->fresh()->subscription_shape);
        self::assertNotNull($checkpoint->refresh()->cursor_write_date, 'nothing on this shape would be read into the orders');
    }

    // ── Isolation ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_plan_belongs_to_the_connection_it_was_read_from(): void
    {
        $other = OdooConnection::query()->create([
            'name' => 'Another', 'base_url' => 'https://other.odoo.test', 'provider' => 'mock',
            'is_active' => true, 'timeout_seconds' => 30, 'max_concurrency' => 1, 'max_retries' => 1,
            'page_size' => 100, 'circuit_state' => 'closed', 'consecutive_failures' => 0, 'health_state' => 'unknown',
        ]);

        // Two Odoo databases number their plans from one alike. A plan id on its own is not an
        // identity, which is why every mirror row is keyed by (connection, odoo_id).
        SubscriptionPlan::query()->create([
            'odoo_connection_id' => $other->id, 'odoo_id' => 7, 'name' => 'Theirs', 'active' => true,
        ]);

        $this->withSubscriptionModule();
        $this->fakeOdoo([
            'sale.subscription.plan/search_read' => fn () => [$this->plan()],
            'sale.order/search_read' => fn () => [$this->subscriptionOrder()],
        ]);

        $this->sync('subscription_plans');
        $this->sync('sales_orders');

        $ours = SubscriptionPlan::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('odoo_id', 7)
            ->firstOrFail();

        self::assertSame('Monthly', $ours->name);
        self::assertSame(2, SubscriptionPlan::query()->where('odoo_id', 7)->count());
        self::assertSame(
            $ours->id,
            (int) DB::table('sales_orders')->where('odoo_id', 500)->value('subscription_plan_id'),
            'the order links to its own account\'s plan, not to the other one that shares the id',
        );
    }

    #[Test]
    public function mirroring_subscriptions_writes_nothing_to_odoo(): void
    {
        $this->withSubscriptionModule();
        $this->fakeOdoo([
            'sale.subscription.plan/search_read' => fn () => [$this->plan()],
            'sale.order/search_read' => fn () => [$this->subscriptionOrder()],
        ]);

        $this->sync('subscription_plans');
        $this->sync('sales_orders');

        self::assertNotSame([], $this->calls);

        foreach ($this->calls as $call) {
            self::assertContains(
                $call['method'],
                ['fields_get', 'search_count', 'search_read', 'read'],
                "{$call['model']}.{$call['method']} is not a read",
            );
        }
    }

    // ── Fixtures ───────────────────────────────────────────────────────────────────────

    /**
     * A database with Odoo's enterprise subscription module installed.
     */
    private function withSubscriptionModule(): void
    {
        $this->capability('sale.order', $this->orderFields([
            'is_subscription', 'subscription_state', 'plan_id', 'recurring_monthly',
            'next_invoice_date', 'start_date', 'end_date', 'first_contract_date',
            'subscription_id',
        ]));

        $this->capability('sale.subscription.plan', [
            'id' => [], 'name' => [], 'billing_period_value' => [], 'billing_period_unit' => [],
            'auto_close_limit' => [], 'user_closable' => [], 'active' => [], 'write_date' => [],
        ]);
    }

    /**
     * A database without it: `sale.order` has none of the fields and the plan model is absent.
     */
    private function withoutSubscriptionModule(): void
    {
        $this->capability('sale.order', $this->orderFields());
        $this->capability('sale.subscription.plan', [], available: false);
    }

    /**
     * `fields_get` for `sale.order`: everything the registry asks for that a base Odoo has, plus
     * whichever subscription fields this database is being given.
     *
     * @param  list<string>  $extra
     * @return array<string, array<string, mixed>>
     */
    private function orderFields(array $extra = []): array
    {
        $base = [
            'id', 'name', 'company_id', 'partner_id', 'date_order', 'state', 'currency_id',
            'amount_total', 'amount_untaxed', 'amount_tax', 'invoice_status', 'delivery_status',
            'commitment_date', 'user_id', 'team_id', 'client_order_ref', 'note',
            'partner_invoice_id', 'create_date', 'write_date',
        ];

        return array_fill_keys([...$base, ...$extra], ['type' => 'char', 'store' => true]);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function capability(string $model, array $fields, bool $available = true): OdooCapability
    {
        return OdooCapability::query()->updateOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'model' => $model],
            [
                'available' => $available,
                'readable' => $available,
                'fields' => $fields,
                'missing_fields' => [],
                'probed_at' => now(),
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function plan(int $id = 7, string $name = 'Monthly', int|false $value = 1, string|false $unit = 'month'): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'billing_period_value' => $value,
            'billing_period_unit' => $unit,
            'auto_close_limit' => 2,
            'user_closable' => true,
            'active' => true,
            'write_date' => '2026-12-01 08:00:00',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptionOrder(): array
    {
        return $this->order(500, [
            'is_subscription' => true,
            'subscription_state' => '3_progress',
            'plan_id' => [7, 'Monthly'],
            'recurring_monthly' => 120.0,
            'next_invoice_date' => '2027-02-01',
            'start_date' => '2026-02-01',
            'end_date' => false,
            'first_contract_date' => '2025-06-01',
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function order(int $id, array $extra = []): array
    {
        return [
            'id' => $id,
            'name' => 'SO'.$id,
            'company_id' => [1, 'First Company'],
            'partner_id' => [40, 'A Customer'],
            'date_order' => '2026-12-01 09:00:00',
            'state' => 'sale',
            'currency_id' => [1, 'KWD'],
            'amount_total' => 120.0,
            'amount_untaxed' => 120.0,
            'amount_tax' => 0.0,
            'create_date' => '2026-12-01 09:00:00',
            'write_date' => '2026-12-01 09:00:00',
            ...$extra,
        ];
    }

    /**
     * A checkpoint that says the orders have been read to the end.
     */
    private function ordersCheckpoint(): SyncCheckpoint
    {
        $this->connection->forceFill(['initial_sync_completed_at' => now()->subWeek()])->save();

        return SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'model' => 'sale.order',
            'step_key' => 'sales_orders',
            'cursor_write_date' => now()->subDay(),
            'backfill_complete' => true,
            'full_import_completed_at' => now()->subDay(),
            'full_import_provider' => 'json2',
            'full_import_mode' => 'initial',
            'last_success_at' => now()->subDay(),
        ]);
    }

    private function sync(string $step): SyncJob
    {
        $this->app['auth']->forgetGuards();

        return (new SyncRunner($this->connection->fresh(), app(OdooProvider::class)))->run($step, 'initial');
    }

    /**
     * Route every JSON-2 call to a handler, recording it.
     *
     * @param  array<string, \Closure>  $routes  "model/method" => fn (array $body) => array
     */
    private function fakeOdoo(array $routes = []): void
    {
        Http::fake(function (HttpRequest $request) use ($routes) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            [, , , $model, $method] = explode('/', $path);

            $this->calls[] = ['model' => $model, 'method' => $method, 'body' => $request->data()];

            $handler = $routes["{$model}/{$method}"] ?? null;

            if ($handler !== null) {
                return Http::response($handler($request->data()));
            }

            return match ($method) {
                'search_count' => Http::response('0'),
                default => Http::response([]),
            };
        });
    }

    /**
     * @return list<array{model: string, method: string, body: array<string, mixed>}>
     */
    private function callsTo(string $model, string $method): array
    {
        return array_values(array_filter(
            $this->calls,
            fn (array $call) => $call['model'] === $model && $call['method'] === $method,
        ));
    }
}

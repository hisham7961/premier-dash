<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Tools\Definitions\DataQualityTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Tools\ToolResult;
use App\Models\Company;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §41's six tools: the V3 engines as the assistant reaches them.
 *
 * §41 lists eight questions the assistant must be able to answer and one rule about how:
 * *"Reuse the existing agent registry and orchestration. Do not create separate duplicate
 * calculation engines."* Each of these tools is a window onto a class the screens already call, so
 * what is worth testing is not the arithmetic — that has its own tests, against its own fixtures —
 * but the three things a window can get wrong:
 *
 * 1. **The boundary.** A tool must refuse a reader who may not have the figure, by name, and must
 *    not become a second door into a permissioned page.
 * 2. **The refusal.** A measurement that does not exist must come back as an unavailable answer
 *    with a reason, never as nought and never as an empty table that reads as "nothing happened".
 * 3. **The caveat.** Each of these engines returns a figure that is easy to misreport — projected
 *    cash as a bank balance, a simulated period as next quarter, a page of a ranking as a share.
 *    The note and the direction carry the sentence that stops it, so both must be there.
 */
final class SpecialistToolsTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 911,
            'company_id' => null,
            'name' => 'Saline 500ml',
            'default_code' => 'SKU-911',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '5.000',
            'standard_price' => '3.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------- the six are reachable

    #[Test]
    public function every_tool_v3_adds_is_registered(): void
    {
        $keys = app(ToolRegistry::class)->keys();

        foreach (['subscription_intelligence', 'data_quality', 'concentration_analysis',
            'reorder_suggestions', 'cash_flow_plan', 'simulate_scenario'] as $key) {
            self::assertContains($key, $keys, "{$key} is not registered");
        }

        // That none of them declares a company or connection argument is checked over the whole
        // registry by `AiControlStatusTest`, which reads every registered tool: the company scope
        // comes from the context the server built, and a tool that took one would let a prompt
        // choose the company.
    }

    // ---------------------------------------------------------------- data quality

    #[Test]
    public function the_data_quality_tool_is_behind_the_permission_its_own_page_is_behind(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        try {
            app(ToolRegistry::class)->invoke('data_quality', [], $this->toolContext($reader));
            self::fail('A reader without the health permission must be refused.');
        } catch (ToolRefused $e) {
            self::assertSame('not_permitted', $e->reason);
            self::assertStringContainsString(Permissions::ADMIN_VIEW_SYNC_HEALTH, $e->getMessage());
        }
    }

    #[Test]
    public function the_data_quality_tool_keeps_the_four_states_apart_and_publishes_no_score(): void
    {
        $this->anInvoiceWhoseTaxIsNotMirrored();

        $data = $this->invoke('data_quality', extraPermissions: [Permissions::FINANCE_VIEW_EXPENSES])->data;

        self::assertSame(28, $data['conditions_total']);
        self::assertSame(28, $data['conditions_checked']);
        self::assertNull($data['score'], 'a quality percentage must not be published');
        self::assertNotSame('', $data['why_no_score']);

        // Four separate lists, and a confirmed finding in the right one.
        foreach (['confirmed', 'warnings', 'could_not_be_evaluated', 'healthy'] as $state) {
            self::assertArrayHasKey($state, $data);
        }

        self::assertNotSame([], $data['confirmed']);
        self::assertContains('unavailable_tax_data', array_column($data['confirmed'], 'check'));
    }

    /** A finding is about one company, and which one it is reaches a model only as a token. */
    #[Test]
    public function the_company_a_finding_is_about_is_known_to_the_minimiser(): void
    {
        $this->anInvoiceWhoseTaxIsNotMirrored();

        $names = new Minimiser;
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$this->companyId]);
        $result = app(ToolRegistry::class)->invoke('data_quality', [], $this->toolContext($reader), $names);
        $company = Company::query()->findOrFail($this->companyId)->name;
        $said = (string) json_encode($result->payload(), JSON_UNESCAPED_UNICODE);

        self::assertStringContainsString($company, $said, 'the finding says which company it is about');
        self::assertStringNotContainsString($company, $names->apply($said));
    }

    #[Test]
    public function the_data_quality_tool_leaves_the_expenses_to_whoever_may_see_them_and_writes_down_what_that_took(): void
    {
        $without = $this->invoke('data_quality', ['checks' => ['expenses_of_unknown_kind']]);
        $with = $this->invoke('data_quality', ['checks' => ['expenses_of_unknown_kind']], [Permissions::FINANCE_VIEW_EXPENSES]);

        self::assertSame([0, 1], [$without->data['conditions_checked'], $with->data['conditions_checked']]);
        self::assertSame([1, 0], [$without->data['conditions_this_reader_may_not_see'], $with->data['conditions_this_reader_may_not_see']]);
        self::assertContains(Permissions::FINANCE_VIEW_EXPENSES, app(DataQualityTool::class)->opens([]));
    }

    #[Test]
    public function the_data_quality_tool_narrows_to_the_conditions_asked_for(): void
    {
        $result = $this->invoke('data_quality', ['checks' => ['missing_currency_rates']]);

        self::assertSame(1, $result->data['conditions_checked']);
        self::assertSame(['missing_currency_rates'], $result->data['checks_asked_for']);
        self::assertStringContainsString('only those conditions were examined', (string) $result->direction);
    }

    #[Test]
    public function the_data_quality_tool_refuses_a_condition_that_does_not_exist(): void
    {
        try {
            $this->invoke('data_quality', ['checks' => ['everything_is_fine']]);
            self::fail('An unknown condition must be refused.');
        } catch (ToolRefused $e) {
            self::assertSame('bad_arguments', $e->reason);
        }
    }

    // ---------------------------------------------------------------- subscriptions

    #[Test]
    public function recurring_revenue_with_no_observed_history_is_refused_rather_than_reported_as_nought(): void
    {
        $result = $this->invoke('subscription_intelligence', ['view' => 'movement']);

        self::assertFalse($result->data['bridge']['available']);
        self::assertNotNull($result->note);
        self::assertNotSame('', $result->note['ar']);
        self::assertStringContainsString('do not describe a missing measurement as no change', (string) $result->direction);
    }

    #[Test]
    public function the_cohort_view_asks_for_the_customer_permission_the_route_asks_for(): void
    {
        $reader = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_SUBSCRIPTIONS],
            [$this->companyId],
        );

        // The other three views answer this reader.
        self::assertSame('coverage', app(ToolRegistry::class)
            ->invoke('subscription_intelligence', ['view' => 'coverage'], $this->toolContext($reader))
            ->data['view']);

        try {
            app(ToolRegistry::class)
                ->invoke('subscription_intelligence', ['view' => 'cohorts'], $this->toolContext($reader));
            self::fail('The cohort view must ask for the customer permission.');
        } catch (ToolRefused $e) {
            self::assertSame('not_permitted', $e->reason);
            self::assertStringContainsString(Permissions::SALES_VIEW_CUSTOMERS, $e->getMessage());
        }
    }

    /**
     * The direction and the figures in the same payload have to agree about the basis.
     *
     * The cohort answer is two questions wearing one name and this platform answers them from
     * two different places: *who is in a cohort* comes from Odoo's own `first_contract_date` —
     * the day the customer signed, needing no observation — and *what happened to a cohort
     * since* comes from this platform's observations. The direction was written from the
     * observation half and told the model the opposite of what the engine does: that a cohort
     * is "counted from the month this platform first observed the contract, not from the month
     * the customer signed". The model reads the direction, so what the model was told about
     * these figures contradicted the figures.
     */
    #[Test]
    public function the_cohort_direction_matches_the_basis_it_ships_with(): void
    {
        $result = $this->invoke('subscription_intelligence', ['view' => 'cohorts']);
        $direction = (string) $result->direction;

        self::assertNotSame('', $direction);

        // Membership: Odoo's first-contract date, which is when the customer signed.
        self::assertStringContainsString('first signed', $direction);
        self::assertStringContainsString('first-contract date', $direction);
        self::assertStringNotContainsString('not from the month the customer signed', $direction);

        // Retention: this platform's own observations, and an unobserved month end said as
        // unobserved rather than as nought.
        self::assertStringContainsString('unobserved', $direction);
    }

    #[Test]
    public function an_unknown_subscription_view_is_refused_with_the_four_that_exist(): void
    {
        try {
            $this->invoke('subscription_intelligence', ['view' => 'everything']);
            self::fail('An unknown view must be refused.');
        } catch (ToolRefused $e) {
            self::assertSame('bad_arguments', $e->reason);
            self::assertStringContainsString('movement', $e->getMessage());
            self::assertStringContainsString('cohorts', $e->getMessage());
        }
    }

    // ---------------------------------------------------------------- concentration

    #[Test]
    public function concentration_is_measured_over_the_whole_set_and_names_its_entities(): void
    {
        $this->order($this->companyId, 'Gulf Trading', '900.000');
        $this->order($this->companyId, 'Small Clinic', '100.000');

        $result = $this->invoke('concentration_analysis', [
            'metric' => 'revenue',
            'dimension' => 'customer',
            'range' => 'last_90_days',
        ]);

        self::assertTrue($result->data['ranking']['available']);
        self::assertSame(2, $result->data['ranking']['entities']);
        self::assertSame(Classification::CONFIDENTIAL, $result->classification);

        // Named customers are declared as identities, so the minimiser tokenises them by id
        // rather than leaving the name in the sentence.
        self::assertSame(['customer', 'customer'], array_column($result->entities, 'kind'));
        self::assertContains('Gulf Trading', array_column($result->entities, 'name'));

        self::assertStringContainsString('not by adding the rows you were sent', (string) $result->direction);
    }

    #[Test]
    public function a_figure_with_no_parts_to_apportion_is_refused_with_the_reason(): void
    {
        try {
            // A margin is a percentage. A share of a percentage is not a quantity.
            $this->invoke('concentration_analysis', ['metric' => 'gross_margin_percent', 'dimension' => 'customer']);
            self::fail('A ratio must be refused.');
        } catch (ToolRefused $e) {
            self::assertSame('bad_arguments', $e->reason);
        }
    }

    // ---------------------------------------------------------------- reorder

    #[Test]
    public function an_empty_watch_list_is_a_fact_and_not_a_healthy_shelf(): void
    {
        $result = $this->invoke('reorder_suggestions', [], [Permissions::INVENTORY_VIEW]);

        self::assertSame(0, $result->data['recommendations']);
        self::assertSame('low_stock_watch_list', $result->data['products_from']);
        self::assertStringContainsString('not the same as nothing needing to be reordered', $result->note['en']);
        self::assertStringContainsString('Do not report it as "stock is healthy"', (string) $result->direction);
    }

    #[Test]
    public function the_reorder_tool_says_in_both_languages_that_it_orders_nothing(): void
    {
        $result = $this->invoke('reorder_suggestions', ['product_ids' => [$this->product->id]], [Permissions::INVENTORY_VIEW]);

        self::assertStringContainsString('raises a purchase order', $result->note['en']);
        self::assertStringContainsString('طلب شراء', $result->note['ar']);
        self::assertStringContainsString('do not offer to place one', (string) $result->direction);
    }

    // ---------------------------------------------------------------- cash flow

    #[Test]
    public function the_cash_statement_keeps_its_two_chains_apart_and_says_it_is_not_a_bank_balance(): void
    {
        $result = $this->invoke('cash_flow_plan', ['days' => 90], [Permissions::FINANCE_VIEW]);

        self::assertSame(90, $result->data['days']);
        self::assertArrayHasKey('closing_cash', $result->data['statement']);
        self::assertArrayHasKey('closing_cash_with_assumptions', $result->data['statement']);
        self::assertStringContainsString('not a bank balance', $result->note['en']);
        self::assertStringContainsString('ليس رصيداً بنكياً', $result->note['ar']);
        self::assertStringContainsString('do not add', (string) $result->direction);
    }

    #[Test]
    public function an_impossible_basis_is_refused_rather_than_quietly_replaced(): void
    {
        try {
            $this->invoke('cash_flow_plan', ['basis' => 'guessed'], [Permissions::FINANCE_VIEW]);
            self::fail('An unknown basis must be refused.');
        } catch (ToolRefused $e) {
            self::assertSame('bad_arguments', $e->reason);
            self::assertStringContainsString('confirmed', $e->getMessage());
        }
    }

    // ---------------------------------------------------------------- simulation

    #[Test]
    public function a_simulation_says_it_is_a_simulation_of_a_measured_period(): void
    {
        $this->order($this->companyId, 'Gulf Trading', '1000.000');

        $result = $this->invoke('simulate_scenario', [
            'assumptions' => [['lever' => 'purchase_cost', 'change_percent' => '10']],
        ], [Permissions::FINANCE_VIEW]);

        self::assertTrue($result->data['is_simulated']);
        self::assertSame('purchase_cost', $result->data['assumptions'][0]['lever']);
        self::assertTrue($result->data['assumptions'][0]['modelled']);
        self::assertStringContainsString('not a forecast of a future period', $result->note['en']);
        self::assertStringContainsString('never describe a simulated figure as next month', (string) $result->direction);
    }

    #[Test]
    public function an_unknown_lever_and_an_impossible_change_are_both_refused(): void
    {
        foreach ([
            ['lever' => 'the_weather', 'change_percent' => '10'],
            ['lever' => 'purchase_cost', 'change_percent' => '100000'],
            ['lever' => 'purchase_cost', 'change_percent' => 'a lot'],
        ] as $assumption) {
            try {
                $this->invoke('simulate_scenario', ['assumptions' => [$assumption]], [Permissions::FINANCE_VIEW]);
                self::fail('A nonsense assumption must be refused: '.json_encode($assumption));
            } catch (ToolRefused $e) {
                self::assertSame('bad_arguments', $e->reason, json_encode($assumption));
            }
        }
    }

    #[Test]
    public function a_simulation_with_no_assumption_is_refused_with_the_levers_that_exist(): void
    {
        try {
            $this->invoke('simulate_scenario', ['assumptions' => []], [Permissions::FINANCE_VIEW]);
            self::fail('A simulation needs an assumption.');
        } catch (ToolRefused $e) {
            self::assertStringContainsString('purchase_cost', $e->getMessage());
        }
    }

    // ---------------------------------------------------------------- fixtures

    /** @param  array<string, mixed>  $arguments */
    private function invoke(string $key, array $arguments = [], array $extraPermissions = []): ToolResult
    {
        return app(ToolRegistry::class)->invoke($key, $arguments, $this->toolContext(
            $this->userWith(array_values(array_unique([
                Permissions::DASHBOARD_VIEW,
                Permissions::SALES_VIEW,
                Permissions::SALES_VIEW_CUSTOMERS,
                Permissions::ADMIN_VIEW_SYNC_HEALTH,
                // §27's own keys for the subscription book and for a simulation, which the
                // tools require as their routes do. This helper's reader is whoever may use
                // the tool being invoked; `NamedPermissionGateTest` holds the separate
                // question of what happens to a reader with only the parent.
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
                Permissions::FINANCE_VIEW,
                Permissions::FINANCE_VIEW_SIMULATIONS,
                ...$extraPermissions,
                // `TestCase::userWith()` asserts every key it is handed exists, by count, so a
                // caller passing `finance.view` on top of the base list would trip that rather
                // than the catalogue check it is there for.
            ])), [$this->companyId]),
        ));
    }

    private function toolContext(User $user): ToolContext
    {
        return new ToolContext($user, app(CompanyContext::class)->resolve($user), 'en', 'KWD');
    }

    private function anInvoiceWhoseTaxIsNotMirrored(): void
    {
        DB::table('invoices')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 4242,
            'company_id' => $this->companyId,
            'name' => 'INV-4242',
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => now()->toDateString(),
            'date' => now()->toDateString(),
            'currency_code' => 'KWD',
            'amount_untaxed' => '100.000',
            'amount_tax' => '5.000',
            'amount_total' => '105.000',
            'amount_residual' => '105.000',
            'company_currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function order(int $companyId, string $customer, string $net): void
    {
        static $n = 0;
        $n++;

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000 + $n,
            'company_id' => $companyId,
            'name' => 'SO/'.(7000 + $n),
            'partner_odoo_id' => 200 + $n,
            'commercial_partner_odoo_id' => 200 + $n,
            'partner_name' => $customer,
            'date_order' => now()->subDays(5)->toDateTimeString(),
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'salesperson_odoo_id' => 7,
            'salesperson_name' => 'Noura',
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 80000 + $n,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $companyId,
            'product_id' => $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'product_brand_id' => null,
            'name' => $this->product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
            'price_unit' => $net,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_tax' => '0',
            'price_total' => $net,
            'purchase_price' => '1.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }
}

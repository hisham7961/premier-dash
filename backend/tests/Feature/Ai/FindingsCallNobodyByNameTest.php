<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\Definitions\InsightTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Models\Budget;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksForNames;
use Tests\TestCase;

/**
 * What the findings tell a model about people and things: that there is one, and never which.
 *
 * One invented shop, in trouble in every way a finding is about somebody: a customer who carries the
 * month, one who stopped coming, one whose contract renews, a product that is out, one hardly bought,
 * one that became dearer at its supplier, a brand behind its plan and an account that is not read.
 */
final class FindingsCallNobodyByNameTest extends TestCase
{
    use LooksForNames, RefreshDatabase;

    /**
     * Findings about the business as a whole.
     *
     * A detector that is added has to be put here, or seen speaking of somebody below.
     */
    private const ABOUT_NOBODY = [
        'anomalous_period', 'churn_rising', 'data_quality_issues', 'forecast_cash_shortage', 'margin_compression',
        'receivables_growth', 'recurring_revenue_shift', 'revenue_shift', 'unusual_expense',
    ];

    private OdooConnection $account;

    private Company $shop;

    private Company $elsewhere;

    private User $reader;

    /** @var array<string, Product> */
    private array $goods = [];

    private int $next = 40000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-20 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [$this->account, $this->shop, , , $this->elsewhere] = $this->seedTwoConnections();
        $this->shop->update(['name' => 'Aldebaran Trading']);
        $this->elsewhere->update(['name' => 'Betelgeuse Foods', 'display_name_override' => 'Betelgeuse Kitchen']);

        $this->shelves();
        $this->sales();
        $this->purchases();
        $this->renewals();
        $this->plans();
        $this->readings();

        $this->reader = $this->userWithEverything([$this->shop->id, $this->elsewhere->id]);
        $this->actingAs($this->reader);
    }

    #[Test]
    public function no_finding_of_any_detector_hands_a_name_to_a_model(): void
    {
        $names = $this->everyName();

        foreach (['en', 'ar'] as $language) {
            $result = $this->findings($language);

            self::assertSame([], $this->leavesByName($result, $names), 'in '.$language);
            self::assertSame(Classification::CONFIDENTIAL, $result->classification);
        }
    }

    #[Test]
    public function every_detector_that_speaks_of_somebody_was_heard_here(): void
    {
        $heard = array_values(array_unique(array_column($this->findings('en')->data['findings'], 'kind')));
        $silent = array_diff(app(InsightEngine::class)->keys(), $heard, self::ABOUT_NOBODY);

        self::assertSame([], array_values($silent), 'These said nothing, so nobody knows whom they would name.');
    }

    #[Test]
    public function whoever_a_finding_is_about_is_cited_once_by_the_number_the_other_tools_know_it_by(): void
    {
        $cited = collect($this->findings('en')->sources)->mapWithKeys(static fn (array $one): array => [$one['label'] => $one['kind'].' '.$one['id']])->all();

        self::assertSame('product '.$this->goods['out']->id, $cited['Procyon tablets']);
        self::assertSame('customer '.$this->account->id.':501', $cited['Rigel Hospital']);
        self::assertSame('customer '.$this->account->id.':503', $cited['Vega Clinics']);
        self::assertArrayNotHasKey('Betelgeuse Kitchen', $cited, 'a company that is in scope is no citation');
    }

    private function findings(string $language): ToolResult
    {
        $scope = app(CompanyContext::class)->resolve($this->reader);

        return app(InsightTool::class)->run(['range' => 'last_30_days'], new ToolContext($this->reader, $scope, $language, 'KWD'));
    }

    /** Four products: one with nothing left, one hardly bought, and two that are bought and sold. */
    private function shelves(): void
    {
        $brand = ProductBrand::query()->create(['slug' => 'capella', 'name' => 'Capella Labs', 'name_ar' => 'مختبرات كابيلا', 'is_active' => true, 'sort_order' => 1]);

        foreach ([
            'out' => ['Procyon tablets', '0', '20'],
            'idle' => ['Canopus gauze', '90000', null],
            'dear' => ['Sirius saline', '400', null],
            'sold' => ['Altair scanner', '400', null],
        ] as $key => [$name, $onHand, $threshold]) {
            $number = ++$this->next;
            $this->goods[$key] = Product::query()->create([
                'odoo_connection_id' => $this->account->id, 'odoo_id' => $number, 'company_id' => null, 'name' => $name,
                'default_code' => 'P-'.$number, 'product_type' => 'consu', 'is_storable' => true, 'uom_name' => 'Units',
                'list_price' => '3.000', 'standard_price' => '1.500', 'currency_code' => 'KWD', 'active' => true,
                'product_brand_id' => $brand->id, 'synced_at' => now(),
            ]);
            DB::table('inventory_balances')->insert($this->row() + [
                'product_id' => $this->goods[$key]->id, 'product_odoo_id' => $number, 'location_odoo_id' => 8, 'location_usage' => 'internal',
                'quantity' => $onHand, 'reserved_quantity' => '0', 'available_quantity' => $onHand,
            ]);

            if ($threshold !== null) {
                DB::table('inventory_thresholds')->insert([
                    'company_id' => $this->shop->id, 'product_id' => $this->goods[$key]->id, 'low_stock_qty' => $threshold,
                    'priority' => 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function sales(): void
    {
        foreach ([501 => 'Rigel Hospital', 502 => 'Deneb Pharmacy', 503 => 'Vega Clinics', 504 => 'Mira Medical'] as $number => $name) {
            $this->partner($number, $name, customer: true);
        }

        // Two years of steady demand, one a month of the gauze, and all of it from one customer.
        for ($month = 0; $month < 24; $month++) {
            foreach (['out' => '300', 'dear' => '30', 'sold' => '30', 'idle' => '1'] as $key => $quantity) {
                $this->order(501, 'Rigel Hospital', CarbonImmutable::parse('2026-07-02')->subMonthsNoOverflow($month), $key, $quantity);
            }
        }

        // Every ten days from January to the end of March, and then no more.
        for ($visit = 0; $visit < 9; $visit++) {
            $this->order(502, 'Deneb Pharmacy', CarbonImmutable::parse('2026-01-05')->addDays(10 * $visit), 'sold', '1');
        }
    }

    /** The same saline from the same wholesaler, at 1.500 in June and at 3.000 in July. Everything takes ten days. */
    private function purchases(): void
    {
        $this->partner(601, 'Antares Wholesale', customer: false);

        foreach ([
            ['2026-06-05', '1.500', 'dear'], ['2026-07-06', '3.000', 'dear'],
            ['2026-04-01', '1.500', 'out'], ['2026-05-01', '1.500', 'out'], ['2026-04-02', '1.500', 'idle'], ['2026-05-02', '1.500', 'idle'],
        ] as [$day, $price, $goods]) {
            $line = $this->row();
            $net = (string) (100 * (float) $price);
            $order = DB::table('purchase_orders')->insertGetId($this->row() + [
                'name' => 'PO/'.$this->next, 'partner_odoo_id' => 601, 'partner_name' => 'Antares Wholesale', 'date_order' => $day.' 10:00:00',
                'state' => 'purchase', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_untaxed' => $net, 'amount_tax' => '0',
                'amount_total' => $net, 'amount_untaxed_company' => $net, 'amount_total_company' => $net, 'rate_to_company' => '1',
            ]);
            DB::table('purchase_order_items')->insert($line + [
                'purchase_order_id' => $order, 'order_odoo_id' => $this->next, 'product_id' => $this->goods[$goods]->id,
                'product_odoo_id' => $this->goods[$goods]->odoo_id, 'name' => 'Line', 'product_qty' => '100', 'qty_received' => '100',
                'qty_invoiced' => '100', 'price_unit' => $price, 'discount' => '0', 'price_subtotal' => $net, 'price_tax' => '0',
                'price_total' => $net, 'currency_code' => 'KWD', 'order_date' => $day.' 10:00:00', 'uom_odoo_id' => 1,
            ]);
            $ordered = $this->next;
            DB::table('shipments')->insert($this->row() + [
                'name' => 'WH/IN/'.$ordered, 'picking_type_code' => 'incoming', 'state' => 'done', 'scheduled_date' => $day.' 10:00:00',
                'date_done' => CarbonImmutable::parse($day)->addDays(10)->toDateString().' 10:00:00', 'purchase_order_odoo_id' => $ordered,
            ]);
        }
    }

    private function renewals(): void
    {
        foreach ([503 => ['Vega Clinics', '900.000'], 504 => ['Mira Medical', '700.000']] as $number => [$name, $monthly]) {
            DB::table('sales_orders')->insert($this->row() + [
                'name' => 'SUB/'.$number, 'partner_odoo_id' => $number, 'commercial_partner_odoo_id' => $number, 'partner_name' => $name,
                'date_order' => '2026-07-01 09:00:00', 'state' => 'sale', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
                'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0', 'is_subscription' => true,
                'subscription_state' => '3_progress', 'recurring_monthly' => $monthly, 'next_invoice_date' => '2026-07-28',
            ]);
        }
    }

    private function plans(): void
    {
        $brand = ProductBrand::query()->firstOrFail();

        foreach ([[BudgetScope::BRAND, (string) $brand->id, $brand->name], [BudgetScope::COMPANY, (string) $this->shop->id, $this->shop->name]] as [$scope, $member, $label]) {
            Budget::query()->create([
                'company_id' => $this->shop->id, 'measure' => 'revenue', 'scope' => $scope, 'member_key' => $member, 'member_label' => $label,
                'period_type' => 'month', 'period_start' => '2026-07-01', 'period_end' => '2026-07-31', 'amount' => '900000.000',
                'currency_code' => 'KWD', 'alert_at_percent' => 80,
            ]);
        }
    }

    /** Two accounts, neither read for a week. */
    private function readings(): void
    {
        foreach ([$this->shop, $this->elsewhere] as $company) {
            DB::table('sync_checkpoints')->insert([
                'odoo_connection_id' => $company->odoo_connection_id, 'company_id' => null, 'step_key' => 'sale_orders', 'model' => 'sale.order',
                'last_success_at' => now()->subDays(7), 'backfill_complete' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function partner(int $number, string $name, bool $customer): void
    {
        DB::table('partners')->insert([
            'odoo_id' => $number, 'company_id' => null, 'name' => $name, 'display_name' => $name, 'commercial_partner_odoo_id' => $number,
            'is_company' => true, 'is_customer' => $customer, 'is_supplier' => ! $customer, 'active' => true,
        ] + $this->row());
    }

    private function order(int $customer, string $name, CarbonImmutable $on, string $goods, string $quantity): void
    {
        $net = (string) (3 * (float) $quantity);
        $day = $on->toDateString().' 10:00:00';
        $line = $this->row();
        $order = DB::table('sales_orders')->insertGetId($this->row() + [
            'name' => 'SO/'.$this->next, 'partner_odoo_id' => $customer, 'commercial_partner_odoo_id' => $customer, 'partner_name' => $name,
            'date_order' => $day, 'state' => 'sale', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_untaxed' => $net,
            'amount_tax' => '0', 'amount_total' => $net, 'amount_untaxed_company' => $net, 'amount_total_company' => $net,
        ]);
        DB::table('sales_order_items')->insert($line + [
            'sales_order_id' => $order, 'order_odoo_id' => $this->next, 'product_id' => $this->goods[$goods]->id,
            'product_odoo_id' => $this->goods[$goods]->odoo_id, 'product_brand_id' => $this->goods[$goods]->product_brand_id, 'name' => 'Line',
            'product_uom_qty' => $quantity, 'qty_delivered' => $quantity, 'qty_invoiced' => $quantity, 'price_unit' => '3.000', 'discount' => '0',
            'price_subtotal' => $net, 'price_tax' => '0', 'price_total' => $net, 'currency_code' => 'KWD', 'order_date' => $day,
        ]);
    }

    /** @return array<string, mixed> what every mirrored row of this shop carries */
    private function row(): array
    {
        return [
            'odoo_connection_id' => $this->account->id, 'odoo_id' => ++$this->next, 'company_id' => $this->shop->id,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
    }
}

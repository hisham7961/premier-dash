<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Reorder\PolicyReader;
use App\Domain\Intelligence\Reorder\ReorderPolicy;
use App\Domain\Intelligence\Reorder\ServiceLevel;
use App\Models\Product;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The replenishment policy that applies to a product, in a company.
 *
 * V3 §34 asks for a configurable service level, safety stock method, coverage bounds, review
 * frequency, lead time and packaging, and for a calculation explanation beside every figure. Both
 * halves are held here: which rule wins, and whether the answer can say who decided it.
 */
final class ReorderPolicyTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private int $productId;

    private int $otherProductId;

    private int $brandId;

    private int $supplierId;

    private PolicyReader $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;
        $this->reader = app(PolicyReader::class);

        $this->brandId = DB::table('product_brands')->insertGetId([
            'name' => 'Vitalis', 'slug' => 'vitalis', 'is_active' => true,
            'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->productId = $this->product(901, 'Insulin pen', $this->brandId);
        $this->otherProductId = $this->product(902, 'Lancet box', null);

        $this->supplierId = DB::table('partners')->insertGetId([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 4401, 'company_id' => null,
            'name' => 'Gulf Medical Supplies', 'is_company' => true, 'is_supplier' => true,
            'supplier_rank' => 3, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    #[Test]
    public function with_no_rule_at_all_every_figure_is_a_documented_default_and_says_so(): void
    {
        /*
         * §34 wants an explanation beside each figure. For a product nobody has configured, the
         * only honest explanation is that nobody configured it: a reorder point calculated at a
         * 95% service level is a real figure, but 95% is this platform's choice and not the
         * owner's, and a screen that does not distinguish the two invites a reader to defend a
         * number nobody picked.
         */
        $policy = $this->policyFor($this->productId);

        $this->assertSame(ServiceLevel::DEFAULT, $policy->serviceLevel);
        $this->assertSame(ReorderPolicy::SAFETY_MEASURED, $policy->safetyStockMethod);
        $this->assertSame(0, $policy->reviewDays);
        $this->assertNull($policy->leadTimeDays);
        $this->assertTrue($policy->minimumOrderQty->isZero());
        // Null and not one: a multiple of one rounds 18.285 up to 19, which is right for a
        // product counted in pieces and an invention for one weighed in kilograms.
        $this->assertNull($policy->orderMultiple);
        $this->assertTrue($policy->isEntirelyDefault());

        foreach (ReorderPolicy::FIELDS as $field) {
            $this->assertSame('default', $policy->levelOf($field), $field.' should have defaulted');
        }

        [$english, $arabic] = $policy->explain();
        $this->assertStringContainsString('Nothing has been configured for this product', $english);
        $this->assertStringContainsString('documented default', $english);
        $this->assertStringContainsString('95%', $english);
        $this->assertStringContainsString('افتراض', $arabic);
    }

    #[Test]
    public function the_product_rule_beats_the_brand_rule_beats_the_company_rule(): void
    {
        $wide = $this->rule(['company_id' => $this->companyId, 'service_level' => '0.9000']);
        $brand = $this->rule([
            'company_id' => $this->companyId, 'product_brand_id' => $this->brandId,
            'service_level' => '0.9500',
        ]);
        $product = $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'service_level' => '0.9900',
        ]);

        $policy = $this->policyFor($this->productId);
        $this->assertSame('0.9900', $policy->serviceLevel);
        $this->assertSame(['level' => 'product', 'rule_id' => $product], $policy->sources['service_level']);

        // The brandless product in the same company falls to the company rule, not the brand one.
        $this->assertSame('0.9000', $this->policyFor($this->otherProductId)->serviceLevel);

        DB::table('inventory_thresholds')->where('id', $product)->delete();
        $this->assertSame(['level' => 'brand', 'rule_id' => $brand], $this->policyFor($this->productId)->sources['service_level']);

        DB::table('inventory_thresholds')->where('id', $brand)->delete();
        $this->assertSame(['level' => 'company', 'rule_id' => $wide], $this->policyFor($this->productId)->sources['service_level']);
    }

    #[Test]
    public function a_rule_naming_a_company_beats_one_naming_none_at_the_same_width(): void
    {
        /*
         * A null company means every company the owner holds, which is the broader claim. Written
         * at the same width, the rule that names a company is the narrower one and wins — and the
         * other company, which that rule does not name, keeps the broad one.
         */
        // The broad rule is written last and claims the keener priority of the two. Neither of
        // those outranks naming the company, so without that term it would win and this would read
        // as a tie broken by recency.
        $narrow = $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'review_days' => 3, 'priority' => 50,
        ]);
        $everyone = $this->rule([
            'company_id' => null, 'product_id' => $this->productId,
            'review_days' => 14, 'priority' => 5,
        ]);

        $policies = $this->reader->read([$this->productId], $this->context());

        $this->assertSame(3, $policies[$this->companyId][$this->productId]->reviewDays);
        $this->assertSame($narrow, $policies[$this->companyId][$this->productId]->sources['review_days']['rule_id']);

        $this->assertSame(14, $policies[$this->otherCompanyId][$this->productId]->reviewDays);
        $this->assertSame($everyone, $policies[$this->otherCompanyId][$this->productId]->sources['review_days']['rule_id']);

        // Both are product rules by width — naming a company narrows who a rule reaches, not what
        // it is about — so the width reads the same in both companies and the rule id is what
        // separates them.
        $this->assertSame('product', $policies[$this->otherCompanyId][$this->productId]->levelOf('review_days'));
    }

    #[Test]
    public function a_rule_naming_one_company_sets_nothing_in_another(): void
    {
        $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'service_level' => '0.9900', 'order_multiple' => '12',
        ]);

        $policies = $this->reader->read([$this->productId], $this->context());

        $this->assertSame('0.9900', $policies[$this->companyId][$this->productId]->serviceLevel);
        $this->assertTrue($policies[$this->otherCompanyId][$this->productId]->isEntirelyDefault());
    }

    #[Test]
    public function each_field_takes_the_most_specific_rule_that_mentions_it(): void
    {
        /*
         * The trap this guards against: a product rule that sets only an order multiple should not
         * drop that product out of its company's service level. A reader who set one field and
         * silently unset four has been handed a worse policy than the one they started with.
         */
        $company = $this->rule([
            'company_id' => $this->companyId,
            'service_level' => '0.9900', 'review_days' => 7, 'min_coverage_days' => 10,
        ]);
        $product = $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'order_multiple' => '12', 'review_days' => 2,
        ]);

        $policy = $this->policyFor($this->productId);

        $this->assertTrue($policy->orderMultiple?->isEqualTo(12));
        $this->assertSame('product', $policy->levelOf('order_multiple'));
        $this->assertSame(2, $policy->reviewDays);
        $this->assertSame('product', $policy->levelOf('review_days'));

        $this->assertSame('0.9900', $policy->serviceLevel);
        $this->assertSame(['level' => 'company', 'rule_id' => $company], $policy->sources['service_level']);
        $this->assertSame(10, $policy->minCoverageDays);
        $this->assertSame($product, $policy->sources['order_multiple']['rule_id']);
    }

    #[Test]
    public function a_suppliers_own_rule_sets_the_wait_and_the_packaging(): void
    {
        $this->rule([
            'company_id' => $this->companyId, 'supplier_id' => $this->supplierId,
            'lead_time_days' => '9.5', 'minimum_order_qty' => '50', 'order_multiple' => '10',
        ]);

        $policy = $this->policyFor($this->productId, supplier: true);

        $this->assertTrue($policy->leadTimeDays?->isEqualTo('9.5'));
        $this->assertSame('supplier', $policy->levelOf('lead_time_days'));
        $this->assertTrue($policy->minimumOrderQty->isEqualTo(50));
        $this->assertTrue($policy->orderMultiple?->isEqualTo(10));

        // Without the supplier named for this product, that rule is not this product's rule.
        $this->assertNull($this->policyFor($this->productId)->leadTimeDays);
    }

    #[Test]
    public function a_suppliers_rule_outranks_the_brands_for_what_a_supplier_constrains(): void
    {
        /*
         * A minimum order is a fact about that supplier's trade; a brand says nothing about it. So
         * the supplier wins — but only for the three fields a supplier rule may carry, and the
         * brand keeps everything else.
         */
        $brand = $this->rule([
            'company_id' => $this->companyId, 'product_brand_id' => $this->brandId,
            'minimum_order_qty' => '5', 'service_level' => '0.8000',
        ]);
        $this->rule([
            'company_id' => $this->companyId, 'supplier_id' => $this->supplierId,
            'minimum_order_qty' => '50',
        ]);

        $policy = $this->policyFor($this->productId, supplier: true);

        $this->assertTrue($policy->minimumOrderQty->isEqualTo(50));
        $this->assertSame('supplier', $policy->levelOf('minimum_order_qty'));
        $this->assertSame('0.8000', $policy->serviceLevel);
        $this->assertSame(['level' => 'brand', 'rule_id' => $brand], $policy->sources['service_level']);
    }

    #[Test]
    public function a_product_rule_still_outranks_its_suppliers(): void
    {
        $this->rule([
            'company_id' => $this->companyId, 'supplier_id' => $this->supplierId,
            'lead_time_days' => '9', 'order_multiple' => '10',
        ]);
        $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'lead_time_days' => '21',
        ]);

        $policy = $this->policyFor($this->productId, supplier: true);

        $this->assertTrue($policy->leadTimeDays?->isEqualTo('21'));
        $this->assertSame('product', $policy->levelOf('lead_time_days'));

        // The field the product rule said nothing about still comes from the supplier.
        $this->assertTrue($policy->orderMultiple?->isEqualTo(10));
        $this->assertSame('supplier', $policy->levelOf('order_multiple'));
    }

    #[Test]
    public function a_service_level_written_onto_a_supplier_row_is_not_read(): void
    {
        /*
         * The API refuses this combination. A row can still arrive by other means, and honouring
         * it would apply one product's risk decision to every product that supplier sells — so the
         * reader ignores it at the width as well, and the default stands.
         */
        DB::table('inventory_thresholds')->insert([
            'company_id' => $this->companyId, 'supplier_id' => $this->supplierId,
            'service_level' => '0.5000', 'min_coverage_days' => 99, 'lead_time_days' => '4',
            'priority' => 20, 'is_active' => true, 'expiry_warning_days' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $policy = $this->policyFor($this->productId, supplier: true);

        $this->assertSame(ServiceLevel::DEFAULT, $policy->serviceLevel);
        $this->assertSame('default', $policy->levelOf('service_level'));
        $this->assertNull($policy->minCoverageDays);
        $this->assertTrue($policy->leadTimeDays?->isEqualTo('4'));
    }

    #[Test]
    public function an_inactive_rule_is_not_read(): void
    {
        $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'service_level' => '0.9900', 'is_active' => false,
        ]);

        $this->assertTrue($this->policyFor($this->productId)->isEntirelyDefault());
    }

    #[Test]
    public function a_rule_scoped_to_a_warehouse_is_left_alone(): void
    {
        /*
         * The column exists, nothing offers it and nothing reads it: stock is judged per company
         * here. Reading such a rule as though it applied to the whole company would apply a setting
         * more widely than its own row says, which is the defect the low-stock joins were just
         * fixed for.
         */
        $warehouseId = DB::table('warehouses')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 11,
            'company_id' => $this->companyId, 'name' => 'Shuwaikh', 'code' => 'SHW',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'warehouse_id' => $warehouseId, 'service_level' => '0.9900',
        ]);

        $this->assertTrue($this->policyFor($this->productId)->isEntirelyDefault());
    }

    #[Test]
    public function two_rules_at_the_same_width_are_settled_by_priority_then_by_which_was_written_last(): void
    {
        // The keener priority is written first, so recency alone would pick the other one.
        $keener = $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'service_level' => '0.9900', 'priority' => 5,
        ]);
        $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'service_level' => '0.8000', 'priority' => 40,
        ]);

        $this->assertSame($keener, $this->policyFor($this->productId)->sources['service_level']['rule_id']);
        $this->assertSame('0.9900', $this->policyFor($this->productId)->serviceLevel);

        $latest = $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'service_level' => '0.9000', 'priority' => 5,
        ]);

        $this->assertSame($latest, $this->policyFor($this->productId)->sources['service_level']['rule_id']);
        $this->assertSame('0.9000', $this->policyFor($this->productId)->serviceLevel);
    }

    #[Test]
    public function a_safety_stock_method_this_platform_does_not_implement_is_not_acted_on(): void
    {
        /*
         * Validation allows three. A fourth can only arrive from a row written around the API, and
         * acting on it would mean a recommendation calculated by a method with no implementation
         * behind it — so it is read as saying nothing and the documented default stands, which is a
         * method that does exist.
         */
        DB::table('inventory_thresholds')->insert([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'safety_stock_method' => 'quantum', 'review_days' => 4, 'priority' => 10,
            'is_active' => true, 'expiry_warning_days' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $policy = $this->policyFor($this->productId);

        $this->assertSame(ReorderPolicy::SAFETY_MEASURED, $policy->safetyStockMethod);
        $this->assertSame('default', $policy->levelOf('safety_stock_method'));

        // The rest of that rule is read as written; one unusable field does not void the row.
        $this->assertSame(4, $policy->reviewDays);
        $this->assertSame('product', $policy->levelOf('review_days'));
    }

    #[Test]
    public function the_explanation_separates_what_was_chosen_from_what_was_assumed(): void
    {
        $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'service_level' => '0.9900', 'order_multiple' => '12',
        ]);

        [$english, $arabic] = $this->policyFor($this->productId)->explain();

        $this->assertStringContainsString('Configured: service level 99% (set for this product)', $english);
        $this->assertStringContainsString('order multiple 12 (set for this product)', $english);
        $this->assertStringContainsString('Defaulted, not chosen:', $english);
        $this->assertStringContainsString('safety stock method measured', $english);
        $this->assertStringContainsString('review continuous', $english);
        $this->assertStringContainsString('مضبوط:', $arabic);
        $this->assertStringContainsString('افتراضي لم يُختَر:', $arabic);
    }

    #[Test]
    public function a_budget_is_read_for_a_company_and_for_a_supplier_and_nowhere_else(): void
    {
        $this->rule(['company_id' => $this->companyId, 'purchase_budget' => '25000']);
        $this->rule([
            'company_id' => $this->companyId, 'supplier_id' => $this->supplierId,
            'purchase_budget' => '8000',
        ]);
        // A budget against one product is not a budget; the API refuses it and this ignores it.
        DB::table('inventory_thresholds')->insert([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'purchase_budget' => '1', 'priority' => 10, 'is_active' => true,
            'expiry_warning_days' => 30, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $budgets = $this->reader->budgets($this->context());

        $this->assertSame(['25000.000000'], array_values($budgets['companies']));
        $this->assertSame([$this->companyId], array_keys($budgets['companies']));
        $this->assertSame([$this->supplierId => '8000.000000'], $budgets['suppliers']);
    }

    #[Test]
    public function a_budget_belonging_to_a_company_out_of_scope_is_not_read(): void
    {
        $this->rule(['company_id' => $this->otherCompanyId, 'purchase_budget' => '25000']);

        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($this->userWithEverything([$this->companyId]), [$this->companyId]),
            DateRange::of(now()->subMonths(6)->toImmutable(), now()->toImmutable()),
            'KWD',
        );

        $this->assertSame([], $this->reader->budgets($context)['companies']);
    }

    #[Test]
    public function packaging_rounds_an_order_up_to_the_smallest_whole_number_of_packs_that_meets_the_minimum(): void
    {
        /*
         * Up, and composed rather than sequenced: rounding down would recommend less than the
         * shortfall and leave the product short by the remainder, and raising to the minimum
         * AFTER the ceiling would answer a quantity the packaging cannot express.
         *
         * **The expectation at `$both->packaged(13)` moved because the owner took a decision on
         * 2026-12-19**, on the board's recommendation, settling
         * `INV-suggested-quantity-is-not-a-multiple-of-the-packaging`. It asserted 50 — the
         * minimum, reached by rounding 13 up to 24 and then raising it to 50, which is not a whole
         * number of twelves. It now asserts 60: the minimum is raised to the packaging like any
         * other quantity. Twelve to a box and never below fifty means five boxes, because four is
         * 48 and the owner said never below fifty.
         *
         * The reason this test used to give for the old order was that "applying the minimum first
         * would let the multiple round it back below the minimum", which cannot happen — the
         * rounding is a ceiling and a ceiling never reduces a quantity. Correcting that reasoning
         * is what left the old order with nothing behind it; the decision is what changed it.
         */
        $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'minimum_order_qty' => '50', 'order_multiple' => '12',
        ]);

        $this->rule([
            'company_id' => $this->companyId, 'product_id' => $this->otherProductId,
            'order_multiple' => '12',
        ]);

        $both = $this->policyFor($this->productId);
        $multipleOnly = $this->policyFor($this->otherProductId);

        // Twelve to a box, no minimum: thirteen units is two boxes.
        $this->assertTrue($multipleOnly->packaged(BigDecimal::of('13'))->isEqualTo(24));
        $this->assertTrue($multipleOnly->packaged(BigDecimal::of('12'))->isEqualTo(12));
        $this->assertTrue($multipleOnly->packaged(BigDecimal::of('1'))->isEqualTo(12));

        // Twelve to a box and never below fifty: two boxes is short of the minimum, and fifty is
        // not a whole number of twelves, so the answer is the five boxes that cover it.
        $this->assertTrue($both->packaged(BigDecimal::of('13'))->isEqualTo(60));
        $this->assertTrue($both->packaged(BigDecimal::of('51'))->isEqualTo(60));
        $this->assertTrue($both->packaged(BigDecimal::of('60'))->isEqualTo(60));

        // Nothing to order is nothing to order, at any packaging.
        $this->assertTrue($both->packaged(BigDecimal::zero())->isZero());
        $this->assertTrue($both->packaged(BigDecimal::of('-5'))->isZero());
    }

    #[Test]
    public function a_minimum_that_is_not_a_whole_number_of_packs_is_raised_to_the_next_whole_pack(): void
    {
        /*
         * The owner's decision, taken on 2026-12-19 on the board's recommendation, settling
         * `INV-suggested-quantity-is-not-a-multiple-of-the-packaging`.
         *
         * **What this used to assert, under the name
         * `a_minimum_that_is_not_a_whole_number_of_packs_answers_the_minimum`:** where both a
         * minimum and a multiple are configured and the minimum is not itself a multiple of it,
         * the answer was the minimum — 25 against a multiple of 10, 50 against a multiple of 12,
         * 20 against a multiple of 6 — and three of the five pairs below came back with a
         * remainder against the pack. A supplier shipping in tens cannot ship 25. That answer was
         * pinned deliberately, because the pair of settings is the owner's own and the output is
         * advisory (V3 §34 — the engine never raises a purchase order), so changing it was a
         * decision and not a repair.
         *
         * **What it asserts now:** the minimum is raised to the packaging like any other
         * quantity, so every pair comes back a whole number of packs and none below the minimum.
         * The loop is unchanged and the fifth column, which was the open question, is now a
         * constant `true` — kept rather than dropped, because it is the property the decision
         * bought and a regression would show up in it first.
         */
        $pairs = [
            // multiple, minimum, asked, answered, a whole number of packs?
            ['10', '25', '1', '30', true],
            ['10', '25', '12', '30', true],
            ['10', '30', '12', '30', true],
            ['12', '50', '26', '60', true],
            ['6', '20', '12', '24', true],
        ];

        foreach ($pairs as $index => [$multiple, $minimum, $asked, $answer, $whole]) {
            $productId = $this->productFor($index);

            $this->rule([
                'company_id' => $this->companyId,
                'product_id' => $productId,
                'minimum_order_qty' => $minimum,
                'order_multiple' => $multiple,
            ]);

            $packaged = $this->policyFor($productId)->packaged(BigDecimal::of($asked));

            self::assertTrue(
                $packaged->isEqualTo(BigDecimal::of($answer)),
                "multiple {$multiple}, minimum {$minimum}, asked {$asked}: got {$packaged}",
            );

            // Never below the minimum, which the decision did not change.
            self::assertTrue($packaged->isGreaterThanOrEqualTo(BigDecimal::of($minimum)));

            // And a whole number of packs, every pair, which is what the decision bought.
            self::assertSame(
                $whole,
                $packaged->remainder(BigDecimal::of($multiple))->isZero(),
                "multiple {$multiple}, minimum {$minimum}, asked {$asked}",
            );
        }
    }

    #[Test]
    public function the_safety_factor_comes_from_a_table_of_exact_decimals(): void
    {
        $this->assertSame('1.644854', (string) ServiceLevel::factor('0.9500'));
        $this->assertSame('1.644854', (string) ServiceLevel::factor('0.95'));
        $this->assertSame('2.326348', (string) ServiceLevel::factor('0.9900'));
        $this->assertNull(ServiceLevel::factor('0.9630'));
        $this->assertFalse(ServiceLevel::knows('0.9630'));
        $this->assertSame('95%', ServiceLevel::percentage('0.9500'));
        $this->assertSame('97.5%', ServiceLevel::percentage('0.9750'));
    }

    #[Test]
    public function nothing_resolves_for_a_product_outside_the_readers_companies(): void
    {
        $this->assertSame([], $this->reader->read([], $this->context()));
    }

    /**
     * @return array<string, mixed>
     */
    private function context(): MetricContext
    {
        $user = $this->userWithEverything([$this->companyId, $this->otherCompanyId]);

        return MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId, $this->otherCompanyId]),
            DateRange::of(now()->subMonths(6)->toImmutable(), now()->toImmutable()),
            'KWD',
        );
    }

    private function policyFor(int $productId, bool $supplier = false): ReorderPolicy
    {
        $map = $supplier ? [$this->companyId => [$productId => $this->supplierId]] : [];

        return $this->reader->read([$productId], $this->context(), $map)[$this->companyId][$productId];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function rule(array $attributes): int
    {
        return DB::table('inventory_thresholds')->insertGetId(array_merge([
            'expiry_warning_days' => 30,
            'priority' => 100,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    /** A product of its own for each pair in the packaging loop, so no rule overwrites another. */
    private function productFor(int $index): int
    {
        return $this->product(46000 + $index, 'Packaged '.$index, null);
    }

    private function product(int $odooId, string $name, ?int $brandId): int
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'product_brand_id' => $brandId, 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '1.000',
            'standard_price' => '0.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;
    }
}

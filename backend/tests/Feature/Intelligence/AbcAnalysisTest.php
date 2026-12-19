<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Abc\AbcClass;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §32's ranked cumulative contribution, over a catalogue small enough to classify by hand.
 *
 * Five products, one month, one currency, one line each, so every share in this file is a
 * division a reader can check:
 *
 * | Product | Revenue | Share | Cumulative |
 * |---------|--------:|------:|-----------:|
 * | Alpha   |     600 |   60% |        60% |
 * | Bravo   |     250 |   25% |        85% |
 * | Charlie |     100 |   10% |        95% |
 * | Delta   |      40 |    4% |        99% |
 * | Echo    |      10 |    1% |       100% |
 *
 * At §32's suggested 80 / 15 / 5 that is A = {Alpha, Bravo}, B = {Charlie}, C = {Delta, Echo} —
 * and Bravo is the case the boundary rule exists for: it carries the cumulative from 60% to 85%,
 * straight past the threshold, and class A does not reach the 80% the reader asked for without it.
 */
final class AbcAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $brandId;

    private User $user;

    private SalesOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $this->brandId = ProductBrand::query()->create([
            'name' => 'Nordmed', 'name_ar' => 'نوردميد', 'slug' => 'nordmed',
            'is_active' => true, 'sort_order' => 1,
        ])->id;

        $this->order = $this->order(5001, 'SO0001');

        foreach (['Alpha' => '600', 'Bravo' => '250', 'Charlie' => '100', 'Delta' => '40', 'Echo' => '10'] as $name => $revenue) {
            $this->sell($name, $revenue);
        }

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->travelTo('2026-06-20 09:00:00');
    }

    #[Test]
    public function the_suggested_thresholds_split_the_catalogue_the_way_the_arithmetic_says(): void
    {
        $data = $this->rank()['data'];

        self::assertTrue($data['available']);
        self::assertSame(
            ['Alpha' => AbcClass::A, 'Bravo' => AbcClass::A, 'Charlie' => AbcClass::B, 'Delta' => AbcClass::C, 'Echo' => AbcClass::C],
            $this->classesByName($data),
        );
        self::assertSame(['60.0000', '25.0000', '10.0000', '4.0000', '1.0000'], array_column($data['entries'], 'share'));
        self::assertSame(['60.0000', '85.0000', '95.0000', '99.0000', '100.0000'], array_column($data['entries'], 'cumulative_share'));
        self::assertSame([1, 2, 3, 4, 5], array_column($data['entries'], 'rank'));
    }

    #[Test]
    public function the_entity_that_carries_the_cumulative_past_a_threshold_is_inside_the_class(): void
    {
        /*
         * The whole of §32's "explain boundary handling", pinned as behaviour.
         *
         * Bravo takes the cumulative from 60% to 85%. Excluding it would leave class A standing at
         * 60% against a threshold of 80 — on a catalogue of five, a long way short of the share the
         * reader asked for, and on a catalogue of two it would leave class A empty. So the
         * comparison is against the cumulative BEFORE the entity, never after it, and the realised
         * share of the class is reported so an A that came to 85% says so.
         */
        $data = $this->rank()['data'];

        self::assertSame(AbcClass::A, $this->classesByName($data)['Bravo']);
        self::assertSame('85.0000', $data['classes'][AbcClass::A]['share']);
        self::assertSame(2, $data['classes'][AbcClass::A]['count']);
        self::assertSame('80.00', $data['thresholds']['a']);
    }

    #[Test]
    public function the_thresholds_are_the_readers_to_change(): void
    {
        // §32 requires editable thresholds, and this is why: a catalogue whose top line is 60% of
        // turnover has a different first class at 50 than at 80, and neither answer is wrong.
        $data = $this->rank(['threshold_a' => 50, 'threshold_b' => 30])['data'];

        self::assertSame(
            ['Alpha' => AbcClass::A, 'Bravo' => AbcClass::B, 'Charlie' => AbcClass::C, 'Delta' => AbcClass::C, 'Echo' => AbcClass::C],
            $this->classesByName($data),
        );
        self::assertSame('20.00', $data['thresholds']['c']);
    }

    #[Test]
    public function a_run_of_equal_contributions_is_never_split(): void
    {
        /*
         * The tie §32 asks about, and the one case with no neutral answer. Five products at exactly
         * 200 each land four in A and one in B against a threshold of 80, purely because the walk
         * reached one of them last — and which one that is comes down to the alphabet. Two identical
         * products in different classes is indefensible to the person reading it and would flip the
         * day one of them is renamed, so the run takes one class for all of its members and the
         * realised share says that class came to 100%.
         */
        SalesOrderItem::query()->withoutGlobalScopes()->delete();

        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo'] as $name) {
            $this->line($this->existing($name), '200');
        }

        $data = $this->rank()['data'];

        self::assertSame([AbcClass::A], array_values(array_unique(array_column($data['entries'], 'class'))));
        self::assertSame(5, $data['classes'][AbcClass::A]['count']);
        self::assertSame('100.0000', $data['classes'][AbcClass::A]['share']);
        self::assertSame([true, true, true, true, true], array_column($data['entries'], 'tied'));
        self::assertSame(0, $data['classes'][AbcClass::B]['count']);
    }

    #[Test]
    public function a_tie_that_does_not_straddle_a_boundary_is_still_reported_as_one(): void
    {
        // Delta and Echo at 25 each are both class C either way; the flag is what lets a reader
        // checking why two identical products share a class see that they were tied rather than
        // ordered. The head of a run is tied as much as the rest of it.
        SalesOrderItem::query()->withoutGlobalScopes()->where('name', 'Delta')->delete();
        SalesOrderItem::query()->withoutGlobalScopes()->where('name', 'Echo')->delete();
        $this->line($this->existing('Delta'), '25');
        $this->line($this->existing('Echo'), '25');

        $byName = [];

        foreach ($this->rank()['data']['entries'] as $entry) {
            $byName[$entry['labels']['product']] = $entry['tied'];
        }

        self::assertSame([false, false, false, true, true], [
            $byName['Alpha'], $byName['Bravo'], $byName['Charlie'], $byName['Delta'], $byName['Echo'],
        ]);
    }

    #[Test]
    public function an_entity_that_took_value_out_is_not_filed_in_the_tail(): void
    {
        /*
         * A customer whose credit notes outran their invoices is the single row on this screen most
         * worth looking at, and class C says "barely matters" about it. It is also what would break
         * the arithmetic: with a negative in the denominator the cumulative share runs past 100 and
         * comes back down, and "the first 80% of contribution" stops meaning anything.
         *
         * So the shares stay shares of the positive contribution, the negative is reported in a
         * class of its own, and the net figure is given beside it so nobody reconciles the two and
         * finds 1,000 where the book says 950.
         */
        $this->sell('Foxtrot', '-50');

        $data = $this->rank()['data'];
        $classes = $this->classesByName($data);

        self::assertSame(AbcClass::NEGATIVE, $classes['Foxtrot']);
        self::assertSame('1000.000', $data['positive_total']['value']);
        self::assertSame('-50.000', $data['negative_total']['value']);
        self::assertSame('950.000', $data['net_total']['value']);
        // Unchanged by its arrival: the five positives still divide the same 1,000 between them.
        self::assertSame('60.0000', $data['entries'][0]['share']);
        self::assertSame(6, $data['entities']);
        self::assertSame(5, $data['ranked_entities']);
    }

    #[Test]
    public function an_entity_that_contributed_nothing_sits_outside_the_classification(): void
    {
        // Nought contributes no part of a cumulative share, so there is no place on the curve for
        // it — and reporting it as the last of class C would say something about it that the
        // ranking did not measure.
        $this->sell('Golf', '0');

        $data = $this->rank()['data'];

        self::assertSame(AbcClass::ZERO, $this->classesByName($data)['Golf']);
        self::assertNull($this->entry($data, 'Golf')['share']);
        self::assertNull($this->entry($data, 'Golf')['rank']);
        self::assertSame('1000.000', $data['positive_total']['value']);
    }

    #[Test]
    public function a_figure_that_could_not_be_measured_is_not_a_figure_of_nothing(): void
    {
        /*
         * §32's "missing costs", and §58's prohibition on reading a gap as a zero. A product Odoo
         * never priced has no recorded cost, so its gross profit is unknown — and an unknown ranked
         * last reads as a product that earns nothing, which is the opposite of what is known about
         * it.
         */
        $this->sell('Hotel', '500', cost: null);

        $data = $this->rank(['metric' => 'gross_profit'])['data'];
        $hotel = $this->entry($data, 'Hotel');

        self::assertSame(AbcClass::UNMEASURED, $hotel['class']);
        self::assertSame('unavailable', $hotel['contribution']['state']);
        self::assertSame('no_cost_basis', $hotel['contribution']['reason']);
        self::assertNull($hotel['share']);
        self::assertSame(1, $data['classes'][AbcClass::UNMEASURED]['count']);
    }

    #[Test]
    public function a_subtotal_built_from_estimated_figures_is_itself_estimated(): void
    {
        // The caveat belongs on the line most likely to be read. A ranking by gross profit where
        // some lines carry no cost is computed over the lines that do, and reporting the positive
        // total as clean would launder that out of exactly the figure every share is divided by.
        $this->sell('Hotel', '500', cost: null, product: 'Alpha');

        $data = $this->rank(['metric' => 'gross_profit'])['data'];

        self::assertSame('estimated', $data['positive_total']['state']);
        self::assertNotNull($data['positive_total']['basis']);
    }

    #[Test]
    public function a_class_subtotal_is_estimated_when_any_of_its_rows_is(): void
    {
        // Echo is in class C. Give it a line with no cost basis and its own gross profit is an
        // estimate, so the class C subtotal — which is that estimate plus Delta's clean figure —
        // is an estimate too. The caveat has to travel to the subtotal of the class that holds
        // the estimated row, and only to that class.
        $this->sell('Echo-no-cost', '5', cost: null, product: 'Echo');

        $data = $this->rank(['metric' => 'gross_profit'])['data'];

        self::assertSame('estimated', $data['classes'][AbcClass::C]['contribution']['state']);
        self::assertNotNull($data['classes'][AbcClass::C]['contribution']['basis']);
    }

    #[Test]
    public function a_clean_class_is_not_badged_from_another_classs_estimate(): void
    {
        // The mirror image, and the more damaging direction: Alpha is in class A and is the first
        // ranked row. An estimate on it must not be read over the whole list and stamped on class
        // B and class C, which hold no estimated row at all — a caveat describing a row that is
        // not in the class is as misleading as a missing one.
        $this->sell('Alpha-no-cost', '500', cost: null, product: 'Alpha');

        $data = $this->rank(['metric' => 'gross_profit'])['data'];

        self::assertSame('estimated', $data['classes'][AbcClass::A]['contribution']['state']);

        foreach ([AbcClass::B, AbcClass::C] as $clean) {
            self::assertSame('ok', $data['classes'][$clean]['contribution']['state'], "class {$clean}");
            self::assertNull($data['classes'][$clean]['contribution']['basis'] ?? null, "class {$clean}");
        }
    }

    #[Test]
    public function the_classes_are_taken_over_the_whole_set_and_not_over_the_page(): void
    {
        /*
         * The failure this ordering exists to prevent: classify a page and the first page of any
         * catalogue is class A, whatever the catalogue says. The page is taken after the
         * classification, which is the order `ComparisonEngine` takes it in and for the same
         * reason.
         */
        $data = $this->rank(['limit' => 2])['data'];

        self::assertCount(2, $data['entries']);
        self::assertSame(5, $data['entities']);
        self::assertSame(2, $data['classes'][AbcClass::A]['count']);
        self::assertSame(1, $data['classes'][AbcClass::B]['count']);
        self::assertSame(2, $data['classes'][AbcClass::C]['count']);
        self::assertSame('85.0000', $data['classes'][AbcClass::A]['share']);
    }

    #[Test]
    public function a_figure_the_engine_will_not_total_is_not_classified_either(): void
    {
        /*
         * The property this engine is built around: **it never invents a total.**
         *
         * Every honesty rule this platform has about adding figures up lives in the query engine's
         * own total — quantities in units that do not convert, amounts with no exchange rate on the
         * day, stock Odoo never valued. A ranking that summed the rows for itself would turn 500
         * kilograms and 300 bottles into 800 of nothing, and the Pareto curve drawn over it would
         * look exactly as convincing as a right one: the shares would still run to 100%, the classes
         * would still fill, and nothing on the screen would be wrong in a way a reader could see.
         *
         * So the classification is refused with the engine's own reason, which is the same reason
         * the figure itself carries everywhere else in the product.
         */
        $kilograms = $this->unit(1001, 'kg', 'reference:1001');
        $bottles = $this->unit(1002, 'Bottles', 'reference:1002');

        SalesOrderItem::query()->withoutGlobalScopes()->where('name', 'Alpha')->update(['uom_id' => $kilograms]);
        SalesOrderItem::query()->withoutGlobalScopes()->where('name', 'Bravo')->update(['uom_id' => $bottles]);

        $data = $this->rank(['metric' => 'qty_delivered'])['data'];

        self::assertFalse($data['available']);
        self::assertStringContainsString('added up', (string) $data['reason']);
        self::assertNotNull($data['reason_ar']);
        // Said of the figure, not of the ranking: the reason is the engine's own.
        self::assertStringContainsString('kg', (string) $data['reason']);
    }

    #[Test]
    public function a_distinct_count_is_refused_with_the_reason_being_its_own_class(): void
    {
        // One customer buying two products is one customer in the total and two in the rows, so the
        // parts sum past the whole and every share would be understated by an overlap nothing on
        // the screen could show.
        $response = $this->getJson($this->url(['metric' => 'customer_count']));

        $response->assertStatus(422);
        self::assertStringContainsString('distinct', $response->json('errors.metric.0'));
    }

    #[Test]
    public function a_ratio_is_refused_because_a_percentage_has_no_parts(): void
    {
        $response = $this->getJson($this->url(['metric' => 'margin_percent']));

        $response->assertStatus(422);
        self::assertStringContainsString('ratio', $response->json('errors.metric.0'));
    }

    #[Test]
    public function stock_value_is_accepted_although_it_may_not_be_added_across_dates(): void
    {
        /*
         * The reason this is not simply `Aggregation::totalsBySum()`. Inventory value is
         * semi-additive: yesterday's balance and today's are the same stock counted twice, so it
         * may not be added across time — but it adds perfectly well across products, which is the
         * only direction an ABC ranking adds in. §32 names inventory value as a classification
         * metric in its own right, and refusing it would have been a tidy rule answering the wrong
         * question. The thing that would make it wrong is a time grain, refused separately.
         */
        $response = $this->getJson($this->url(['metric' => 'inventory_value']));

        $response->assertOk();
        self::assertNotSame('invalid_query', $response->json('error'));
    }

    #[Test]
    public function a_time_grain_is_a_different_question_and_is_refused_as_one(): void
    {
        $response = $this->getJson($this->url(['grain' => 'month']));

        $response->assertStatus(422);
    }

    #[Test]
    public function nothing_positive_leaves_nothing_for_the_classes_to_divide(): void
    {
        // §32 forbids forcing an invalid classification, and this is the case where there is
        // genuinely nothing to classify rather than a figure that cannot be classified.
        SalesOrderItem::query()->withoutGlobalScopes()->delete();
        $this->sell('India', '-10');

        $data = $this->rank()['data'];

        self::assertFalse($data['available']);
        self::assertStringContainsString('positively', (string) $data['reason']);
        self::assertNotNull($data['reason_ar']);
        self::assertSame(1, $data['entities']);
    }

    #[Test]
    public function the_ranking_sees_only_the_companies_the_reader_may_see(): void
    {
        $second = Company::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 99,
            'name' => 'Second Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 2,
        ]);

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 5099,
            'company_id' => $second->id,
            'name' => 'SO0099',
            'partner_odoo_id' => 400,
            'commercial_partner_odoo_id' => 400,
            'partner_name' => 'Other',
            'date_order' => '2026-06-10 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'salesperson_odoo_id' => 7, 'salesperson_name' => 'Noura',
            'synced_at' => now(),
        ]);

        $product = $this->product('Juliett');
        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 99001,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $second->id,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => $this->brandId,
            'name' => 'Juliett',
            'product_uom_qty' => '1', 'qty_delivered' => '1', 'qty_invoiced' => '1',
            'price_unit' => '9000', 'discount' => '0',
            'price_subtotal' => '9000', 'price_tax' => '0', 'price_total' => '9000',
            'purchase_price' => '0.000', 'currency_code' => 'KWD', 'sequence' => 10,
            'order_date' => $order->date_order, 'synced_at' => now(),
        ]);

        // 9,000 would be class A on its own and would push every one of the five into C. It is not
        // in this reader's scope, so it is not in this reader's denominator either.
        $data = $this->rank()['data'];

        self::assertArrayNotHasKey('Juliett', $this->classesByName($data));
        self::assertSame('1000.000', $data['positive_total']['value']);
    }

    #[Test]
    public function a_reader_without_the_figures_permission_is_refused_the_ranking_of_it(): void
    {
        $this->actingAs($this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW],
            [$this->companyId],
        ));

        $this->getJson($this->url(['metric' => 'gross_profit']))->assertStatus(403);
    }

    #[Test]
    public function the_options_offer_only_what_the_ranking_will_accept(): void
    {
        // An interface that offers a figure the server refuses tells the reader one thing and the
        // server another, so the list is read from the same aggregation classes the engine checks.
        $data = $this->getJson('/api/v1/analytics/abc/options')->assertOk()->json('data');

        $ids = array_column($data['metrics'], 'id');

        self::assertContains('revenue', $ids);
        self::assertContains('inventory_value', $ids);
        self::assertNotContains('customer_count', $ids);
        self::assertNotContains('margin_percent', $ids);
        self::assertSame(['product', 'brand', 'category', 'customer', 'supplier', 'company'], array_column($data['entities'], 'id'));
        self::assertSame('80.00', $data['default_thresholds']['a']);
    }

    #[Test]
    public function impossible_thresholds_are_refused_rather_than_clamped(): void
    {
        $this->getJson($this->url(['threshold_a' => 0]))->assertStatus(422);
        $this->getJson($this->url(['threshold_a' => 70, 'threshold_b' => 40]))->assertStatus(422);
    }

    #[Test]
    public function every_class_carries_a_sentence_in_both_languages(): void
    {
        foreach (AbcClass::all() as $class) {
            self::assertNotSame('', AbcClass::label($class)['ar'], $class);
            self::assertNotSame('', AbcClass::describe($class)['en'], $class);
            self::assertNotSame('', AbcClass::describe($class)['ar'], $class);
        }
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────

    /** @param array<string, mixed> $overrides */
    private function url(array $overrides = []): string
    {
        return '/api/v1/analytics/abc?'.http_build_query([
            'metric' => 'revenue',
            'dimension' => 'product',
            'range' => 'custom',
            'start' => '2026-06-01',
            'end' => '2026-06-30',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function rank(array $overrides = []): array
    {
        return $this->getJson($this->url($overrides))->assertOk()->json();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function classesByName(array $data): array
    {
        $classes = [];

        foreach ($data['entries'] as $entry) {
            $classes[$entry['labels']['product']] = $entry['class'];
        }

        return $classes;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function entry(array $data, string $name): array
    {
        foreach ($data['entries'] as $entry) {
            if ($entry['labels']['product'] === $name) {
                return $entry;
            }
        }

        self::fail("No entry for {$name}.");
    }

    /** A unit of measure in a convertible group of its own, so two of them do not mix. */
    private function unit(int $odooId, string $name, string $group): int
    {
        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'category_odoo_id' => $odooId,
            'category_name' => $name,
            'factor' => '1',
            'factor_inv' => '1',
            'rounding' => '0.01',
            'uom_type' => 'reference',
            'reference_name' => $name,
            'unit_group' => $group,
            'active' => true,
            'synced_at' => now(),
        ])->id;
    }

    private function order(int $odooId, string $name): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'partner_odoo_id' => 300,
            'commercial_partner_odoo_id' => 300,
            'partner_name' => 'Al Salam Clinic',
            'date_order' => '2026-06-10 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'salesperson_odoo_id' => 7, 'salesperson_name' => 'Noura',
            'synced_at' => now(),
        ]);
    }

    private function product(string $name): Product
    {
        static $odooId = 900;

        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'company_id' => null,
            'name' => $name,
            'default_code' => 'SKU-'.$name,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'product_brand_id' => $this->brandId,
            'list_price' => '5.000',
            'standard_price' => '3.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    /** Create a product and sell it once, for the given net revenue. */
    private function sell(string $name, string $revenue, ?string $cost = '0.000', ?string $product = null): void
    {
        $this->line(
            $product === null ? $this->product($name) : $this->existing($product),
            $revenue,
            $cost,
            $name,
        );
    }

    private function existing(string $name): Product
    {
        return Product::query()->withoutGlobalScopes()->where('name', $name)->firstOrFail();
    }

    private function line(Product $product, string $revenue, ?string $cost = '0.000', ?string $label = null): SalesOrderItem
    {
        static $odooId = 80000;

        return SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'sales_order_id' => $this->order->id,
            'order_odoo_id' => $this->order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => $product->product_brand_id,
            'name' => $label ?? $product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
            'price_unit' => $revenue,
            'discount' => '0',
            'price_subtotal' => $revenue,
            'price_tax' => '0',
            'price_total' => $revenue,
            'purchase_price' => $cost,
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $this->order->date_order,
            'synced_at' => now(),
        ]);
    }
}

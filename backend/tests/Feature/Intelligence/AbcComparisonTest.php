<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Intelligence\Abc\AbcClass;
use App\Domain\Intelligence\Abc\AbcMovement;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §32's comparison between periods: what moved, and what a movement is a movement of.
 *
 * Two months of the same five products. May's ranking and June's are each taken against their own
 * contribution, so the letters say where an entity stood among its contemporaries rather than how
 * big it was:
 *
 * | Product | May | Class | June | Class | Movement |
 * |---------|----:|-------|-----:|-------|----------|
 * | Alpha   | 600 | A     |   50 | B     | declined |
 * | Bravo   | 250 | A     |  600 | A     | unchanged |
 * | Charlie | 100 | B     |  100 | A     | improved |
 * | Delta   |  50 | C     |    0 | zero  | left |
 * | Echo    |   0 | zero  |   50 | B     | entered |
 *
 * May's 1,000 and June's 800 each divide into their own hundred per cent, which is what makes
 * Charlie's row possible: it sold exactly 100 in both months and moved from B to A, because what
 * changed was the catalogue around it. That is the point of a class, and it is also the reason the
 * share travels beside the letter — Bravo went from a quarter of May to three quarters of June
 * without changing class, since both months put it in the first 80%.
 */
final class AbcComparisonTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $brandId;

    private User $user;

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

        $may = $this->order(6001, 'SO0001', '2026-05-10');
        $june = $this->order(6002, 'SO0002', '2026-06-10');

        foreach (['Alpha' => ['600', '50'], 'Bravo' => ['250', '600'], 'Charlie' => ['100', '100'], 'Delta' => ['50', '0'], 'Echo' => ['0', '50']] as $name => [$before, $now]) {
            $product = $this->product($name);
            $this->line($may, $product, $before);
            $this->line($june, $product, $now);
        }

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->travelTo('2026-06-20 09:00:00');
    }

    #[Test]
    public function each_period_is_classified_against_its_own_contribution(): void
    {
        /*
         * The decision this comparison turns on. Measuring June's entities against May's total
         * would report every one of them as having declined in a quieter month and as having
         * improved in a busier one — a statement about the month, not about the entity, and a
         * screen full of red in a month where nothing changed about the standing of anything.
         *
         * May's 1,000 and June's 800 each divide into their own hundred per cent.
         */
        $data = $this->compare()['data'];

        self::assertSame('1000.000', $data['comparison']['positive_total']['value']);
        self::assertSame('800.000', $data['current']['positive_total']['value']);

        // Charlie sold exactly 100 in both months and moved from B to A. Nothing about Charlie
        // changed; the catalogue around it did, and that is what a class is a statement about.
        $charlie = $this->movement('Charlie');
        self::assertSame('100.000', $charlie['contribution_before']['value']);
        self::assertSame('100.000', $charlie['contribution']['value']);
        self::assertSame(AbcMovement::IMPROVED, $charlie['movement']);
    }

    #[Test]
    public function the_product_that_stopped_being_the_main_line_says_so_in_letters(): void
    {
        // Alpha: 60% of May, 6.25% of June. A to B.
        $alpha = $this->movement('Alpha');

        self::assertSame(AbcClass::A, $alpha['class_before']);
        self::assertSame(AbcClass::B, $alpha['class']);
        self::assertSame(AbcMovement::DECLINED, $alpha['movement']);
        self::assertSame('600.000', $alpha['contribution_before']['value']);
        self::assertSame('50.000', $alpha['contribution']['value']);
    }

    #[Test]
    public function a_class_says_standing_and_the_share_says_size(): void
    {
        // Bravo was class A in both months, which is the honest answer and not the interesting one:
        // it was 25% of May behind Alpha and is 75% of June in front of it. Both months put it in
        // the first 80%, so the letter is right and says nothing — which is why both shares travel
        // beside the letters rather than the letters alone.
        $bravo = $this->movement('Bravo');

        self::assertSame(AbcMovement::UNCHANGED, $bravo['movement']);
        self::assertSame(AbcClass::A, $bravo['class_before']);
        self::assertSame(AbcClass::A, $bravo['class']);
        self::assertSame('25.0000', $bravo['share_before']);
        self::assertSame('75.0000', $bravo['share']);
    }

    #[Test]
    public function an_entity_that_sold_nothing_this_period_is_reported_as_having_left(): void
    {
        // Delta was class C in May and is dormant in June. Dropping it from the pairing is exactly
        // what a join of the two pages would do, and it is the row worth reading.
        $delta = $this->movement('Delta');

        self::assertSame(AbcClass::C, $delta['class_before']);
        self::assertSame(AbcClass::ZERO, $delta['class']);
        self::assertSame(AbcMovement::LEFT, $delta['movement']);
        self::assertNull($delta['share']);
    }

    #[Test]
    public function an_entity_with_no_row_at_all_this_period_is_still_a_row(): void
    {
        /*
         * The case the leftover walk exists for, and the one the first draft of this file did not
         * actually test — a surviving mutation said so. Delta above sold nothing in June, but it
         * has a June line recording that nothing, so the engine returns a row for it and it comes
         * through the current period's own list. A product that simply has no June line produces no
         * June row at all, and only the walk over what is left of the earlier period keeps it.
         *
         * Dropping it is exactly what a join of the two answers would do, and it is the row most
         * worth reading: a product that sold last quarter and has not been sold since does not
         * announce itself anywhere else on this screen.
         */
        $golf = $this->product('Golf');
        $this->line($this->existingOrder(6001), $golf, '200');

        $row = $this->movement('Golf');

        self::assertSame(AbcMovement::LEFT, $row['movement']);
        self::assertNull($row['class']);
        self::assertNull($row['contribution']);
        self::assertSame('200.000', $row['contribution_before']['value']);
        // Last, because it has no standing in this period to be ordered by.
        self::assertSame('Golf', (string) $this->compare()['data']['movements'][5]['labels']['product']);
    }

    #[Test]
    public function an_entity_classified_only_now_is_reported_as_having_entered(): void
    {
        $echo = $this->movement('Echo');

        self::assertSame(AbcClass::ZERO, $echo['class_before']);
        self::assertSame(AbcMovement::ENTERED, $echo['movement']);
        self::assertTrue(AbcClass::isRanked((string) $echo['class']));
    }

    #[Test]
    public function an_entity_outside_the_letters_in_both_periods_reports_no_letter_movement(): void
    {
        /*
         * A product dormant in May and negative in June has moved, and not between classes a
         * threshold put it in. Calling that a decline would invite a reader to look for a fall in
         * contribution that the letters never measured, so the movement is null and both classes
         * are reported as they are — the letters answer what the letters can answer.
         */
        $product = $this->product('Foxtrot');
        $this->line($this->existingOrder(6001), $product, '0');
        $this->line($this->existingOrder(6002), $product, '-25');

        $foxtrot = $this->movement('Foxtrot');

        self::assertSame(AbcClass::ZERO, $foxtrot['class_before']);
        self::assertSame(AbcClass::NEGATIVE, $foxtrot['class']);
        self::assertNull($foxtrot['movement']);
        self::assertNull($foxtrot['movement_label']);
    }

    #[Test]
    public function the_pairing_covers_every_entity_in_either_period(): void
    {
        // Five products, all five in both months' answers, and the count is of the pairing rather
        // than of either side: an entity in one period only is a row, not a gap.
        $data = $this->compare()['data'];

        self::assertSame(5, $data['paired']);
        self::assertCount(5, $data['movements']);
    }

    #[Test]
    public function the_movements_are_ordered_by_this_periods_standing(): void
    {
        $names = array_map(
            static fn (array $row): string => (string) $row['labels']['product'],
            $this->compare()['data']['movements'],
        );

        // Bravo 600, Charlie 100, then Alpha and Echo tied at 50 and broken on the label, then
        // Delta, which sold nothing in June and so has no rank to be ordered by.
        self::assertSame(['Bravo', 'Charlie', 'Alpha', 'Echo', 'Delta'], $names);
    }

    #[Test]
    public function a_balance_has_no_second_period_and_the_comparison_says_so(): void
    {
        /*
         * The same refusal `ComparisonEngine` makes, and it matters more in a ranking than in a
         * figure. A snapshot source takes no date filter, so the second period reads today's rows
         * again — every entity would report `unchanged`, which is precisely what a reader checking
         * for movement is looking to be told.
         */
        $response = $this->getJson($this->url(['metric' => 'inventory_value', 'compare' => 'previous_period']));

        $response->assertStatus(422);
        self::assertStringContainsString('read twice', (string) $response->json('errors.compare.0'));
    }

    #[Test]
    public function a_comparison_still_refuses_what_a_single_ranking_refuses(): void
    {
        $this->getJson($this->url(['metric' => 'margin_percent', 'compare' => 'previous_period']))->assertStatus(422);
        $this->getJson($this->url(['grain' => 'month', 'compare' => 'previous_period']))->assertStatus(422);
    }

    #[Test]
    public function every_movement_carries_a_label_in_both_languages(): void
    {
        foreach (AbcMovement::all() as $movement) {
            self::assertNotSame('', AbcMovement::label($movement)['en'], $movement);
            self::assertNotSame('', AbcMovement::label($movement)['ar'], $movement);
            self::assertNotSame($movement, AbcMovement::label($movement)['ar'], $movement);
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
            'compare' => 'previous_period',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function compare(array $overrides = []): array
    {
        return $this->getJson($this->url($overrides))->assertOk()->json();
    }

    /** @return array<string, mixed> */
    private function movement(string $name): array
    {
        foreach ($this->compare()['data']['movements'] as $row) {
            if ($row['labels']['product'] === $name) {
                return $row;
            }
        }

        self::fail("No movement row for {$name}.");
    }

    private function order(int $odooId, string $name, string $date): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'partner_odoo_id' => 300,
            'commercial_partner_odoo_id' => 300,
            'partner_name' => 'Al Salam Clinic',
            'date_order' => $date.' 09:00:00',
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

    private function existingOrder(int $odooId): SalesOrder
    {
        return SalesOrder::query()->withoutGlobalScopes()->where('odoo_id', $odooId)->firstOrFail();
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

    private function line(SalesOrder $order, Product $product, string $revenue): SalesOrderItem
    {
        static $odooId = 80000;

        return SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => $product->product_brand_id,
            'name' => $product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
            'price_unit' => $revenue,
            'discount' => '0',
            'price_subtotal' => $revenue,
            'price_tax' => '0',
            'price_total' => $revenue,
            'purchase_price' => '0.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Models\Product;
use App\Models\SyncCheckpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SaysWhatWasRead;
use Tests\TestCase;

/**
 * V3 §33 — *"Flag stock-out periods where they may suppress observed sales."*
 *
 * The shelf is reconstructed by walking today's balance back through every movement, because
 * Odoo stores what is on the shelf now and not what was on it then. The fixture is built around
 * one known path, written out in `movements()` below, so every figure here is a figure that can
 * be checked by hand rather than one the engine agreed with itself about.
 */
final class StockoutScanTest extends TestCase
{
    use RefreshDatabase;
    use SaysWhatWasRead;

    private int $companyId;

    private int $connectionId;

    private int $productId;

    private int $otherCompanyId;

    /**
     * The path the shelf takes, and the only arithmetic in this file.
     *
     * Opening on 1 January is not stored anywhere: it is today's 120 less the +70 these movements
     * net to, which is 50. From there —
     *
     * | From | Balance | At nought |
     * |---|---|---|
     * | 1 Jan | 50 | — |
     * | 20 Jan | 0 | 20–31 Jan, 12 days |
     * | 15 Feb | 80 | 1–15 Feb, 15 days (the 15th began at nought) |
     * | 10 Mar | 0 | 10–31 Mar, 22 days |
     * | 1 Apr | 120 | 1 Apr, 1 day |
     *
     * Fifty days at nought across four of the six months, and May and June clean.
     *
     * @return list<array{date: string, quantity: string, src: ?string, dst: ?string}>
     */
    private static function movements(): array
    {
        return [
            ['date' => '2026-01-20 09:00:00', 'quantity' => '50', 'src' => 'internal', 'dst' => 'customer'],
            ['date' => '2026-02-15 09:00:00', 'quantity' => '80', 'src' => 'supplier', 'dst' => 'internal'],
            ['date' => '2026-03-10 09:00:00', 'quantity' => '80', 'src' => 'internal', 'dst' => 'customer'],
            ['date' => '2026-04-01 09:00:00', 'quantity' => '120', 'src' => 'supplier', 'dst' => 'internal'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-01 09:00:00');

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->productId = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 701, 'company_id' => null,
            'name' => 'Insulin pen', 'default_code' => 'INS-1', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '12.000',
            'standard_price' => '7.000', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;

        // What the mirror says is on the shelf today, which is where the walk starts from.
        $this->balance('120');

        foreach (self::movements() as $index => $movement) {
            $this->movement($index, $movement);
        }

        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'stock.move',
            'step_key' => 'stock_moves',
            'last_success_at' => now(),
            'last_attempt_at' => now(),
            'consecutive_failures' => 0,
            'backfill_complete' => true,
            'backfill_oldest_date' => '2025-01-01',
        ]);
    }

    #[Test]
    public function the_months_the_shelf_was_empty_are_named_with_the_days_they_were_empty_for(): void
    {
        $scan = $this->ask()->assertOk()->json('data.stockouts');

        self::assertTrue($scan['scanned']);
        self::assertSame(4, $scan['buckets_flagged']);
        self::assertSame(50, $scan['days_at_nought']);

        self::assertSame([
            ['2026-01-01 00:00:00', 12, 31],
            ['2026-02-01 00:00:00', 15, 28],
            ['2026-03-01 00:00:00', 22, 31],
            ['2026-04-01 00:00:00', 1, 30],
        ], array_map(
            static fn (array $bucket): array => [
                $bucket['bucket'], $bucket['days_at_nought'], $bucket['days_in_bucket'],
            ],
            $scan['buckets'],
        ));
    }

    #[Test]
    public function the_opening_balance_is_derived_and_the_closing_one_is_measured(): void
    {
        /*
         * The identity the whole scan rests on. 120 is a figure in `inventory_balances`; 50 is
         * nowhere in the database, and is 120 less the +70 the movements net to. If the mirror
         * were missing the February receipt the opening would come out at 130 and the January
         * stock-out would disappear, which is why the backfill is checked before the walk starts.
         */
        $scan = $this->ask()->assertOk()->json('data.stockouts');

        self::assertSame('50.000', $scan['opening']);
        self::assertSame('120.000', $scan['closing']);
        self::assertFalse($scan['went_negative']);

        // Null, and correctly: Odoo leaves `product_uom_id` unset on plenty of ordinary moves,
        // which the mapper records honestly as an unknown unit. Those are read as the product's
        // own unit, which is what Odoo means by an unset one. The converting case is below.
        self::assertNull($scan['unit']);
    }

    #[Test]
    public function a_clean_history_says_so_rather_than_saying_nothing(): void
    {
        /*
         * An empty list of flagged buckets and an unmade scan look identical to a reader, and they
         * are opposite statements about the projection. The receipt moves to the day before the
         * first delivery, so the shelf never empties.
         */
        DB::table('inventory_movements')->where('odoo_id', 8002)->update(['date' => '2026-01-19 09:00:00']);
        DB::table('inventory_movements')->where('odoo_id', 8004)->update(['date' => '2026-03-09 09:00:00']);

        $scan = $this->ask()->assertOk()->json('data.stockouts');

        self::assertTrue($scan['scanned']);
        self::assertSame(0, $scan['buckets_flagged']);
        self::assertSame([], $scan['buckets']);
        self::assertStringContainsString('Stock was on hand throughout', $scan['basis']);
        self::assertStringContainsString('walking every goods movement back', $scan['basis']);
        self::assertNotSame('', $scan['basis_ar']);
    }

    #[Test]
    public function the_flag_says_the_history_is_a_floor_and_does_not_change_a_figure(): void
    {
        // §58 forbids a fabricated figure, and an adjusted history is one: unconstrained demand
        // during a stock-out is not knowable from the sales that did not happen. The scan names
        // the buckets and leaves every measured figure exactly as it was.
        $flagged = $this->ask()->assertOk();

        self::assertStringContainsString('is a floor there', $flagged->json('data.stockouts.basis'));
        self::assertStringContainsString('what could be sold', $flagged->json('data.stockouts.basis'));

        // Every movement away, so nothing is flagged, and the measured answer is compared with
        // itself across the two runs. If the scan were adjusting a figure anywhere, these would
        // differ.
        DB::table('inventory_movements')->delete();

        $clean = $this->ask()->assertOk();

        self::assertSame(0, $clean->json('data.stockouts.buckets_flagged'));
        self::assertSame($clean->json('data.history'), $flagged->json('data.history'));
        self::assertSame(
            $clean->json('data.projection.points'),
            $flagged->json('data.projection.points'),
        );
    }

    #[Test]
    public function an_internal_transfer_between_a_companys_own_shelves_changes_nothing(): void
    {
        /*
         * Odoo has no direction column: a move is a pair of locations. A transfer from one
         * internal location to another is the same goods on a different shelf, and reading it as
         * an outbound — which a mapper looking only at `location_usage` would — would invent a
         * stock-out on the day a warehouse reorganised.
         */
        $this->movement(90, [
            'date' => '2026-05-10 09:00:00', 'quantity' => '120',
            'src' => 'internal', 'dst' => 'internal',
        ]);

        $scan = $this->ask()->assertOk()->json('data.stockouts');

        self::assertSame('50.000', $scan['opening']);
        self::assertSame(4, $scan['buckets_flagged']);
        self::assertSame(50, $scan['days_at_nought']);
    }

    #[Test]
    public function a_planned_movement_is_not_a_movement(): void
    {
        // A delivery in any state but done is an intention. Counting one would report a stock-out
        // that has not happened and may never: the order can be cancelled.
        $this->movement(91, [
            'date' => '2026-05-10 09:00:00', 'quantity' => '120',
            'src' => 'internal', 'dst' => 'customer',
        ], state: 'assigned');

        $scan = $this->ask()->assertOk()->json('data.stockouts');

        self::assertSame('50.000', $scan['opening']);
        self::assertSame(4, $scan['buckets_flagged']);
    }

    #[Test]
    public function a_question_that_is_not_about_one_product_is_not_answered_with_a_guess(): void
    {
        $unfiltered = $this->ask(['filters' => null])->assertOk()->json('data.stockouts');

        self::assertFalse($unfiltered['scanned']);
        self::assertSame([], $unfiltered['buckets']);
        self::assertStringContainsString('fact about one product\'s shelf', $unfiltered['reason']);
        self::assertNotSame('', $unfiltered['reason_ar']);

        $second = Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 702, 'company_id' => null,
            'name' => 'Syringe', 'default_code' => 'SYR-1', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '1.000',
            'standard_price' => '0.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ]);

        $two = $this->ask(['filters' => ['product' => [$this->productId, $second->id]]])
            ->assertOk()->json('data.stockouts');

        self::assertFalse($two['scanned']);
        self::assertStringContainsString('covers 2 products', $two['reason']);
    }

    #[Test]
    public function a_backfill_that_does_not_reach_the_window_refuses_the_walk(): void
    {
        /*
         * The identity holds over a complete run of movements and nowhere else. A backfill that
         * has reached March cannot say what was on the shelf in January: the walk would treat
         * every January movement as though it had not happened, and a missing receipt subtracts
         * from the past — which invents a stock-out rather than hiding one.
         */
        SyncCheckpoint::query()->where('step_key', 'stock_moves')->update([
            'backfill_complete' => false,
            'backfill_oldest_date' => '2026-03-01',
        ]);

        $scan = $this->ask()->assertOk()->json('data.stockouts');

        self::assertFalse($scan['scanned']);
        self::assertStringContainsString('imported back to 1 March 2026', $scan['reason']);
        self::assertStringContainsString('begins on 1 January 2026', $scan['reason']);
        self::assertNotSame('', $scan['reason_ar']);
    }

    #[Test]
    public function a_reader_without_the_inventory_permission_gets_the_projection_and_not_the_shelf(): void
    {
        // The forecast is of revenue, which a sales reader may see. What the shelf held is a
        // second question about a second permission, and answering it as a side effect of a sales
        // question is exactly the aggregates route §27 names.
        $this->wasRead($this->connectionId, 'sales_orders', 'sales_order_lines');
        Sanctum::actingAs($this->userWith(
            array_values(array_diff(array_keys(Permissions::catalogue()), [Permissions::INVENTORY_VIEW])),
            [$this->companyId],
        ));

        $response = $this->getJson($this->url())->assertOk();

        self::assertTrue($response->json('data.projection.available'));

        $scan = $response->json('data.stockouts');

        self::assertFalse($scan['scanned']);
        self::assertStringContainsString('does not hold the inventory permission', $scan['reason']);
        self::assertStringContainsString('projection is unaffected', $scan['reason']);
    }

    #[Test]
    public function another_companys_stock_is_not_this_companys_shelf(): void
    {
        /*
         * Both halves of the walk read their tables directly — queries written by hand rather
         * than ones the engine scoped — so the company clause on each is a thing that could be
         * forgotten with nothing else noticing. A balance of 5,000 and a receipt of 1,000 filed
         * against a company the reader does not hold would between them lift the opening balance
         * out of all recognition and erase every stock-out in the history.
         */
        $this->balance('5000', odooId: 5002, companyId: $this->otherCompanyId);
        $this->movement(92, [
            'date' => '2026-02-01 09:00:00', 'quantity' => '1000',
            'src' => 'supplier', 'dst' => 'internal',
        ], companyId: $this->otherCompanyId);

        $scan = $this->ask()->assertOk()->json('data.stockouts');

        self::assertSame('50.000', $scan['opening']);
        self::assertSame('120.000', $scan['closing']);
        self::assertSame(4, $scan['buckets_flagged']);
        self::assertSame(50, $scan['days_at_nought']);
    }

    #[Test]
    public function stock_sitting_in_a_customer_location_is_not_on_the_shelf(): void
    {
        /*
         * A quant in a customer or supplier location is Odoo's record of goods that have left or
         * have not yet arrived. Counting one as stock would add every delivery back to the shelf
         * it left — the balance would be the shelf plus everything ever sold off it, and no
         * product would ever read as out of stock again.
         */
        $this->balance('400', odooId: 5003, usage: 'customer');
        $this->balance('300', odooId: 5004, usage: 'supplier');

        $scan = $this->ask()->assertOk()->json('data.stockouts');

        self::assertSame('120.000', $scan['closing']);
        self::assertSame('50.000', $scan['opening']);
        self::assertSame(4, $scan['buckets_flagged']);
    }

    #[Test]
    public function the_walk_runs_to_today_and_the_buckets_reported_stop_at_the_window(): void
    {
        /*
         * The two ends are different on purpose. The opening balance is today's less everything
         * that moved since, so the walk has to reach today whatever the window says; the buckets
         * attached to the projection have to be the history's, or a forecast of January to March
         * comes back carrying a note about April.
         *
         * Asked to the end of March, the April stock-out of the main path is walked through — it
         * has to be, or the opening would be wrong — and not reported.
         */
        $scan = $this->ask(['end' => '2026-03-31'])->assertOk()->json('data.stockouts');

        self::assertSame('50.000', $scan['opening']);
        self::assertSame(3, $scan['buckets_flagged']);
        self::assertSame(49, $scan['days_at_nought']);
        self::assertSame(
            ['2026-01-01 00:00:00', '2026-02-01 00:00:00', '2026-03-01 00:00:00'],
            array_column($scan['buckets'], 'bucket'),
        );
    }

    #[Test]
    public function a_movement_written_in_dozens_is_walked_in_pieces(): void
    {
        /*
         * Odoo keeps the unit on the move, not only on the product, so the same insulin pen can
         * be received in Boxes and delivered in Units. The quant the walk starts from is counted
         * in the product's own unit, so a box read as a piece would put the opening balance out by
         * the factor and quietly erase or invent a stock-out.
         */
        $units = $this->units();

        // The April receipt rewritten as 10 boxes of 12, which is the same 120 pieces.
        DB::table('inventory_movements')->where('odoo_id', 8004)
            ->update(['quantity' => '10', 'uom_id' => $units['boxes'], 'uom_odoo_id' => 2]);

        $scan = $this->ask()->assertOk()->json('data.stockouts');

        self::assertTrue($scan['scanned']);
        self::assertSame('50.000', $scan['opening']);
        self::assertSame(4, $scan['buckets_flagged']);
        self::assertSame(50, $scan['days_at_nought']);
        self::assertSame('Units', $scan['unit']);
    }

    #[Test]
    public function quantities_in_units_that_do_not_convert_refuse_the_walk(): void
    {
        /*
         * Kilograms and pieces are not a ratio of each other, and Odoo will happily hold moves of
         * both against one product. Adding them would make the opening balance a number in no
         * unit at all, and the stock-outs read off it would be arbitrary — the one failure here
         * that produces a confident, plausible, meaningless answer.
         */
        $units = $this->units();

        DB::table('inventory_movements')->where('odoo_id', 8004)
            ->update(['uom_id' => $units['kilograms'], 'uom_odoo_id' => 3]);
        DB::table('inventory_movements')->where('odoo_id', 8001)
            ->update(['uom_id' => $units['units'], 'uom_odoo_id' => 1]);

        $scan = $this->ask()->assertOk()->json('data.stockouts');

        self::assertFalse($scan['scanned']);
        self::assertStringContainsString('units that do not convert', $scan['reason']);
        self::assertStringContainsString('quantities that do not add', $scan['reason']);
        self::assertNotSame('', $scan['reason_ar']);
    }

    // ── Fixture ────────────────────────────────────────────────────────────────────────

    /**
     * Pieces and boxes in one category, kilograms in another.
     *
     * The ids are returned rather than assumed. `RefreshDatabase` rolls each test back in a
     * transaction and the sequence is not rolled back with it, so the second test in this class
     * to call this gets 4, 5 and 6 — which is how the two-category case came to pass alone and
     * fail in the suite, pointing at unconvertible rows that were not there.
     *
     * @return array{units: int, boxes: int, kilograms: int}
     */
    private function units(): array
    {
        DB::table('units_of_measure')->insert([
            [
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => 1, 'name' => 'Units',
                'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units',
                'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => 2, 'name' => 'Boxes',
                'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units',
                'factor' => '0.0833333333', 'factor_inv' => '12', 'synced_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => 3, 'name' => 'kg',
                'category_odoo_id' => 2, 'unit_group' => 'category:2', 'reference_name' => 'kg',
                'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $ids = DB::table('units_of_measure')
            ->where('odoo_connection_id', $this->connectionId)
            ->orderBy('odoo_id')
            ->pluck('id', 'odoo_id');

        return [
            'units' => (int) $ids[1],
            'boxes' => (int) $ids[2],
            'kilograms' => (int) $ids[3],
        ];
    }

    private function balance(
        string $quantity,
        int $odooId = 5001,
        ?int $companyId = null,
        string $usage = 'internal',
    ): void {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId, 'product_id' => $this->productId,
            'product_odoo_id' => 701, 'location_odoo_id' => 8, 'location_usage' => $usage,
            'quantity' => $quantity, 'reserved_quantity' => '0', 'available_quantity' => $quantity,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array{date: string, quantity: string, src: ?string, dst: ?string} $movement */
    private function movement(
        int $index,
        array $movement,
        string $state = 'done',
        ?int $companyId = null,
    ): void {
        DB::table('inventory_movements')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 8001 + $index,
            'company_id' => $companyId ?? $this->companyId,
            'product_id' => $this->productId, 'product_odoo_id' => 701,
            'date' => $movement['date'], 'state' => $state,
            'quantity' => $movement['quantity'], 'product_uom_qty' => $movement['quantity'],
            'location_usage' => $movement['src'], 'location_dest_usage' => $movement['dst'],
            'location_odoo_id' => 8, 'location_dest_odoo_id' => 9,
            'is_return' => false, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $extra */
    private function url(array $extra = []): string
    {
        return '/api/v1/analytics/forecast?'.http_build_query(array_filter([
            'metric' => 'revenue',
            'grain' => 'month',
            'horizon' => 3,
            'range' => 'custom',
            'start' => '2026-01-01',
            'end' => '2026-06-30',
            'filters' => ['product' => [$this->productId]],
            ...$extra,
        ], static fn (mixed $value): bool => $value !== null));
    }

    /** @param array<string, mixed> $extra */
    private function ask(array $extra = []): TestResponse
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        return $this->getJson($this->url($extra));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Abc\AbcEngine;
use App\Domain\Intelligence\Abc\AbcThresholds;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\Forecast\StockoutScanner;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Models\User;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TradesInUnits;
use Tests\TestCase;

/**
 * A product is spoken of in its own unit, whatever unit it was sold, bought or kept in.
 *
 * Twenty-four months of 300 pieces, fifty on the shelf on 15 July 2026, a supplier who takes ten days,
 * and twelve pieces to the dozen as the source has it. Where two units do not convert there is no figure.
 */
final class OneUnitPerProductTest extends TestCase
{
    use RefreshDatabase, TradesInUnits;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [$connection, $company] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $company->id;
        $this->productId = $this->product(601, 'Amoxicillin 500mg');

        $this->balance('50');
        $this->flatMonths(24, '300');
        $this->completedPurchase(4001, '2026-04-01', '2026-04-11');
        $this->completedPurchase(4002, '2026-05-01', '2026-05-11');
    }

    #[Test]
    public function demand_sold_by_the_dozen_is_set_against_a_shelf_counted_in_pieces(): void
    {
        [$pieces, $dozens] = $this->unitsOf();
        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $pieces]);
        // 25 dozen a month are the 300 pieces a month the shelf is counted in.
        DB::table('sales_order_items')->update(['uom_id' => $dozens, 'product_uom_qty' => '25', 'qty_delivered' => '25', 'qty_invoiced' => '25']);

        $result = $this->recommend();

        self::assertSame('Units', $result->position->unit);
        self::assertSame('97', (string) $result->demandOverCover->toScale(0, RoundingMode::HalfUp), 'Ten days of demand, in pieces.');
    }

    #[Test]
    public function a_history_of_pieces_and_then_dozens_is_one_history(): void
    {
        [$pieces, $dozens] = $this->unitsOf();
        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $pieces]);
        DB::table('sales_order_items')->update(['uom_id' => $pieces]);
        DB::table('sales_order_items')->where('order_date', '>=', '2026-01-01')
            ->update(['uom_id' => $dozens, 'product_uom_qty' => '25', 'qty_delivered' => '25', 'qty_invoiced' => '25']);

        self::assertSame('97', (string) $this->recommend()->demandOverCover->toScale(0, RoundingMode::HalfUp));
    }

    #[Test]
    public function what_the_order_costs_is_reckoned_in_the_unit_that_was_bought(): void
    {
        [$pieces, $dozens] = $this->unitsOf();
        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $pieces]);
        DB::table('sales_order_items')->update(['uom_id' => $pieces]);
        // 18.000 a dozen is 1.500 a piece.
        DB::table('purchase_order_items')->update(['uom_id' => $dozens, 'price_unit' => '18.000', 'price_subtotal' => '1800.000']);

        self::assertStringContainsString('70.16', (string) json_encode($this->recommend()->jsonSerialize()), 'Forty-seven pieces at 1.500.');
    }

    #[Test]
    public function what_the_order_costs_is_the_price_after_the_suppliers_discount(): void
    {
        DB::table('purchase_order_items')->update(['price_unit' => '3.000', 'discount' => '50', 'price_subtotal' => '150.000']);

        self::assertStringContainsString('70.16', (string) json_encode($this->recommend()->jsonSerialize()));
    }

    #[Test]
    public function an_order_bought_in_a_unit_that_does_not_convert_has_no_cost_and_says_why(): void
    {
        [$pieces] = $this->unitsOf();
        $litres = $this->unitOf(21, 'Litres', '2');
        DB::table('products')->update(['uom_id' => $pieces]);
        DB::table('sales_order_items')->update(['uom_id' => $pieces]);
        DB::table('purchase_order_items')->update(['uom_id' => $litres]);

        $advice = $this->recommend();

        self::assertNull($advice->jsonSerialize()['estimated_cost'] ?? null);
        self::assertNotSame([], $advice->jsonSerialize()['warnings']);
    }

    /** Ten dozen are 120 pieces, and 100 pieces are fewer. */
    #[Test]
    public function what_sold_by_the_dozen_is_ranked_beside_what_sold_by_the_piece(): void
    {
        [$pieces, $dozens] = $this->unitsOf();
        $first = $this->productId;
        $second = $this->twoProducts($pieces, ['10', $dozens], ['100', $pieces]);

        $context = $this->june();
        $query = $this->ranking($context);
        $ranking = app(AbcEngine::class)->run($query, $context, AbcThresholds::default())['ranking'];
        self::assertSame($first, (int) $ranking->entries[0]->keys['product'], '120 pieces come before 100.');

        $answer = app(QueryEngine::class)->run($query, $context);
        self::assertSame([$first, $second], array_map(static fn ($row): int => (int) $row->keys['product'], $answer->rows));
        self::assertArrayNotHasKey('order_note', $answer->meta);
    }

    #[Test]
    public function an_order_of_quantities_that_do_not_convert_says_what_it_is_worth(): void
    {
        [$pieces] = $this->unitsOf();
        $this->twoProducts($pieces, ['10', $pieces], ['100', $this->unitOf(21, 'Litres', '2')], true);

        $context = $this->june();
        $note = app(QueryEngine::class)->run($this->ranking($context), $context)->meta['order_note'];

        self::assertNotSame('', $note['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $note['ar']);
    }

    #[Test]
    public function a_month_of_dozens_beside_a_month_of_pieces_is_no_fall(): void
    {
        [$pieces, $dozens] = $this->unitsOf();
        $this->mayThenJune($pieces, ['120', $pieces], ['10', $dozens]);

        self::assertStringContainsString('"direction":"flat"', $this->mayAgainstJune(), 'The same 120 pieces in both months.');
    }

    #[Test]
    public function a_month_of_litres_beside_a_month_of_pieces_is_not_compared(): void
    {
        [$pieces] = $this->unitsOf();
        $this->mayThenJune($pieces, ['120', $pieces], ['10', $this->unitOf(21, 'Litres', '2')]);

        self::assertDoesNotMatchRegularExpression('/"direction":"(up|down|flat)"/', $this->mayAgainstJune());
    }

    #[Test]
    public function a_shelf_kept_in_dozens_is_walked_back_in_dozens(): void
    {
        [, $dozens] = $this->unitsOf();
        DB::table('products')->update(['uom_id' => $dozens]);
        // 50 dozen on the shelf; in June 20 dozen left it. So 70 dozen stood there on 1 June.
        $this->movement('2026-06-10 09:00:00', '20', true);
        DB::table('inventory_movements')->update(['uom_id' => $dozens]);

        $scan = (string) json_encode(app(StockoutScanner::class)->scan([$this->productId], 'month', $this->june()));

        self::assertStringContainsString('"unit":"Dozens"', $scan);
        self::assertStringContainsString('"70', $scan);
    }

    /**
     * @param  array{0: string, 1: int}  $first
     * @param  array{0: string, 1: int}  $second
     */
    private function twoProducts(int $unit, array $first, array $second, bool $secondIsCountedInItsOwn = false): int
    {
        DB::table('sales_order_items')->delete();
        $one = $this->productId;
        $two = $this->product(602, 'Bandage');
        DB::table('products')->update(['uom_id' => $unit]);
        if ($secondIsCountedInItsOwn) {
            DB::table('products')->where('id', $two)->update(['uom_id' => $second[1]]);
        }

        $this->sold(9901, '2026-06-02 10:00:00', $first);
        $this->productId = $two;
        $this->sold(9902, '2026-06-03 10:00:00', $second);
        $this->productId = $one;

        return $two;
    }

    /**
     * @param  array{0: string, 1: int}  $may
     * @param  array{0: string, 1: int}  $june
     */
    private function mayThenJune(int $unit, array $may, array $june): void
    {
        DB::table('sales_order_items')->delete();
        DB::table('products')->update(['uom_id' => $unit]);
        $this->sold(9901, '2026-05-02 10:00:00', $may);
        $this->sold(9902, '2026-06-03 10:00:00', $june);
    }

    private function mayAgainstJune(): string
    {
        $context = $this->june();
        $query = AnalyticsQuery::fromArray(['metrics' => ['qty_ordered']], $this->userWithEverything([$this->companyId]), $context->range);

        return (string) json_encode(app(ComparisonEngine::class)->run($query, $context, 'custom', '2026-05-01', '2026-05-31')['totals']['qty_ordered']);
    }

    /** @param  array{0: string, 1: int}  $quantity */
    private function sold(int $odooId, string $at, array $quantity): void
    {
        $this->salesOrder($odooId, $at, $this->companyId, 601, $quantity[0]);
        DB::table('sales_order_items')->where('odoo_id', $odooId * 10)->update(['uom_id' => $quantity[1]]);
    }

    private function ranking(MetricContext $context): AnalyticsQuery
    {
        return AnalyticsQuery::fromArray(['metrics' => ['qty_ordered'], 'dimensions' => ['product'], 'sort' => 'qty_ordered', 'direction' => 'desc'], $this->userWithEverything([$this->companyId]), $context->range);
    }

    private function unitOf(int $odooId, string $name, string $kind): int
    {
        return (int) DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'name' => $name, 'category_odoo_id' => (int) $kind,
            'unit_group' => 'category:'.$kind, 'reference_name' => $name, 'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function june(): MetricContext
    {
        return $this->context($this->userWithEverything([$this->companyId]))->withRange(DateRange::of('2026-06-01', '2026-06-30'));
    }

    private function recommend(?User $user = null): ReorderRecommendation
    {
        $user ??= $this->userWithEverything([$this->companyId]);

        $results = app(ReorderEngine::class)->recommend([$this->productId], $this->context($user));

        self::assertArrayHasKey($this->companyId, $results);
        self::assertArrayHasKey($this->productId, $results[$this->companyId]);

        return $results[$this->companyId][$this->productId];
    }

    /** @param list<int>|null $companyIds */
    private function context(User $user, ?array $companyIds = null): MetricContext
    {
        $companyIds ??= [$this->companyId];

        return MetricContext::from(
            app(CompanyContext::class)->resolve($user, $companyIds),
            // Deliberately a window this engine must ignore: a reorder question is about today.
            DateRange::of('2026-01-01', '2026-01-31'),
            'KWD',
        );
    }

    /**
     * Finished months of identical demand, ending with the month before today.
     *
     * Twenty-four of them because sixteen observations is what §33's backtest needs before it
     * will quote an error figure, and a safety stock is that error figure: a shorter history is
     * tested below, where it publishes no safety stock and says so.
     */
    private function flatMonths(int $count, string $monthly): void
    {
        $month = CarbonImmutable::parse('2026-06-01', 'Asia/Kuwait');

        for ($i = 0; $i < $count; $i++) {
            $this->salesOrder(
                9000 + $i,
                $month->subMonthsNoOverflow($i)->setTime(10, 0)->toDateTimeString(),
                $this->companyId,
                601,
                $monthly,
            );
        }
    }
}

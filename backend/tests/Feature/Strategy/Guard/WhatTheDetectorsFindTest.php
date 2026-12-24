<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detectors\RevenueShift;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Insights\Watch\CommitmentsAhead;
use App\Domain\Intelligence\Insights\Watch\CostsOutgrowRevenue;
use App\Domain\Intelligence\Insights\Watch\CreepingCost;
use App\Domain\Intelligence\Insights\Watch\CreepingSupplierPrices;
use App\Domain\Intelligence\Insights\Watch\FewerCustomersReturn;
use App\Domain\Intelligence\Insights\Watch\ImportantCustomersBuyLess;
use App\Domain\Intelligence\Insights\Watch\LinesOfSales;
use App\Domain\Intelligence\Insights\Watch\ShelvesAhead;
use App\Domain\Intelligence\Insights\Watch\SlowingSales;
use App\Domain\Intelligence\Insights\Watch\SupplyInTrouble;
use App\Domain\Intelligence\Insights\Watch\UnfavourableMix;
use App\Domain\Intelligence\Insights\Watch\WhyItMoved;
use App\Domain\Intelligence\Insights\Watch\WorkInTrouble;
use App\Domain\Strategy\Guard\Questions;
use App\Models\Shipment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/**
 * What the new detectors tell of figures worked out by hand, asked by nobody, as the guardians ask.
 */
final class WhatTheDetectorsFindTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-07-03 08:00:00');
        $this->travelTo('2026-07-03 08:00:00');
        $this->openTheStrategy();
    }

    #[Test]
    public function sales_that_fall_a_little_each_month_are_found_and_the_month_under_way_is_not_one_of_them(): void
    {
        // 1000, 950, 900, 850: three steps down, 150 of 1000 less. July has two days and says nothing.
        foreach (['2026-03' => '1000.000', '2026-04' => '950.000', '2026-05' => '900.000', '2026-06' => '850.000', '2026-07' => '5.000'] as $month => $sold) {
            $this->sold($month.'-02', $sold);
        }

        $found = $this->look(SlowingSales::class);

        $this->assertCount(1, $found);
        $this->assertSame(3, $found[0]->figures['months_falling']);
        $this->assertSame('-15.0%', $found[0]->figures['change_percent']);
        $this->assertSame(Insight::NOTABLE, $found[0]->severity);
        $this->assertStringContainsString('850.000', $found[0]->body['en']);

        // A company that wants to hear of a fifth and no less is not told.
        $this->assertSame([], $this->look(SlowingSales::class, ['percent' => '20']));
    }

    #[Test]
    public function one_month_that_rose_ends_the_run_and_too_few_months_are_said_to_be_too_few(): void
    {
        $this->sold('2026-06-02', '100.000');
        $this->sold('2026-05-02', '900.000');
        $this->sold('2026-04-02', '800.000');
        $this->sold('2026-03-02', '1000.000');

        $this->assertSame([], $this->look(SlowingSales::class));

        $this->readBackTo('2026-05-01');
        $few = $this->look(SlowingSales::class);

        $this->assertInstanceOf(Unavailable::class, $few);
        $this->assertSame(Unavailable::TOO_LITTLE_HISTORY, $few->reason);
        $this->assertSame([4, 2], [$few->needs, $few->has]);
    }

    #[Test]
    public function an_important_customer_who_buys_less_is_named_and_a_small_one_is_not(): void
    {
        $books = $this->mirror('ours');
        [$large, $steady, $small] = [$books->partner('Harbour Stores'), $books->partner('Steady Shop'), $books->partner('Corner Shop')];

        // Before: 600 + 380 + 20 = 1000. Harbour falls to 240, which is 60 of a hundred less.
        $this->sold('2026-05-10', '600.000', $large);
        $this->sold('2026-05-11', '380.000', $steady);
        $this->sold('2026-05-12', '20.000', $small);
        $this->sold('2026-06-10', '240.000', $large);
        $this->sold('2026-06-11', '400.000', $steady);

        $found = $this->look(ImportantCustomersBuyLess::class);

        $this->assertCount(1, $found);
        $this->assertSame('Harbour Stores', $found[0]->figures['customer']);
        $this->assertSame(['-60.0%', '60.0%'], [$found[0]->figures['change_percent'], $found[0]->figures['share_before']]);
        $this->assertSame(Insight::URGENT, $found[0]->severity);
    }

    #[Test]
    public function fewer_customers_who_come_back_are_counted_over_two_spans(): void
    {
        $customers = array_map(fn (int $one): int => $this->mirror('ours')->partner('Customer '.$one), range(1, 10));

        // All ten bought in April and in May, and six of them again in June.
        foreach ($customers as $at => $customer) {
            $this->sold('2026-04-15', '10.000', $customer);
            $this->sold('2026-05-15', '10.000', $customer);

            if ($at < 6) {
                $this->sold('2026-06-15', '10.000', $customer);
            }
        }

        $found = $this->look(FewerCustomersReturn::class);

        $this->assertCount(1, $found);
        $this->assertSame(['60.0%', '100.0%', '-40.0'], [$found[0]->figures['current_percent'], $found[0]->figures['previous_percent'], $found[0]->figures['points']]);
    }

    #[Test]
    public function a_line_that_falls_is_found_while_the_total_grows(): void
    {
        [$oil, $soap] = [$this->mirror('ours')->product('Rose oil'), $this->mirror('ours')->product('Soap')];

        $this->sold('2026-05-10', '400.000', product: $oil);
        $this->sold('2026-05-10', '600.000', product: $soap);
        $this->sold('2026-06-10', '200.000', product: $oil);
        $this->sold('2026-06-10', '1000.000', product: $soap);

        $this->assertInstanceOf(Insight::class, $this->look(RevenueShift::class)[0]);
        $found = $this->look(app()->make(LinesOfSales::class, ['dimension' => 'product']));

        $this->assertCount(1, $found);
        $this->assertSame(['Rose oil', '-50.0%', '40.0%'], [$found[0]->figures['member'], $found[0]->figures['change_percent'], $found[0]->figures['share_before']]);
    }

    #[Test]
    public function the_mix_takes_margin_although_no_price_and_no_cost_has_moved(): void
    {
        [$rich, $poor] = [$this->categorised('Perfume', 501), $this->categorised('Tissue', 502)];

        // Perfume earns 50 of a hundred and tissue 10. Half and half before, one to three after.
        // Margin before 30. Mix: (25 - 50) x (50 - 30) / 100 + (75 - 50) x (10 - 30) / 100 = -5 - 5 = -10.
        foreach (['2026-05-10' => ['500.000', '500.000'], '2026-06-10' => ['250.000', '750.000']] as $day => [$ofRich, $ofPoor]) {
            $this->sold($day, $ofRich, product: $rich, cost: '0.5');
            $this->sold($day, $ofPoor, product: $poor, cost: '0.9');
        }

        $found = $this->look(UnfavourableMix::class);

        $this->assertCount(1, $found);
        $this->assertSame(['10.0', '30.0%'], [$found[0]->figures['points'], $found[0]->figures['margin_before']]);
    }

    /** A share is one of a whole. What one category sold without a rate could be more than all the others. */
    #[Test]
    public function a_mix_with_a_category_whose_amount_is_not_known_is_not_judged(): void
    {
        [$rich, $poor, $free] = [$this->categorised('Perfume', 501), $this->categorised('Tissue', 502), $this->categorised('Bags', 503)];

        foreach (['2026-05-10' => ['500.000', '500.000'], '2026-06-10' => ['250.000', '750.000']] as $day => [$ofRich, $ofPoor]) {
            $this->sold($day, $ofRich, product: $rich, cost: '0.5');
            $this->sold($day, $ofPoor, product: $poor, cost: '0.9');
        }

        // A category nobody recorded a cost for has no part in a margin, and hides none.
        $this->sold('2026-06-10', '90.000', product: $free);
        $this->assertSame('10.0', $this->look(UnfavourableMix::class)[0]->figures['points']);

        DB::table('sales_order_items')->where('id', DB::table('sales_order_items')->where('product_odoo_id', $poor)->max('id'))->update(['currency_code' => 'USD']);
        $answer = $this->look(UnfavourableMix::class);
        $this->assertInstanceOf(Unavailable::class, $answer);
        $this->assertStringContainsString('has no amount', $answer->said['en']);
    }

    #[Test]
    public function a_cost_that_creeps_is_found_and_an_unknown_cost_stays_unknown(): void
    {
        $this->sold('2026-06-02', '100.000');
        $this->assertInstanceOf(Unavailable::class, $this->look(CreepingCost::class));

        DB::table('sales_order_items')->delete();

        foreach (['2026-03' => '0.60', '2026-04' => '0.61', '2026-05' => '0.62', '2026-06' => '0.64'] as $month => $cost) {
            $this->sold($month.'-02', '1000.000', cost: $cost);
        }

        $found = $this->look(CreepingCost::class);

        $this->assertCount(1, $found);
        $this->assertSame(['4.0', '64.0%', '60.0%'], [$found[0]->figures['points'], $found[0]->figures['current_percent'], $found[0]->figures['previous_percent']]);
    }

    #[Test]
    public function a_price_that_creeps_with_one_supplier_is_found_although_no_step_was_large(): void
    {
        $supplier = $this->mirror('ours')->partner('Glass Works');
        $bottle = $this->mirror('ours')->product('Bottle');

        // 1.000, 1.030, 1.060, 1.090 a piece for a hundred pieces: nine of a hundred in three steps.
        foreach (['2026-03-05' => '100.000', '2026-04-05' => '103.000', '2026-05-05' => '106.000', '2026-06-05' => '109.000'] as $day => $cost) {
            $this->mirror('ours')->purchase('P/'.$day, $day, [['product' => $bottle, 'subtotal' => $cost, 'ordered' => '100', 'moved' => '100']], ['partner' => $supplier]);
        }

        self::nameTheProducts('purchase_order_items');

        $found = $this->look(CreepingSupplierPrices::class);

        $this->assertCount(1, $found);
        $this->assertSame(['Glass Works', 'Bottle', '9.0%', 3], [$found[0]->figures['supplier'], $found[0]->figures['product'], $found[0]->figures['change_percent'], $found[0]->figures['purchases_rising']]);
    }

    #[Test]
    public function what_a_supplier_left_open_is_looked_for_among_orders_that_had_time_to_arrive(): void
    {
        $slow = $this->mirror('ours')->partner('Slow Freight');
        $lines = static fn (string $moved): array => array_fill(0, 3, ['subtotal' => '10.000', 'ordered' => '10', 'moved' => $moved]);

        // June has only begun to arrive and is no reproach. May left 4 of every 10 open.
        $this->mirror('ours')->purchase('P/2', '2026-06-20', $lines('0'), ['partner' => $slow]);
        $this->mirror('ours')->purchase('P/1', '2026-05-20', $lines('6'), ['partner' => $slow]);

        $found = $this->look(app()->make(SupplyInTrouble::class, ['which' => SupplyInTrouble::INCOMPLETE]));

        $this->assertCount(1, $found);
        $this->assertSame(['Slow Freight', '40.0%'], [$found[0]->figures['supplier'], $found[0]->figures['current_percent']]);
        $this->assertStringContainsString('Slow Freight', $found[0]->title['ar']);
    }

    #[Test]
    public function costs_that_grow_while_income_does_not_are_found_and_costs_that_grow_with_it_are_not(): void
    {
        $books = $this->mirror('ours');
        [$bank, $income, $costs] = [$books->account('asset_cash', 'Bank'), $books->account('income', 'Sales'), $books->account('expense', 'Rent and wages')];

        foreach (['2026-05-10' => '400.000', '2026-06-10' => '520.000'] as $day => $spent) {
            $books->entry('E/'.$day, $day, [[$costs, $spent, '0'], [$bank, '0', $spent]]);
            $books->entry('I/'.$day, $day, [[$bank, '1000.000', '0'], [$income, '0', '1000.000']]);
        }

        $found = $this->look(CostsOutgrowRevenue::class);
        $this->assertSame(['30.0%', '0.0%'], [$found[0]->figures['change_percent'], $found[0]->figures['income_change_percent']]);

        $books->entry('I/more', '2026-06-20', [[$bank, '300.000', '0'], [$income, '0', '300.000']]);
        $this->assertSame([], $this->look(CostsOutgrowRevenue::class));
    }

    /** The stock is today's and the pace is what was sold: it is never read as the stock of an earlier day. */
    #[Test]
    public function a_shelf_that_empties_before_its_days_are_over_is_found_and_a_full_one_is_not(): void
    {
        [$thin, $full] = [$this->mirror('ours')->product('Rose oil'), $this->mirror('ours')->product('Soap')];

        foreach (range(1, 6) as $month) {
            foreach ([4, 14, 24] as $day) {
                $lines = array_map(static fn (int $product): array => ['product' => $product, 'subtotal' => '30.000', 'ordered' => '10', 'moved' => '10'], [$thin, $full]);
                $this->mirror('ours')->order("S/{$month}/{$day}", sprintf('2026-%02d-%02d', $month, $day), $lines);
            }
        }

        self::nameTheProducts('sales_order_items');
        DB::table('products')->update(['is_storable' => true]);

        foreach ([[$thin, '5'], [$full, '5000']] as [$product, $quantity]) {
            $this->mirror('ours')->stock($quantity, '100.000');
            DB::table('inventory_balances')->where('product_odoo_id', 900001)->update(['product_odoo_id' => $product, 'available_quantity' => $quantity]);
        }

        self::nameTheProducts('inventory_balances');
        $found = $this->look(ShelvesAhead::class);

        $this->assertSame(['Rose oil'], array_map(static fn (Insight $one): string => $one->figures['product'], $found));
        $this->assertSame(Insight::URGENT, $found[0]->severity);
    }

    #[Test]
    public function a_fall_after_one_large_day_and_one_that_comes_every_year_are_said_beside_it(): void
    {
        foreach (['2025-05' => 8, '2025-06' => 4, '2026-05' => 5, '2026-06' => 3] as $month => $orders) {
            foreach (range(1, $orders) as $day) {
                $this->sold(sprintf('%s-%02d', $month, $day * 3), '100.000');
            }
        }

        $this->sold('2026-05-29', '900.000');
        $clues = app(CompanyContext::class)->runOver([$this->books['ours']->id], static fn (): array => app(WhyItMoved::class)->clues(
            WhyItMoved::SALES, MetricContext::from(app(CompanyContext::class), DateRange::of('2026-06-01', '2026-06-30'), 'KWD'),
        ));
        $said = array_column($clues, 'role', 'key');

        $this->assertSame(['alternative', 'alternative'], [$said['season'], $said['one_large_day']], (string) json_encode($said));
        $this->assertSame('unknown', $said['returned_value'], 'Credit notes were not read, and that is not nought.');
    }

    #[Test]
    public function deliveries_that_got_later_are_found_and_ones_that_always_were_are_not(): void
    {
        $this->mirror('ours');
        $send = fn (string $due, string $done): Shipment => Shipment::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->books['ours']->odoo_connection_id, 'odoo_id' => random_int(1, 1_000_000_000), 'company_id' => $this->books['ours']->id, 'name' => 'OUT/'.uniqid(),
            'picking_type_code' => 'outgoing', 'state' => 'done', 'scheduled_date' => CarbonImmutable::parse($due.' 08:00'), 'date_done' => CarbonImmutable::parse($done.' 08:00'), 'synced_at' => now(),
        ]);

        foreach (range(3, 12) as $day) {
            $send(sprintf('2026-05-%02d', $day), sprintf('2026-05-%02d', $day));
            $send(sprintf('2026-06-%02d', $day), sprintf('2026-06-%02d', $day <= 7 ? $day : $day + 5));
        }

        $late = app()->make(WorkInTrouble::class, ['which' => WorkInTrouble::LATE]);
        $this->assertSame(['50.0%', '10'], [$this->look($late)[0]->figures['current_percent'], $this->look($late)[0]->figures['due']]);

        Shipment::query()->withoutGlobalScopes()->where('scheduled_date', '<', '2026-06-01')->where('scheduled_date', '>', '2026-05-08')->update(['date_done' => '2026-05-30 08:00:00']);
        $this->assertSame([], $this->look($late));
    }

    #[Test]
    public function what_falls_due_is_laid_against_what_is_there_and_nothing_is_said_without_a_balance(): void
    {
        $books = $this->mirror('ours');
        [$bank, $capital] = [$books->account('asset_cash', 'Bank'), $books->account('equity', 'Capital')];
        $books->entry('B/1', '2026-01-10', [[$bank, '1000.000', '0'], [$capital, '0', '1000.000']], ['journal' => 'bank']);
        $books->bill('BILL/1', '2026-06-20', ['untaxed' => '900.000', 'invoice_date_due' => '2026-07-20']);

        $found = $this->look(CommitmentsAhead::class);
        $this->assertCount(1, is_array($found) ? $found : [], (string) json_encode($found));
        $this->assertSame('90.0%', $found[0]->figures['share_percent']);
    }

    private function sold(string $day, string $amount, ?int $customer = null, ?int $product = null, ?string $cost = null): void
    {
        $order = $this->mirror('ours')->order('S/'.uniqid(), $day, [['subtotal' => $amount] + ($product === null ? [] : ['product' => $product])], ['partner' => $customer]);

        self::nameTheProducts('sales_order_items');

        if ($cost !== null) {
            DB::table('sales_order_items')->where('sales_order_id', $order->id)->update(['purchase_price' => bcmul($amount, $cost, 3)]);
        }
    }

    private function categorised(string $name, int $category): int
    {
        $product = $this->mirror('ours')->product($name);
        $connection = $this->books['ours']->odoo_connection_id;
        DB::table('product_categories')->insert(['odoo_connection_id' => $connection, 'odoo_id' => $category, 'name' => $name, 'complete_name' => $name, 'synced_at' => now()]);
        DB::table('products')->where('odoo_connection_id', $connection)->where('odoo_id', $product)->update(['category_odoo_id' => $category]);

        return $product;
    }

    /** The pass after a reading ties each line to its product; here it is done by hand. */
    private static function nameTheProducts(string $lines): void
    {
        DB::statement("update {$lines} l set product_id = p.id from products p where p.odoo_id = l.product_odoo_id and p.odoo_connection_id = l.odoo_connection_id");
    }

    private function readBackTo(string $day): void
    {
        DB::table('sync_checkpoints')->update(['backfill_complete' => false, 'backfill_oldest_date' => $day]);
    }

    /**
     * June against May, asked by nobody.
     *
     * @param  AnswersNobody|class-string<AnswersNobody>  $detector
     * @param  array<string, string>  $limits
     */
    private function look(AnswersNobody|string $detector, array $limits = []): mixed
    {
        $detector = is_string($detector) ? app($detector) : $detector;

        return app(CompanyContext::class)->runOver([$this->books['ours']->id], static fn (): mixed => $detector->tuned($limits)->detect(
            MetricContext::from(app(CompanyContext::class), DateRange::of('2026-06-01', '2026-06-30'), 'KWD'), null,
        ));
    }

    #[Test]
    public function every_detector_a_guardian_asks_takes_nobody_as_its_reader(): void
    {
        $asked = array_filter(array_map(static fn (string $key): ?AnswersNobody => app(Questions::class)->detector($key), array_keys(app(Questions::class)->all())));
        $this->assertGreaterThan(20, count($asked));

        foreach ($asked as $one) {
            $this->assertTrue((new \ReflectionMethod($one, 'detect'))->getParameters()[1]->allowsNull(), $one::class);
        }
    }
}

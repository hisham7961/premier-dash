<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Supply;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Supply\Watch\Questions;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GoodsOfTheWorld;
use Tests\TestCase;

/** What a guardian may ask of supply: each finds what is there, with its figures, and says nothing where nothing is told. */
final class WhatAGuardianAsksOfSupplyTest extends TestCase
{
    use GoodsOfTheWorld;
    use RefreshDatabase;

    /** @var array<string, ConnectSource> */
    private array $of;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_SUPPLY, P::INVENTORY_VIEW, P::PURCHASES_VIEW]);
        $this->of = $this->sources($this->ours);
    }

    #[Test]
    public function without_anything_told_none_of_them_finds_and_none_says_all_is_well(): void
    {
        // Whoever may not read the books is told by nobody at all. The books of the company do tell, of no orders.
        $this->assertSame([], $this->watch('supply_order_is_late'));
        $this->insider = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_SUPPLY], [$this->books['ours']->id]);

        foreach (array_keys(Questions::ALL) as $key) {
            $this->assertInstanceOf(Unavailable::class, $this->watch($key), $key);
            $this->assertSame($key, Questions::detector($key)->key());
            $this->assertSame([], array_diff(Questions::detector($key)->scales(), array_keys(Questions::detector($key)->usual())), $key);
        }

        $this->assertNull(Questions::detector('invented'));
    }

    #[Test]
    public function an_order_is_late_once_it_passed_its_day_and_not_because_a_part_came(): void
    {
        $this->ordered($this->of['table'], 'P-1', '2026-05-01', '2026-05-12', ['state' => 'partly_received'], [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'received' => 40, 'unit_price' => '1']]);
        $this->ordered($this->of['table'], 'P-2', '2026-05-01', '2026-05-31');
        $this->ordered($this->of['table'], 'P-3', '2026-05-01', null);
        [$one] = $all = $this->watch('supply_order_is_late');

        $this->assertCount(1, $all, 'A day late is within its three days, and one without a day is late for nobody.');
        $this->assertSame([Insight::URGENT, 20, 'Order P-1 of Invented mill is late'], [$one->severity, $one->figures['days_late'], $one->title['en']]);
        $this->assertStringContainsString('12 May 2026', $one->body['en']);
    }

    #[Test]
    public function an_article_that_is_gone_before_the_next_ones_come_is_named_and_so_is_a_lot_that_stays(): void
    {
        $this->wentOut($this->of['store'], 'ABC', '2026-04-10', '2026-05-31', 4);
        $this->counted($this->of['table'], '2026-05-31', 'ABC', 40, ['lot' => 'L-1', 'expires_on' => '2026-06-06']);
        $this->ordered($this->of['table'], 'P-9', '2026-05-20', '2026-06-25');
        $this->linked();

        [$out] = $this->watch('supply_runs_out_first');
        $this->assertStringContainsString('25 June 2026', $out->body['en']);
        // Five days at 4 a day are 20 of 40.
        [$lot] = $this->watch('supply_lot_is_not_sold_in_time');
        $this->assertSame([Insight::URGENT, '20', '40', 5], [$lot->severity, $lot->figures['left'], $lot->figures['free'], $lot->figures['days_left']]);
        $this->assertSame([], $this->watch('supply_lot_is_not_sold_in_time', ['percent' => '60']));
    }

    #[Test]
    public function what_hangs_on_one_needs_enough_orders_and_a_known_worth(): void
    {
        foreach (range(1, 9) as $n) {
            $this->ordered($this->of['table'], "P-{$n}", '2026-05-0'.$n, null);
        }

        $this->assertSame([], $this->watch('supply_hangs_on_one'), 'nine orders are too few');
        $this->ordered($this->of['table'], 'P-10', '2026-05-10', null, ['supplier_key' => 's-2', 'supplier_name' => 'Second mill']);
        [$one] = $this->watch('supply_hangs_on_one');
        $this->assertSame([Insight::URGENT, 'Much hangs on Invented mill', '90', 2], [$one->severity, $one->title['en'], $one->figures['share'], $one->figures['suppliers']]);
    }

    #[Test]
    public function a_piece_that_came_to_more_than_the_time_before_says_both_and_both_consignments(): void
    {
        $line = static fn (string $price): array => [['key' => 'l', 'sku' => 'LIGHT', 'quantity' => 1000, 'unit_price' => $price, 'currency' => 'KWD', 'weight_kg' => '10']];
        $bill = [['key' => 'f', 'kind' => 'freight', 'amount' => '100', 'currency' => 'KWD', 'by' => 'weight', 'is_in_stock_value' => false]];
        $this->shipped($this->of['table'], 'SEA-1', ['booked_on' => '2026-03-01'], $bill, $line('1.000'));
        $this->shipped($this->of['table'], 'SEA-2', ['booked_on' => '2026-05-02'], [['amount' => '320'] + $bill[0]], $line('1.000'));

        // 1.100 the first time and 1.320 the second: a fifth more, though the price is the same.
        [$one] = $this->watch('supply_goods_cost_more_here');
        $this->assertSame(['20', Insight::NOTABLE, Insight::UP], [$one->figures['percent'], $one->severity, $one->direction]);
        $this->assertSame('A piece came to 1.320 KWD with consignment SEA-2 and to 1.100 KWD with SEA-1: 20% more.', $one->body['en']);
    }

    #[Test]
    public function a_carrier_does_worse_only_beside_another_with_enough_of_the_same_parcels(): void
    {
        $this->sent('quick', 9, 0);
        $this->sent('broad', 40, 10);
        $this->assertSame([], $this->watch('supply_carrier_does_worse'));
        $this->sent('third', 40, 0);
        [$one] = $all = $this->watch('supply_carrier_does_worse');
        $this->assertCount(1, $all);
        $this->assertSame(['broad brings fewer parcels to the door than third', '75', '100'], [$one->title['en'], $one->figures['delivered'], $one->figures['beside']]);
    }

    private function sent(string $carrier, int $many, int $back): void
    {
        $at = CarbonImmutable::parse('2026-05-05 09:00', 'Asia/Kuwait');
        $this->takeIn($this->of['carrier'], 'parcels', array_map(static fn (int $n): array => [
            'key' => $carrier.$n, 'direction' => 'out', 'order_number' => $carrier.$n, 'carrier' => $carrier, 'state' => $n < $back ? 'returned' : 'delivered', 'made_at' => $at->utc()->toIso8601ZuluString(), 'delivered_at' => $n < $back ? null : $at->addDay()->utc()->toIso8601ZuluString(),
            'promised_on' => $at->addDays(2)->toDateString(), 'country' => 'KW', 'charged_grams' => 1000, 'price' => '2', 'currency' => 'KWD', 'tries' => 1,
        ], range(0, $many - 1)));
    }

    /** @param  array<string, string>  $limits */
    private function watch(string $key, array $limits = []): mixed
    {
        $this->app->forgetScopedInstances();
        $this->actingAs($this->insider);
        $days = DateRange::of('2026-05-01', '2026-05-31', 'custom');

        return app(LegalEntityContext::class)->runOverThese($this->insider, [(int) $this->ours->id], fn (): mixed => Questions::detector($key)->tuned($limits)->detect(MetricContext::from(app(CompanyContext::class), $days, 'KWD'), $this->insider));
    }
}

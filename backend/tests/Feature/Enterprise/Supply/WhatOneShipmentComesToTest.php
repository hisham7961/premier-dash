<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Supply;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Insights\Insight;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksLikeAGuardian;
use Tests\Support\GoodsOfTheWorld;
use Tests\TestCase;

/** A shipment is one, whatever stands in it: as many purchases as it carries, and nothing once it was called off. */
final class WhatOneShipmentComesToTest extends TestCase
{
    use AsksLikeAGuardian;
    use GoodsOfTheWorld;
    use RefreshDatabase;

    private ConnectSource $from;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_SUPPLY, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING]);
        $this->from = $this->sources($this->ours)['table'];
    }

    /** 1,000 at 1 came. 1,000 at 3 were called off, and 100 of freight had been billed by then. */
    #[Test]
    public function a_consignment_that_was_called_off_is_listed_with_its_bill_and_is_in_no_sum(): void
    {
        $this->shipped($this->from, 'SEA-1', [], [], [self::line('PO-1', 1000, '1')]);
        $this->shipped($this->from, 'SEA-2', ['state' => 'cancelled', 'left_on' => null, 'arrived_on' => null, 'cleared_on' => null, 'received_on' => null], [self::freight('100')], [self::line('PO-2', 1000, '3', 0)]);
        $told = $this->page('landed')['blocks'];

        $this->assertSame('1000.000', self::tile($told['whole'], 'landed'));
        $this->assertCount(1, $told['articles']['rows']);
        $this->assertSame('1.000', $told['articles']['rows'][0]['cells']['last_each']['value']);
        $this->assertCount(2, $told['consignments']['rows'], 'Both are on the list.');
        $this->assertNotSame([], array_filter(self::sentencesOf($told['look']), static fn (string $one): bool => str_contains($one, 'SEA-2') && str_contains($one, '100')), 'What was billed for it is said.');
    }

    /** 1,000 at 1.250 in March. In May 500 at 1.500 and 500 at 1.000 with 100 of freight: 1,350 for 1,000 pieces, 8 % more, of which 900 came. */
    #[Test]
    public function two_purchases_of_an_article_in_one_consignment_are_one_consignment_of_it(): void
    {
        $this->shipped($this->from, 'SEA-0', ['booked_on' => '2026-03-20', 'left_on' => '2026-03-20', 'arrived_on' => '2026-03-20', 'cleared_on' => null, 'received_on' => '2026-03-20', 'expected_in' => null], [], [self::line('PO-0', 1000, '1.25')]);
        $this->shipped($this->from, 'SEA-1', [], [self::freight('100')], [self::line('PO-2', 500, '1.5', 400), self::line('PO-1', 500, '1.0')]);
        $told = function (string $from): array {
            [$row] = $this->page('landed', ['start' => $from])['blocks']['articles']['rows'];

            return array_map(static function (string $one) use ($row): ?string {
                $said = is_array($row['cells'][$one]) ? $row['cells'][$one]['value'] : $row['cells'][$one];

                return $said === null ? null : (string) $said;
            }, ['consignments', 'last_each', 'before_each', 'each_arrived']);
        };

        $this->assertSame(['1', '1.350', null, '1.500'], $told('2026-05-01'), 'In May there was one.');
        $this->assertSame(['2', '1.350', '1.250', '1.500'], $told('2026-03-01'));
        $this->assertSame([], $this->watch(), 'Eight in a hundred is under the ten, and a consignment is not laid beside itself.');
        $this->shipped($this->from, 'SEA-1', ['seen_at' => now()->toIso8601String()], [self::freight('200')], [self::line('PO-2', 500, '1.5', 400), self::line('PO-1', 500, '1.0')]);
        $this->assertSame('16', $this->watch()[0]->figures['percent']);
    }

    /** @return list<Insight> */
    private function watch(): array
    {
        $this->app->forgetScopedInstances();

        return $this->ask('supply_goods_cost_more_here');
    }

    /** @return array<string, mixed> */
    private static function line(string $purchase, int $pieces, string $price, ?int $received = null): array
    {
        return ['key' => $purchase, 'purchase_number' => $purchase, 'sku' => 'LIGHT', 'quantity' => $pieces, 'received' => $received ?? $pieces, 'unit_price' => $price, 'currency' => 'KWD'];
    }

    /** @return array<string, mixed> */
    private static function freight(string $amount): array
    {
        return ['key' => 'f', 'kind' => 'freight', 'amount' => $amount, 'currency' => 'KWD', 'by' => 'quantity', 'is_in_stock_value' => false];
    }

    /** @param  array<string, mixed>  $block */
    private static function tile(array $block, string $key): mixed
    {
        return array_column($block['tiles'], 'value', 'key')[$key]['value'] ?? null;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Supply;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Supply\Purchase;
use App\Domain\Enterprise\Supply\Purchases;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GoodsOfTheWorld;
use Tests\TestCase;

/** An order, a parcel and a consignment that several tell of are one, and a figure over a part is a figure of that part. */
final class WhatSeveralTellTest extends TestCase
{
    use GoodsOfTheWorld;
    use RefreshDatabase;

    /** @var array<string, ConnectSource> */
    private array $of;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_COMMERCE, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING]);
        $this->of = $this->sources($this->ours);
    }

    #[Test]
    public function an_order_that_two_tell_of_is_one_and_the_same_number_at_another_supplier_is_another(): void
    {
        $this->ordered($this->of['table'], 'P-1', '2026-05-01', '2026-05-20');
        $this->ordered($this->of['store'], 'P-1', '2026-05-01', '2026-05-20', ['state' => 'partly_received']);
        $this->ordered($this->of['store'], 'P-2', '2026-05-01', '2026-05-20');
        $this->ordered($this->of['table'], 'P-2', '2026-05-01', '2026-05-20', ['supplier_name' => 'Other mill', 'supplier_key' => 's-2']);

        $all = array_map(static fn (Purchase $one): array => [$one->number, $one->supplierName, $one->state], $this->purchases());
        sort($all);
        $this->assertSame([['P-1', 'Invented mill', 'partly_received'], ['P-2', 'Invented mill', 'ordered'], ['P-2', 'Other mill', 'ordered']], $all);
    }

    #[Test]
    public function an_order_whose_receipt_the_books_have_closed_is_received_and_brings_nothing_more(): void
    {
        $books = $this->mirror('ours');
        $books->product('Invented article', odooId: 900001);
        $books->purchase('P00012', '2026-04-20', [['ordered' => '100', 'moved' => '90', 'subtotal' => '100.000']], ['receipt_status' => 'full', 'date_planned' => '2026-05-10 07:00:00', 'partner' => 77, 'partner_name' => 'Invented mill']);
        $this->ordered($this->of['table'], 'P00012', '2026-05-28', '2026-06-20', ['supplier_name' => 'Other mill', 'supplier_key' => 's-2'], [['key' => 'a', 'sku' => 'XYZ', 'quantity' => 500, 'received' => 0, 'unit_price' => '3']]);

        $states = array_column(array_map(static fn (Purchase $one): array => ['of' => $one->supplierName, 'state' => $one->state], $this->purchases()), 'state', 'of');
        ksort($states);
        $this->assertSame(['Invented mill' => 'received', 'Other mill' => 'ordered'], $states);
        $this->assertStringNotContainsString('P00012', implode(' ', self::sentencesOf($this->page('overview')['blocks']['look'])));
    }

    #[Test]
    public function a_delivered_parcel_costs_what_the_priced_ones_cost_and_one_still_on_its_way_back_has_not_come_back(): void
    {
        $this->takeIn($this->of['carrier'], 'parcels', [
            ...$this->parcels('half', 50, ['price' => '2']), ...$this->parcels('half', 50, ['price' => null], 'u'),
            ...$this->parcels('quick', 30), ...$this->parcels('quick', 40, ['state' => 'returning', 'delivered_at' => null], 'r'),
            ...$this->parcels('back', 40), ...$this->parcels('back', 20, ['state' => 'returned', 'delivered_at' => null], 'r'), ...$this->parcels('back', 20, ['direction' => 'back', 'delivered_at' => null, 'price' => null], 'b', 'back-r'),
        ]);
        $carriers = $this->page('delivery')['blocks']['carriers'];
        $cost = static fn (string $who): array => array_intersect_key(self::cells($carriers, $who)['cost'], ['state' => 1, 'value' => 1]);

        $this->assertEquals(['state' => 'estimated', 'value' => '2.000'], $cost('half'), 'The unpriced half is no parcel for nothing.');
        $this->assertSame('0.0', self::cells($carriers, 'quick')['returned']['value']);
        // 60 at 2.000 over the 40 that arrived, and nobody says what the 20 cost on their way back.
        $this->assertEquals(['state' => 'estimated', 'value' => '3.000'], $cost('back'));
    }

    #[Test]
    public function a_parcel_that_two_tell_of_is_one_parcel_of_its_carrier(): void
    {
        $this->takeIn($this->of['carrier'], 'parcels', $this->parcels('quick', 30));
        $this->takeIn($this->of['table'], 'parcels', $this->parcels('Quick', 30));

        $rows = $this->page('delivery')['blocks']['carriers']['rows'];
        $this->assertSame([30], array_map(static fn (array $row): int => $row['cells']['parcels']['value'], $rows));
    }

    #[Test]
    public function a_consignment_has_the_prices_of_the_one_and_the_bills_of_the_other(): void
    {
        $line = static fn (?string $price): array => [['key' => 'a', 'sku' => 'ABC', 'purchase_number' => 'PO-7', 'quantity' => 1000, 'received' => 1000, 'unit_price' => $price, 'currency' => $price === null ? null : 'KWD']];
        $this->shipped($this->of['table'], 'S-1', [], [self::bill('insurance', '50')], $line('4'));
        $this->shipped($this->of['carrier'], 'FW-1', [], [self::bill('freight', '750'), self::bill('clearance', '300')], $line(null));

        $told = $this->page('landed')['blocks'];
        $tiles = array_column($told['whole']['tiles'], null, 'key');
        $this->assertSame(['4000.000', '1100.000', '5100.000', '27.50'], array_map(static fn (string $key): string => $tiles[$key]['value']['value'], ['goods', 'added', 'landed', 'share']));
        $this->assertSame('5.100', self::cells($told['articles'], 'ABC')['landed_each']['value']);
    }

    #[Test]
    public function the_share_the_way_added_is_of_the_goods_that_have_a_price(): void
    {
        $line = static fn (?string $price): array => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 1000, 'received' => 1000, 'unit_price' => $price, 'currency' => 'KWD']];
        $this->shipped($this->of['table'], 'S-1', [], [self::bill('freight', '100')], $line('1'));
        $this->shipped($this->of['table'], 'S-2', [], [self::bill('freight', '900')], $line(null));

        $share = array_column($this->page('landed')['blocks']['whole']['tiles'], null, 'key')['share']['value'];
        $route = $this->page('consignments')['blocks']['routes']['rows'][0]['cells']['share'];
        $this->assertSame([['estimated', '10.00'], ['estimated', '10.00']], [[$share['state'], $share['value']], [$route['state'], $route['value']]]);
    }

    #[Test]
    public function without_the_right_to_prices_the_page_of_consignments_tells_no_cost_and_says_so(): void
    {
        $this->shipped($this->of['table']);
        $who = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_SUPPLY], [$this->books['ours']->id]);
        $told = $this->page('consignments', [], $who);

        $this->assertNotContains('added', array_column($told['blocks']['glance']['tiles'], 'key'));
        $this->assertArrayNotHasKey('costs', array_filter($told['blocks']));

        foreach (array_filter($told['blocks'], static fn (array $block): bool => isset($block['rows'])) as $block) {
            foreach ($block['rows'] as $row) {
                $this->assertSame([], array_intersect(['share', 'a_kilo', 'added'], array_keys($row['cells'])));
            }
        }

        $this->assertStringNotContainsString('68.880', (string) json_encode($told['blocks']));
        $this->assertStringContainsString('no right to see prices', implode(' ', array_map(self::words(...), $told['gaps'])));
    }

    /** @return array<string, mixed> */
    private static function bill(string $kind, string $amount): array
    {
        return ['key' => $kind, 'kind' => $kind, 'amount' => $amount, 'currency' => 'KWD', 'by' => 'value'];
    }

    /** @return list<Purchase> */
    private function purchases(): array
    {
        return $this->inCompany($this->ours, $this->insider, fn (): array => Purchases::of([(int) $this->ours->id], '2026-01-01', '2026-06-01', true));
    }

    /**
     * @param  array<string, mixed>  $as
     * @return list<array<string, mixed>>
     */
    private function parcels(string $carrier, int $n, array $as = [], string $mark = 'd', ?string $returnOf = null): array
    {
        return array_map(static fn (int $one): array => [...['key' => mb_strtolower($carrier)."-{$mark}{$one}", 'direction' => 'out', 'carrier' => $carrier, 'service' => 'express', 'state' => 'delivered', 'made_at' => '2026-05-05T06:00:00Z', 'delivered_at' => '2026-05-06T06:00:00Z', 'country' => 'KW', 'charged_grams' => 1000, 'price' => '2', 'currency' => 'KWD', 'tries' => 1],
            ...$as, ...($returnOf === null ? [] : ['return_of' => $returnOf.$one])], range(1, $n));
    }
}

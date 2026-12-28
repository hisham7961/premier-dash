<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Scenarios;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlaysAScene;
use Tests\TestCase;

/**
 * Scenario C: what a payer, a carrier, a bank, an importer and a store tell in May 2026, in dinars. Worked out by hand:
 *
 *   three orders paid by card           100 + 60 + 40 = 200, in one payout
 *   less 2 in 100 for the payer         2.000 + 1.200 + 0.800 = 4, so 196 are expected
 *   the bank shows                      190, so 6 are missing
 *   paid at the door on 1 May           5 x 10 = 50, handed over on 8 May less 5: 45, all of it arrived
 *   paid at the door on 5 May           50. Seven days are usual, so 12 May; on 20 May it is 8 days late
 *   settled                             196 + 45 = 241
 *   two accounts                        1,000 + 500 booked, 300 of it restricted: 1,200 are free
 *
 *   goods of one consignment            1,000 x 1 + 500 x 2 = 2,000
 *   freight 60, in the books already    30 for each half of the value
 *   duty 100, in no book                50 for each half of the value
 *   landed                              2,000 + 160 = 2,160: (1,000 + 80) / 1,000 = 1.080 and (1,000 + 80) / 500 = 2.160
 */
final class CTest extends TestCase
{
    use PlaysAScene;
    use RefreshDatabase;

    private const array MAY = ['start' => '2026-05-01', 'end' => '2026-05-20', 'currency' => 'KWD'];

    private const array TREASURY = [P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW, P::FINANCE_VIEW_BANK_BALANCES, P::FINANCE_VIEW_PAYABLES, P::FINANCE_VIEW_RECEIVABLES];

    private const array GOODS = [P::ENTERPRISE_VIEW_SUPPLY, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION, P::PURCHASES_VIEW];

    /** @var array<string, ConnectSource> */
    private array $at = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheScene('2026-05-20 09:00:00', [P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES, P::ENTERPRISE_REPROCESS, P::ENTERPRISE_VIEW_COMMERCE, P::SALES_VIEW, ...self::TREASURY, ...self::GOODS]);
        $this->theyHold();

        foreach (['invented_shop', 'invented_pay', 'invented_carrier', 'invented_bank', 'invented_imports', 'invented_warehouse'] as $provider) {
            $this->at += $this->connects($this->insider, $this->ours, $provider);
        }

        $this->anHourGoesBy();
    }

    #[Test]
    public function what_is_expected_stands_beside_what_came_and_goods_cost_their_way_once(): void
    {
        $treasurer = $this->whoHolds(self::TREASURY);
        $payouts = $this->sees($treasurer, 'treasury.payouts', $this->may());
        self::assertSame('241.000 KWD', self::tilesOf($payouts, 'at_a_glance')['settled']);
        self::assertSame([
            'PAY2026' => ['196.000 KWD', '190.000 KWD', '-6.000 KWD', 'Less arrived'], 'COD2026' => ['45.000 KWD', '45.000 KWD', '0.000 KWD', 'Arrived'],
        ], array_map(static fn (array $one): array => [$one['expected'], $one['arrived'], $one['difference'], $one['state']], array_column(self::rowsOf($payouts, 'payouts'), null, 'payout')));
        self::assertSame(['complete'], array_values(array_unique(array_column($payouts['coverage'], 'state'))), 'and every source was read as far as it is asked');

        // What does not agree is one case with its amount, and one page leads from it to the three orders.
        $cases = array_map(static fn (array $one): array => [$one['kind']['key'], self::plain($one['difference']), $one['reason']['key']], $this->says($treasurer, $this->ours, 'GET', 'cases')->json('data'));
        self::assertEqualsCanonicalizing([['payout_bank', '6.000 KWD', 'discrepancy'], ['cod', '50.000 KWD', 'discrepancy']], $cases);
        $way = $this->says($treasurer, $this->ours, 'GET', "money/way/payout/source:{$this->at['pay-1']->id}/po-1")->assertOk()->json('data.levels');
        self::assertSame(3, array_sum(array_map(static fn (array $one): int => count(array_filter($one['sides'], static fn (array $side): bool => $side['kind']['key'] === 'charge')), $way)));

        $cod = $this->sees($treasurer, 'treasury.cod', $this->may());
        self::assertSame(['cod_to_collect' => '100.000 KWD', 'cod_collected' => '100.000 KWD', 'cod_with_carriers' => '50.000 KWD', 'cod_handed_over' => '50.000 KWD'], self::tilesOf($cod, 'at_a_glance'));
        self::assertSame([['50.000 KWD', '2026-05-12', '8']], array_map(static fn (array $one): array => [$one['expected'], $one['due'], $one['late']], self::rowsOf($cod, 'cases')));

        $position = $this->sees($treasurer, 'treasury.position', $this->may());
        // Of the first account the bank does not say whether anything is held, so the sum of it is told as an estimate.
        self::assertSame(['1200.000 KWD', '~300.000 KWD'], array_values(array_intersect_key(self::tilesOf($position, 'free'), ['free_kwd' => 1, 'restricted' => 1])));

        $keeper = $this->whoHolds(self::GOODS);
        $landed = fn (): array => $this->sees($keeper, 'supply.landed', $this->may());
        $first = $landed();
        self::assertSame(['landed' => '2160.000 KWD', 'goods' => '2000.000 KWD', 'added' => '160.000 KWD', 'outside' => '100.000 KWD'], array_intersect_key(self::tilesOf($first, 'whole'), ['landed' => 1, 'goods' => 1, 'added' => 1, 'outside' => 1]));
        self::assertSame(['LIGHT' => '~1.080 KWD', 'HEAVY' => '~2.160 KWD'], array_column(self::rowsOf($first, 'articles'), 'landed_each', 'name'));

        // Asked for once more and gone over once more, it comes out the same.
        $this->says($this->insider, $this->ours, 'POST', "sources/{$this->at['imp-1']->id}/streams/freights/runs", ['mode' => 'reconcile', 'from' => '2026-05-01', 'to' => '2026-05-20'])->assertSuccessful();
        $this->says($this->insider, $this->ours, 'POST', "sources/{$this->at['imp-1']->id}/streams/freights/replay", ['from' => '2026-05-01', 'to' => '2026-05-20'])->assertSuccessful();
        $this->anHourGoesBy();
        self::assertSame($first['blocks'], $landed()['blocks']);

        $lots = $this->sees($keeper, 'supply.lots', $this->may());
        self::assertSame(['OVER' => ['-10', '3'], 'SOON' => ['21', '100'], 'LATER' => ['386', '400']], array_map(static fn (array $one): array => [$one['days_left'], $one['on_hand']], array_column(self::rowsOf($lots, 'lots'), null, 'lot')));
        $this->eachSeesTheirOwn($treasurer, $keeper);
    }

    /** By the page and by its file. */
    private function eachSeesTheirOwn(User $treasurer, User $keeper): void
    {
        $sells = $this->whoHolds([P::ENTERPRISE_VIEW_COMMERCE, P::SALES_VIEW]);
        $hasNoBank = $this->whoHolds([P::ENTERPRISE_VIEW_TREASURY]);

        foreach ([[$treasurer, 'supply.lots', 403], [$sells, 'supply.lots', 403], [$sells, 'treasury.position', 403], [$keeper, 'treasury.position', 403], [$hasNoBank, 'treasury.position', 403], [$this->stranger, 'supply.lots', 404], [$this->stranger, 'treasury.payouts', 404]] as [$who, $view, $state]) {
            $this->callAs($who, 'GET', "/api/v1/enterprise/views/{$view}?".http_build_query($this->may()))->assertStatus($state);
            $this->callAs($who, 'POST', "/api/v1/enterprise/views/{$view}/file?".http_build_query($this->may()), ['format' => 'csv'] + self::MAY)->assertStatus($state);
        }

        $told = json_encode($this->sees($hasNoBank, 'treasury.payouts', $this->may()));
        self::assertStringNotContainsString('190.000', $told, 'what the bank shows is for who may see it');
        self::assertSame([], $this->callAs($sells, 'GET', '/api/v1/search?q=OVER')->assertOk()->json('data.groups'));
    }

    /** @param  list<string>  $rights */
    private function whoHolds(array $rights): User
    {
        return $this->letInto($this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_EXPORT, ...$rights], [$this->books['ours']->id]), $this->ours);
    }

    /** @return array<string, string> */
    private function may(): array
    {
        return ['companies' => (string) $this->ours->id] + self::MAY;
    }

    private function theyHold(): void
    {
        $order = static fn (string $number, string $total, string $day, string $way): array => ['key' => $number, 'number' => $number, 'placed_at' => $day.'T09:00:00Z', 'state' => 'completed', 'payment_state' => $way === 'cod' ? 'pending' : 'paid', 'pay_way' => $way, 'currency' => 'KWD', 'total' => $total, 'tax' => '0', 'is_tax_inside' => false, 'changed_at' => $day.'T09:05:00Z',
            'order_lines' => [['key' => 'l1', 'product_key' => 'LIGHT', 'sku' => 'LIGHT', 'name' => 'Light article', 'quantity' => 1, 'unit_price' => $total, 'total' => $total]]];
        $charge = static fn (string $key, string $order, string $amount, string $fee): array => ['key' => $key, 'state' => 'captured', 'amount' => $amount, 'captured' => $amount, 'fee' => $fee, 'currency' => 'KWD', 'order_number' => $order, 'made_at' => '2026-05-10T09:01:00Z', 'captured_at' => '2026-05-10T09:01:00Z', 'changed_at' => '2026-05-10T09:01:00Z'];
        $item = static fn (string $kind, string $for, string $amount, string $fee): array => ['key' => 'i-'.$for, 'kind' => $kind, 'for_kind' => $kind === 'cod' ? 'parcel' : 'charge', 'for_key' => $for, 'amount' => $amount, 'fee' => $fee, 'currency' => 'KWD'];
        $parcel = static fn (string $key, string $order, string $amount, string $day, array $as = []): array => $as + ['key' => $key, 'direction' => 'out', 'order_number' => $order, 'state' => 'delivered', 'made_at' => $day.'T06:00:00Z', 'delivered_at' => $day.'T08:00:00Z', 'cod_collected_at' => $day.'T08:00:00Z', 'cod_amount' => $amount, 'cod_currency' => 'KWD', 'currency' => 'KWD', 'changed_at' => $day.'T08:00:00Z'];

        $this->at($this->ours, 'invented_shop', 'store-1', ['orders' => [
            $order('2001', '100', '2026-05-10', 'card'), $order('2002', '60', '2026-05-10', 'card'), $order('2003', '40', '2026-05-10', 'card'), $order('2004', '50', '2026-05-04', 'cod'),
            ...array_map(static fn (int $n): array => $order("210{$n}", '10', '2026-04-30', 'cod'), range(1, 5)),
        ]]);
        $this->at($this->ours, 'invented_pay', 'pay-1', [
            'charges' => [$charge('p-1', '2001', '100', '2'), $charge('p-2', '2002', '60', '1.2'), $charge('p-3', '2003', '40', '0.8')],
            'payouts' => [['key' => 'po-1', 'state' => 'paid', 'made_on' => '2026-05-14', 'expected_on' => '2026-05-15', 'amount' => '196', 'gross' => '200', 'fees' => '4', 'currency' => 'KWD', 'reference' => 'PAY2026', 'changed_at' => '2026-05-14T09:00:00Z',
                'payout_items' => [$item('charge', 'p-1', '100', '2'), $item('charge', 'p-2', '60', '1.2'), $item('charge', 'p-3', '40', '0.8')]]],
        ]);
        $this->at($this->ours, 'invented_carrier', 'car-1', [
            'parcels' => [$parcel('c-4', '2004', '50', '2026-05-05'), ...array_map(static fn (int $n): array => $parcel("d-{$n}", "210{$n}", '10', '2026-05-01', ['cod_payout_key' => 'cod-1']), range(1, 5))],
            'payouts' => [['key' => 'cod-1', 'state' => 'paid', 'made_on' => '2026-05-08', 'expected_on' => '2026-05-09', 'amount' => '45', 'gross' => '50', 'fees' => '5', 'currency' => 'KWD', 'reference' => 'COD2026', 'changed_at' => '2026-05-08T09:00:00Z',
                'payout_items' => array_map(static fn (int $n): array => $item('cod', "d-{$n}", '10', '1'), range(1, 5))]],
        ]);
        $moved = static fn (string $key, string $amount, string $day, string $says): array => ['key' => $key, 'state' => 'booked', 'booked_on' => $day, 'value_on' => $day, 'amount' => $amount, 'currency' => 'KWD', 'kind' => 'transfer', 'reference' => $says, 'changed_at' => $day.'T12:00:00Z'];
        $holds = static fn (string $kind, string $amount): array => ['key' => '2026-05-20/'.$kind, 'at' => '2026-05-20T06:00:00Z', 'kind' => $kind, 'amount' => $amount, 'currency' => 'KWD', 'changed_at' => '2026-05-20T06:00:00Z'];
        $this->at($this->ours, 'invented_bank', 'acc-1', ['movements' => [$moved('m-1', '190', '2026-05-15', 'PAY2026'), $moved('m-2', '45', '2026-05-09', 'COD2026')], 'balances' => [$holds('booked', '1000'), $holds('available', '1000')]]);
        $this->at($this->ours, 'invented_bank', 'acc-2', ['movements' => [], 'balances' => [$holds('booked', '500'), $holds('available', '200'), $holds('restricted', '300')]]);
        $this->at($this->ours, 'invented_imports', 'imp-1', ['freights' => [['key' => 'SEA-1', 'mode' => 'sea', 'state' => 'received', 'booked_on' => '2026-05-02', 'left_on' => '2026-05-05', 'arrived_on' => '2026-05-16', 'cleared_on' => '2026-05-17', 'received_on' => '2026-05-18', 'changed_at' => '2026-05-18T09:00:00Z',
            'freight_lines' => [['key' => 'a', 'sku' => 'LIGHT', 'quantity' => 1000, 'received' => 1000, 'unit_price' => '1', 'currency' => 'KWD'], ['key' => 'b', 'sku' => 'HEAVY', 'quantity' => 500, 'received' => 500, 'unit_price' => '2', 'currency' => 'KWD']],
            'freight_costs' => [['key' => 'f', 'kind' => 'freight', 'amount' => '60', 'currency' => 'KWD', 'by' => 'value', 'is_in_stock_value' => true], ['key' => 'd', 'kind' => 'duty', 'amount' => '100', 'currency' => 'KWD', 'by' => 'value', 'is_in_stock_value' => false]],
        ]]]);
        $counted = static fn (string $lot, string $until, string $pieces): array => ['key' => '2026-05-20/'.$lot, 'on_day' => '2026-05-20', 'place_key' => 'own', 'place_name' => 'Invented store', 'place_kind' => 'own', 'product_key' => 'LIGHT', 'sku' => 'LIGHT', 'lot' => $lot, 'expires_on' => $until, 'on_hand' => $pieces, 'free' => $pieces, 'unit_value' => '1.080', 'currency' => 'KWD', 'changed_at' => '2026-05-20T06:00:00Z'];
        $this->at($this->ours, 'invented_warehouse', 'own', ['stock' => [$counted('OVER', '2026-05-10', '3'), $counted('SOON', '2026-06-10', '100'), $counted('LATER', '2027-06-10', '400')]]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Metrics;

use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Life\SourceDesk;
use App\Domain\Enterprise\Metrics\ReadAsTheRunsSay;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Intelligence\Told\SaysWhoSpeaks;
use App\Domain\Intelligence\Told\Voice;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/**
 * Several sources tell of one company: some of the same thing, some only of a part, and some no longer or not yet. What
 * is one is counted once, what is missing is said beside the figure, and what the others tell stands.
 */
final class AFigureOfManySourcesTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-01-02 09:00:00');
        $this->openTheEnterprise([
            P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_TECHNOLOGY, P::ENTERPRISE_ASSIGN_SOURCES, P::SALES_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_BANK_BALANCES,
        ]);
        $this->sources($this->ours);
        $this->travelTo('2026-06-15 09:00:00');
        $this->everythingIsReadSince('2025-01-01');
    }

    /**
     * Ours had the store to 1 April, the sister to 1 June, and ours has it again. Each reading took all three orders in:
     * 10 of March, 20 of May and 5 of June. Ours sold 10 and 5, the sister 20.
     */
    #[Test]
    public function a_store_that_went_to_a_sister_company_and_back_has_each_order_once(): void
    {
        $orders = ['A' => ['placed_at' => '2026-03-10T10:00:00Z', 'total' => '10'], 'B' => ['placed_at' => '2026-05-10T10:00:00Z', 'total' => '20'], 'C' => ['placed_at' => '2026-06-10T10:00:00Z', 'total' => '5']];
        $first = $this->sources($this->ours)['store'];
        $this->travelTo('2026-03-31 09:00:00');
        $this->orders($first, ['A' => $orders['A']]);
        $there = $this->given($first, $this->ownBooks, '2026-04-01 09:00:00');
        $this->orders($there, ['A' => $orders['A'], 'B' => $orders['B']]);
        $back = $this->given($there, $this->ours, '2026-06-01 09:00:00');
        $this->travelTo('2026-06-15 09:00:00');
        $this->orders($back, $orders);
        $year = ['from' => '2026-01-01', 'to' => '2026-06-15'];

        $this->assertSame(['15.000', '20.000', '35.000', '3'], [
            $this->said('store_sales', $this->ours, ...$year), $this->said('store_sales', $this->ownBooks, ...$year), $this->said('store_sales', [$this->ours, $this->ownBooks], ...$year), $this->said('store_order_count', [$this->ours, $this->ownBooks], ...$year),
        ]);

        // In one company the last row has the last word: an order the store no longer has is none, also where the row before still holds it.
        $this->takeIn($back, 'orders', [['key' => 'A', 'seen_at' => now()->toIso8601String(), 'is_gone' => true]]);
        $this->assertSame('5.000', $this->said('store_sales', $this->ours, ...$year));
    }

    /** The bank account and what came to it: 100 in May, told by the row before and by the one after. */
    #[Test]
    public function what_came_to_an_account_that_was_given_on_came_once(): void
    {
        $bank = $this->sources($this->ours)['bank'];
        $came = [['key' => 'm1', 'state' => 'booked', 'booked_on' => '2026-05-10', 'amount' => '100', 'currency' => 'KWD', 'kind' => 'transfer']];
        $this->travelTo('2026-06-01 09:00:00');
        $this->takeIn($bank, 'movements', $came);
        $there = $this->given($bank, $this->ownBooks, '2026-06-02 09:00:00');
        $this->assertSame('100.000', $this->said('received', $this->ours));
        $this->takeIn($there, 'movements', $came);

        $this->assertSame(['100.000', '0.000', '100.000'], [$this->said('received', $this->ours), $this->said('received', $this->ownBooks), $this->said('received', [$this->ours, $this->ownBooks])]);
    }

    /** The shop's S1 names M1 and M1 names S1, 10 each: one sale. S2 of 30 failed in the shop and was completed as M2: 30 were sold. */
    #[Test]
    public function of_two_orders_that_are_one_sale_the_one_that_was_sold_stays(): void
    {
        $at = $this->sources($this->ours);
        $this->orders($at['store'], ['S1' => ['total' => '10', 'refs' => ['marketplace' => 'M1']], 'S2' => ['total' => '30', 'refs' => ['marketplace' => 'M2'], 'state' => 'failed']]);
        $this->orders($at['storeTwo'], ['M1' => ['total' => '10', 'refs' => ['marketplace' => 'S1']], 'M2' => ['total' => '30']]);
        $this->assertSame(['40.000', '2', '2'], [$this->said('store_sales', $this->ours), $this->said('store_order_count', $this->ours), $this->said('store_orders_placed', $this->ours)]);

        // Tied by a person, and cancelled in the store that was there first.
        $this->orders($at['store'], ['T' => ['total' => '7', 'state' => 'cancelled']]);
        $this->orders($at['storeTwo'], ['U' => ['total' => '7']]);
        $this->tied(['store' => 'T', 'storeTwo' => 'U'], $at);
        $this->assertSame(['47.000', '3', '0'], [$this->said('store_sales', $this->ours), $this->said('store_order_count', $this->ours), $this->said('store_orders_cancelled', $this->ours)]);
    }

    /** One store is believed to 15 May, the other from the 16th. An order of 10 of the 20th stands in both, one of 7 in the second. */
    #[Test]
    public function an_order_stands_for_another_only_on_the_days_its_source_is_believed(): void
    {
        $at = $this->sources($this->ours);
        $day = ['placed_at' => '2026-05-20T10:00:00Z'];
        $this->orders($at['store'], ['A' => $day + ['total' => '10']]);
        $this->orders($at['storeTwo'], ['A' => $day + ['total' => '10'], 'B' => $day + ['total' => '7']]);
        $this->tied(['store' => 'A', 'storeTwo' => 'A'], $at);
        $this->assertSame('17.000', $this->said('store_sales', $this->ours));

        $this->believed(new Voice((int) $this->ours->id, (int) $at['store']->id, null, '2026-05-15', true, 1), new Voice((int) $this->ours->id, (int) $at['storeTwo']->id, '2026-05-16', null, true, 1));
        $this->assertSame(['17.000', '2'], [$this->said('store_sales', $this->ours), $this->said('store_order_count', $this->ours)]);
    }

    /** One sale of 10 in two stores, and each tells that it came back. The return of a sale only one of them tells of stays. */
    #[Test]
    public function what_came_back_of_one_sale_came_back_once(): void
    {
        $at = $this->sources($this->ours);
        $back = static fn (string $key, string $of, string $amount): array => ['key' => $key, 'order_key' => $of, 'kind' => 'return', 'stage' => 'refunded', 'made_at' => '2026-05-21T10:00:00Z', 'currency' => 'KWD', 'amount' => $amount];

        foreach (['store', 'storeTwo'] as $one) {
            $this->orders($at[$one], ['A' => ['total' => '10']]);
            $this->takeIn($at[$one], 'returns', [$back('R', 'A', '10')]);
            $this->takeIn($at[$one], 'charges', [['key' => 'P', 'order_key' => 'A', 'state' => 'captured', 'made_at' => '2026-05-20T10:00:00Z', 'amount' => '10', 'currency' => 'KWD']]);
        }

        $this->tied(['store' => 'A', 'storeTwo' => 'A'], $at);
        $this->assertSame(['10.000', '1', '10.000', '100.00', '10.000'], array_map(fn (string $one): string => $this->said($one, $this->ours), ['store_sales', 'store_returns', 'store_refunded', 'store_return_rate', 'captured']));

        // The second store alone tells what came back of B, although B is the same sale as one of the first.
        $this->orders($at['store'], ['B' => ['total' => '4']]);
        $this->orders($at['storeTwo'], ['B' => ['total' => '4']]);
        $this->takeIn($at['storeTwo'], 'returns', [$back('R2', 'B', '4')]);
        $this->tied(['store' => 'B', 'storeTwo' => 'B'], $at);
        $this->assertSame(['14.000', '2', '14.000'], [$this->said('store_sales', $this->ours), $this->said('store_returns', $this->ours), $this->said('store_refunded', $this->ours)]);
    }

    /** The store ended on 10 February with 10 sold. The second one sold 40 in May, and that is all there was. */
    #[Test]
    public function a_source_that_ended_owes_nothing_of_the_days_after(): void
    {
        $at = $this->sources($this->ours);
        $this->travelTo('2026-02-10 09:00:00');
        $this->orders($at['store'], ['A' => ['placed_at' => '2026-02-01T10:00:00Z', 'total' => '10']]);
        app(SourceDesk::class)->takeBack($at['store']->refresh(), $this->owner);
        $this->travelTo('2026-06-15 09:00:00');
        $this->orders($at['storeTwo'], ['B' => ['total' => '40']]);
        $this->readAsTheRunsSay('orders', [(int) $at['store']->id => [null, '2026-02-10'], (int) $at['storeTwo']->id => [null, '2026-06-15 09:00:00']]);

        $this->assertSame(['40.000', '10.000'], [$this->said('store_sales', $this->ours), $this->said('store_sales', $this->ours, from: '2026-02-01', to: '2026-02-28')]);

        // Read to 1 February only, nine days of it are missing and it is named. What the other tells stands.
        $this->readAsTheRunsSay('orders', [(int) $at['store']->id => [null, '2026-02-01'], (int) $at['storeTwo']->id => [null, '2026-06-15 09:00:00']]);
        $figure = $this->figure('store_sales', $this->ours, from: '2026-02-01', to: '2026-02-28');
        $this->assertSame('estimated', substr(self::inShort($figure), 0, 9));
        // Nobody knows its first day, and so none is named.
        $this->assertStringContainsString('Invented store-1 (until 31 January 2026)', (string) $figure->basisIn('en'));
        $this->assertStringContainsString('Invented store-1 (حتى 31 يناير 2026)', (string) $figure->basisIn('ar'));
        $this->assertSame('40.000', $this->said('store_sales', $this->ours));
    }

    /** The payment company told 6 of April and was handed back on 1 May. The shop tells the 6 as well, and 9 of May nobody else tells. */
    #[Test]
    public function whoever_comes_next_speaks_from_the_day_after_the_first_ended(): void
    {
        $at = $this->sources($this->ours);
        $paid = static fn (string $key, string $day, string $amount): array => ['key' => $key, 'state' => 'captured', 'made_at' => $day.'T10:00:00Z', 'amount' => $amount, 'currency' => 'KWD'];
        $this->travelTo('2026-05-01 09:00:00');
        $this->takeIn($at['gateway'], 'charges', [$paid('p1', '2026-04-10', '6')]);
        app(SourceDesk::class)->takeBack($at['gateway']->refresh(), $this->owner);
        $this->travelTo('2026-06-15 09:00:00');
        $this->takeIn($at['store'], 'charges', [$paid('s1', '2026-04-10', '6'), $paid('s2', '2026-05-10', '9')]);

        $this->assertSame(['6.000', '9.000', '15.000'], [$this->said('captured', $this->ours, from: '2026-04-01', to: '2026-04-30'), $this->said('captured', $this->ours), $this->said('captured', $this->ours, from: '2026-04-01')]);
    }

    /** 100 came to one account in May. Another is known from 10 June on, and a third was never read to its end. */
    #[Test]
    public function a_source_that_is_new_is_named_beside_what_the_others_tell(): void
    {
        $bank = $this->sources($this->ours)['bank'];
        $move = static fn (string $day, string $amount): array => ['key' => $day, 'state' => 'booked', 'booked_on' => $day, 'amount' => $amount, 'currency' => 'KWD', 'kind' => 'transfer'];
        $this->takeIn($bank, 'movements', [$move('2026-05-10', '100')]);
        $account = ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($bank->connect_account_id);
        [$two, $three] = [$this->giveSource($account, $this->ours, 'bank_account', 'acc-2'), $this->giveSource($account, $this->ours, 'bank_account', 'acc-3')];
        $this->takeIn($two, 'movements', [$move('2026-06-10', '5')]);
        $this->takeIn($three, 'movements', [$move('2026-05-11', '900')]);
        $this->readAsTheRunsSay('movements', [(int) $bank->id => [null, '2026-06-15 09:00:00'], (int) $two->id => ['2026-06-10', '2026-06-15 09:00:00'], (int) $three->id => null]);

        $figure = $this->figure('received', $this->ours);
        $this->assertSame('estimated 100.000', self::inShort($figure));
        $this->assertStringContainsString('Invented acc-2 (10 June 2026 – 15 June 2026)', (string) $figure->basisIn('en'));
        $this->assertStringContainsString('Invented acc-2 (10 يونيو 2026 – 15 يونيو 2026)', (string) $figure->basisIn('ar'));
        $this->assertStringContainsString('Not read to its end yet and not in it: Invented acc-3.', (string) $figure->basisIn('en'));
    }

    /** One parcel with 25 to take at the door, told by the hall that packed it and by the carrier that has it. */
    #[Test]
    public function a_parcel_is_told_by_the_carrier_and_its_cash_is_taken_once(): void
    {
        $hall = $this->giveSource($this->accountOf($this->ours, 'invented_hall'), $this->ours, 'warehouse', 'hall-1');

        foreach ([$this->sources($this->ours)['carrier'], $hall] as $one) {
            $this->takeIn($one, 'parcels', [['key' => 'T-900', 'order_key' => 'A', 'direction' => 'out', 'made_at' => '2026-05-20T10:00:00Z', 'state' => 'delivered', 'cod_amount' => '25', 'cod_currency' => 'KWD', 'cod_collected_at' => '2026-05-21T10:00:00Z']]);
            $this->takeIn($one, 'stock', [['key' => 'x', 'on_day' => '2026-01-01', 'place_key' => 'w', 'sku' => 'x', 'on_hand' => '3']]);
        }

        $this->assertSame(['estimated 1', 'estimated 25.000', 'estimated 25.000'], array_map(fn (string $one): string => $this->said($one, $this->ours), ['parcels_sent', 'cod_collected', 'cod_with_carriers']));
        $this->assertStringContainsString('Also told by Invented hall-1', (string) $this->figure('parcels_sent', $this->ours)->basisIn('en'));

        // Each hall holds goods of its own. What a store says of them is the same goods once more.
        $this->takeIn($this->sources($this->ours)['store'], 'stock', [['key' => 'x', 'on_day' => '2026-01-01', 'place_key' => 's', 'sku' => 'x', 'on_hand' => '6']]);
        $this->assertSame('estimated 6', $this->said('stock_with_others', $this->ours));
    }

    /** One platform: 10 spent, 5 clicks, 40 claimed. The other: 90 spent, and neither clicks nor claims. */
    #[Test]
    public function what_one_of_several_does_not_tell_is_said_beside_the_figure(): void
    {
        $at = $this->sources($this->ours);
        $day = ['key' => 'd', 'on_day' => '2026-05-10', 'campaign_key' => 'c', 'currency' => 'KWD'];
        $this->takeIn($at['ads'], 'ad_days', [$day + ['spend' => '10', 'shown' => 1000, 'clicks' => 5, 'children' => ['ad_claims' => [['key' => 'p', 'action' => 'purchase', 'number' => '1', 'value' => '40', 'currency' => 'KWD']]]]]);
        $this->takeIn($at['adsTwo'], 'ad_days', [$day + ['spend' => '90', 'shown' => 9000]]);

        foreach (['ad_spend' => '100.000', 'ad_clicks' => 'estimated 5', 'ad_cost_per_click' => 'estimated 20.000', 'attributed_revenue' => 'estimated 40.000', 'platform_roas' => 'estimated 0.40', 'ad_cost_per_claimed_order' => 'estimated 100.000'] as $one => $said) {
            $this->assertSame($said, $this->said($one, $this->ours), $one);
        }

        $this->assertSame('The clicks are not told for 1 of 2 days.', $this->figure('ad_clicks', $this->ours)->basisIn('en'));
        $this->assertStringContainsString('they tell the whole and not its parts: Invented', (string) $this->figure('platform_roas', $this->ours)->basisIn('en'));

        $this->orders($at['store'], ['A' => ['total' => '30', 'children' => ['order_lines' => [['key' => 'l', 'quantity' => '3', 'total' => '30', 'sku' => 'x']]]]]);
        $this->orders($at['storeTwo'], ['B' => ['total' => '500']]);
        $this->assertSame(['530.000', 'estimated 3', 'estimated 30.000'], array_map(fn (string $one): string => $this->said($one, $this->ours), ['store_sales', 'store_items_sold', 'store_line_sales']));
    }

    #[Test]
    public function what_nobody_tells_is_no_nought(): void
    {
        $at = $this->sources($this->ours);
        $this->takeIn($at['ads'], 'ad_days', [['key' => 'd', 'on_day' => '2026-05-10', 'campaign_key' => 'c', 'currency' => 'KWD', 'shown' => 9000]]);
        $this->takeIn($at['project'], 'service_checks', [['key' => 'c', 'on_day' => '2026-05-10', 'service_key' => 'api', 'name' => 'API', 'watched_seconds' => 1000]]);
        $this->takeIn($at['carrier'], 'stock', [['key' => 'z', 'on_day' => '2026-01-01', 'place_key' => 'w', 'sku' => 'z', 'reserved' => '3']]);
        $this->assertSame('9000', $this->said('ad_impressions', $this->ours));

        foreach (['ad_spend', 'ad_clicks', 'service_seconds_up', 'service_uptime', 'service_calls', 'service_errors', 'stock_with_others', 'stock_with_others_damaged'] as $one) {
            $this->assertStringStartsWith('none: ', $this->said($one, $this->ours), $one);
        }
    }

    /**
     * @param  ConnectSource  $source  a row that is given
     * @return ConnectSource the row of the company it is given to
     */
    private function given(ConnectSource $source, mixed $to, string $at): ConnectSource
    {
        $this->travelTo($at);

        return app(SourceDesk::class)->give($source->refresh(), $to, 'Asia/Kuwait', 'KWD', $this->owner)->refresh();
    }

    /** @param  array<string, array<string, mixed>>  $orders */
    private function orders(ConnectSource $store, array $orders): void
    {
        $this->takeIn($store, 'orders', array_map(static fn (string $key, array $as): array => $as + ['key' => $key, 'number' => $key, 'placed_at' => '2026-05-10T10:00:00Z', 'state' => 'completed', 'currency' => 'KWD', 'total' => '1'], array_keys($orders), $orders));
    }

    /**
     * Written as a person's decision leaves it.
     *
     * @param  array<string, string>  $orders  the key of each store
     * @param  array<string, ConnectSource>  $at
     */
    private function tied(array $orders, array $at): void
    {
        $of = ['legal_entity_id' => $this->ours->id, 'kind' => 'order'];
        $sale = (int) DB::table('fabric_entities')->insertGetId($of + ['created_at' => now(), 'updated_at' => now()]);

        foreach ($orders as $store => $key) {
            DB::table('fabric_entity_links')->insert($of + ['fabric_entity_id' => $sale, 'origin' => 'source:'.$at[$store]->id, 'connect_source_id' => $at[$store]->id, 'key' => $key, 'state' => 'linked',
                'way' => 'person', 'rule' => 'by_hand', 'sureness' => 'certain', 'mark' => str_repeat('0', 32), 'why' => 'Invented', 'decided_by' => $this->owner->id, 'decided_at' => now()]);
        }
    }

    private function believed(Voice ...$voices): void
    {
        $this->app->bind(SaysWhoSpeaks::class, static fn (): SaysWhoSpeaks => new readonly class($voices) implements SaysWhoSpeaks
        {
            /** @param  list<Voice>  $voices */
            public function __construct(private array $voices) {}

            public function of(array $companies, string $fact, string $dataset): array
            {
                return array_values(array_filter($this->voices, static fn (Voice $one): bool => in_array($one->company, $companies, true)));
            }
        });
    }

    /** @param  array<int, array{0: ?string, 1: string}|null>  $read  from when to when each was read whole; none for one that was not to its end */
    private function readAsTheRunsSay(string $dataset, array $read): void
    {
        $at = static fn (?string $moment): ?CarbonImmutable => $moment === null ? null : CarbonImmutable::parse($moment, strlen($moment) > 10 ? 'UTC' : 'Asia/Kuwait');
        $said = array_map(static fn (int $source, ?array $days): Covered => $days === null ? new Covered($source, $dataset, Covered::NEVER) : new Covered($source, $dataset, Covered::WHOLE, $at($days[0]), $at($days[1])), array_keys($read), $read);
        $this->app->forgetScopedInstances();
        $this->app->instance(TellsHowFarASourceGoes::class, new readonly class($said) implements TellsHowFarASourceGoes
        {
            /** @param  list<Covered>  $said */
            public function __construct(private array $said) {}

            public function of(int $source, string $dataset): Covered
            {
                return array_find($this->said, static fn (Covered $one): bool => $one->source === $source) ?? new Covered($source, $dataset, Covered::NOT_READ);
            }

            public function among(array $companies, ?string $dataset = null): array
            {
                return array_values(array_filter($this->said, static fn (Covered $one): bool => $dataset === null || $one->dataset === $dataset));
            }
        });
        $this->app->bind(SaysHowFarItIsRead::class, ReadAsTheRunsSay::class);
    }
}

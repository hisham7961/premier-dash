<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Supply;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GoodsOfTheWorld;
use Tests\TestCase;

/** Suppliers, prices, stores, carriers and returns, each reckoned by hand from what a file or a carrier said. */
final class WhoSuppliesCarriesAndTakesBackTest extends TestCase
{
    use GoodsOfTheWorld;
    use RefreshDatabase;

    private const array ALL = [P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_COMMERCE, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING];

    /** @var array<string, ConnectSource> */
    private array $of;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise(self::ALL);
        $this->of = $this->sources($this->ours);
    }

    #[Test]
    public function a_supplier_is_judged_by_what_came_when_it_was_promised_and_at_which_price(): void
    {
        $this->sixOrders();
        $told = $this->page('suppliers')['blocks'];
        $its = self::cells($told['suppliers'], 'Invented mill');

        // Three of the six due came by their day, five of six came whole, and 1.200 after 1.000 leaves 80 of a hundred.
        $this->assertSame(['50.000000', '83.333333', '80.000000', '71.1'], array_map(static fn (string $of): string => $its[$of]['value'], ['reliability', 'fulfilment', 'price', 'score']));
        $this->assertSame(['estimated', 'unavailable'], [$its['score']['state'], $its['quality']['state']]);
        $lead = self::cells($told['lead'], 'Invented mill');
        $this->assertSame(['9', '9', '14', 5, '9 and 14 days'], [$lead['median']['value'], $lead['shortest']['value'], $lead['longest']['value'], $lead['cases']['value'], self::words($lead['most_between'])]);
    }

    #[Test]
    public function what_was_cheaper_for_the_same_quantity_is_told_with_its_day_and_what_it_would_have_saved(): void
    {
        $this->sixOrders();
        $told = $this->page('buying')['blocks'];
        $this->assertSame(['ABC cost 1.200 KWD the last time. On 1 April 2026 Invented mill gave it for 1.000 KWD with 100 pieces. That would have been 20.000 KWD less.'], self::sentencesOf($told['ask']));
        $this->assertSame('640.000', array_column($told['glance']['tiles'], null, 'key')['worth']['value']['value']);
    }

    #[Test]
    public function an_order_that_came_in_part_is_late_once(): void
    {
        $this->ordered($this->of['table'], 'P-9', '2026-05-01', '2026-05-20', ['state' => 'partly_received', 'received_on' => '2026-05-19'], [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'received' => 40, 'unit_price' => '1'], ['key' => 'b', 'sku' => 'DEF', 'quantity' => 10, 'received' => 0, 'unit_price' => '1']]);
        $told = $this->page('overview')['blocks'];
        $this->assertSame(1, array_column($told['glance']['tiles'], null, 'key')['late']['value']['value']);
        $this->assertCount(1, $told['late']['rows']);
    }

    #[Test]
    public function what_a_store_holds_is_told_by_store_and_a_proposal_names_both_and_moves_nothing(): void
    {
        foreach (['2026-05-18' => [74, 214], '2026-05-31' => [35, 201]] as $day => [$main, $east]) {
            $this->counted($this->of['table'], $day, 'ABC', $main, ['place_key' => 'main', 'place_name' => 'Main']);
            $this->counted($this->of['table'], $day, 'ABC', $east, ['place_key' => 'east', 'place_name' => 'East']);
        }

        $told = $this->page('stores')['blocks'];
        $tiles = array_column($told['glance']['tiles'], null, 'key');
        $this->assertSame(['236', 2], [$tiles['on_hand']['value']['value'], $tiles['stores']['value']['value']]);
        $this->assertSame(['35', '201'], [self::cells($told['stores'], 'Main')['on_hand']['value'], self::cells($told['stores'], 'East')['on_hand']['value']]);
        $this->assertSame('/enterprise/supply/rules', $told['rules']['leads'][0]['link']);
    }

    #[Test]
    public function carriers_are_told_by_what_came_to_an_end_and_nine_parcels_are_not_laid_beside_forty(): void
    {
        $this->parcels('quick', 9, 1, '3');
        $this->parcels('broad', 40, 2, '2');
        $told = $this->page('delivery')['blocks'];
        [$broad, $quick] = [self::cells($told['carriers'], 'broad'), self::cells($told['carriers'], 'quick')];

        // 40 parcels at 2 are 80 for the 39 that arrived; nine at 3 are 27 for eight.
        $this->assertSame(['97.5', '2.0', '2.051', '88.9', '1.0', '3.375'], [$broad['delivered']['value'], $broad['days']['value'], $broad['cost']['value'], $quick['delivered']['value'], $quick['days']['value'], $quick['cost']['value']]);
        $this->assertContains('quick has only 9 parcels that came to an end. Under 30 of a kind nothing is said.', self::sentencesOf($told['not_beside']));
        $this->assertArrayNotHasKey('beside', $told);
        $this->assertSame(2, $told['failures']['bars'][0]['value']['value']);
        // A zone is a word of the carrier that uses it: the same letter is two rows.
        $this->assertCount(2, $told['zones']['rows']);
    }

    #[Test]
    public function two_carriers_with_enough_of_the_same_kind_are_laid_beside_each_other(): void
    {
        $this->parcels('quick', 40, 1, '3');
        $this->parcels('broad', 40, 2, '2');
        $told = $this->page('delivery')['blocks'];
        $this->assertArrayHasKey('beside', $told);
        $this->assertArrayNotHasKey('not_beside', $told);
    }

    #[Test]
    public function how_long_the_own_store_takes_and_what_a_carrier_bills_beside_the_way_are_told_apart(): void
    {
        $this->wentOut($this->of['store'], 'ABC', '2026-05-04', '2026-05-04', 3);
        $placed = CarbonImmutable::parse((string) DB::table('fabric_orders')->value('placed_at'), 'UTC');
        $number = (string) DB::table('fabric_orders')->value('number');
        $parcel = static fn (string $key, ?string $of, CarbonImmutable $made, int $hours): array => [
            'key' => $key, 'direction' => 'out', 'order_number' => $of, 'carrier' => 'quick', 'state' => 'in_transit', 'made_at' => $made->toIso8601ZuluString(), 'picked_at' => $made->addHours($hours)->toIso8601ZuluString(), 'country' => 'KW',
            'price' => '2.500', 'currency' => 'KWD', 'price_parts' => ['handling' => '0.250', 'cash' => '0.500'],
        ];
        $this->takeIn($this->of['carrier'], 'parcels', [$parcel('a', $number, $placed->addHours(5), 2), $parcel('b', null, $placed->addHours(5), 4), $parcel('c', null, $placed->addDay(), 6)]);
        $told = $this->page('delivery')['blocks'];

        // From the order to the parcel is known of one, from the parcel to the carrier of three: two, four and six hours.
        [$week] = $told['packing']['rows'];
        $this->assertSame(['2026-05-04', 3, 2, '5', '4'], [$week['cells']['week'], $week['cells']['parcels']['value'], $week['cells']['most_a_day']['value'], rtrim(rtrim((string) $week['cells']['packed']['value'], '0'), '.'), rtrim(rtrim((string) $week['cells']['handed']['value'], '0'), '.')]);
        $this->assertSame(['1.500', '0.500'], [self::cells($told['charged'], 'cash')['amount']['value'], self::cells($told['charged'], 'cash')['one_parcel']['value']]);
        $this->assertSame('0.750', self::cells($told['charged'], 'handling')['amount']['value']);
    }

    #[Test]
    public function what_came_back_is_told_by_piece_and_what_nobody_said_is_no_nought(): void
    {
        $this->wentOut($this->of['store'], 'ABC', '2026-05-10', '2026-05-11', 4);
        $line = static fn (int $pieces, string $as): array => ['return_lines' => [['key' => 'a', 'line_key' => 'a', 'sku' => 'ABC', 'quantity' => $pieces, 'amount' => (string) ($pieces * 5), 'condition' => $as]]];
        $this->takeIn($this->of['store'], 'returns', [
            ['key' => 'r1', 'order_key' => 'ABC2026-05-10', 'kind' => 'return', 'stage' => 'refunded', 'reason' => 'too_small', 'currency' => 'KWD', 'amount' => '20', 'made_at' => '2026-05-14T09:00:00Z', 'shipping_back' => '1', 'children' => $line(4, 'sellable')],
            ['key' => 'r2', 'order_key' => 'ABC2026-05-11', 'kind' => 'return', 'stage' => 'received', 'reason' => 'broken', 'currency' => 'KWD', 'amount' => '5', 'made_at' => '2026-05-15T09:00:00Z', 'children' => $line(1, 'damaged')],
        ]);
        $told = $this->page('returns')['blocks'];
        $tiles = array_map(static fn (array $one): array => $one['value'], array_column($told['glance']['tiles'], null, 'key'));

        $this->assertSame([2, '80.0', '25.000'], [$tiles['n']['value'], $tiles['sellable']['value'], $tiles['given']['value']]);
        // One of two says what the way back cost: it is a part and is said to be one.
        $this->assertSame(['estimated', '1.000'], [$tiles['back']['state'], $tiles['back']['value']]);
        $this->assertSame('unavailable', $tiles['charged']['state']);
        $row = self::cells($told['articles'], 'ABC');
        $this->assertSame(['5', '4', '1'], [$row['pieces']['value'], $row['sellable']['value'], $row['damaged']['value']]);
    }

    #[Test]
    public function two_companies_with_the_same_numbers_never_mean_each_other(): void
    {
        $this->sixOrders();
        $theirs = $this->sources($this->theirs);
        $this->ordered($theirs['table'], 'P-1', '2026-01-01', '2026-01-11', ['received_on' => '2026-01-10', 'state' => 'received', 'supplier_name' => 'Hidden mill'], [['key' => 'a', 'sku' => 'ABC', 'quantity' => 7, 'received' => 7, 'unit_price' => '9.000']]);
        $this->linked($this->theirs);

        foreach (['suppliers', 'buying', 'overview', 'stores', 'delivery', 'returns', 'consignments'] as $view) {
            $this->assertStringNotContainsString('Hidden mill', (string) json_encode($this->page($view)), $view);
            $this->assertStringNotContainsString('Invented mill', (string) json_encode($this->page($view, ['companies' => (string) $this->theirs->id, 'currency' => null], $this->stranger)), $view);
        }

        $row = self::cells($this->page('buying', ['companies' => (string) $this->theirs->id, 'currency' => null], $this->stranger)['blocks']['articles'], 'ABC');
        $this->assertSame(['9.000', 1], [$row['last_price']['value'], $row['times']['value']]);
    }

    #[Test]
    public function what_hangs_on_a_supplier_leads_to_the_page_of_continuity_for_whoever_may_open_it(): void
    {
        $this->sixOrders();
        $this->assertArrayNotHasKey('hangs_on', $this->page('suppliers')['blocks']);
        $person = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS, ...self::ALL], [$this->books['ours']->id]);
        $this->assertSame(['/enterprise/excellence/hangs-on?entity='.$this->ours->id], array_column($this->page('suppliers', by: $person)['blocks']['hangs_on']['leads'], 'link'));
    }

    #[Test]
    public function without_the_right_to_prices_no_price_is_told_anywhere_and_the_closed_part_is_named(): void
    {
        $this->sixOrders();
        $person = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_SUPPLY], [$this->books['ours']->id]);
        $told = $this->page('suppliers', by: $person);
        $this->assertStringNotContainsString('1.200', (string) json_encode($told));
        $this->assertNotSame([], $told['withheld']);
        $this->actingAs($person)->getJson('/api/v1/enterprise/views/supply.buying?companies='.$this->ours->id)->assertForbidden();
    }

    #[Test]
    public function an_amount_without_a_rate_is_no_nought_and_nobody_adds_it(): void
    {
        $this->parcels('broad', 40, 2, '2', 'XAF');
        $row = self::cells($this->page('delivery')['blocks']['carriers'], 'broad');
        $this->assertNotSame('0.000', $row['cost']['value'] ?? null);
        $this->assertSame([40, '97.5'], [$row['parcels']['value'], $row['delivered']['value']]);
    }

    #[Test]
    public function a_parcel_of_the_night_before_the_month_in_kuwait_is_of_the_month_before(): void
    {
        $at = static fn (string $when): array => ['made_at' => $when, 'state' => 'in_transit', 'direction' => 'out', 'carrier' => 'broad', 'country' => 'KW', 'price' => '1', 'currency' => 'KWD'];
        // 20:59 of 30 April in Greenwich is one minute before midnight here.
        $this->takeIn($this->of['carrier'], 'parcels', [['key' => 'a', ...$at('2026-04-30T20:59:00Z')], ['key' => 'b', ...$at('2026-04-30T21:01:00Z')], ['key' => 'c', ...$at('2026-05-31T20:59:00Z')], ['key' => 'd', ...$at('2026-05-31T21:01:00Z')]]);
        $this->assertSame(2, self::cells($this->page('delivery')['blocks']['carriers'], 'broad')['parcels']['value']);
    }

    #[Test]
    public function a_month_with_three_hundred_thousand_parcels_is_told_in_time(): void
    {
        $this->parcels('broad', 1, 2, '2');
        $columns = array_values(array_diff(DB::getSchemaBuilder()->getColumnListing('fabric_parcels'), ['id', 'key', 'order_number', 'carrier']));
        $list = implode(', ', array_map(static fn (string $one): string => "\"{$one}\"", $columns));
        DB::insert("insert into fabric_parcels (key, order_number, carrier, {$list}) select 'n' || n, 'n' || n, (array['broad', 'quick', 'third'])[1 + n % 3], {$list} from fabric_parcels cross join generate_series(1, 300000) n where fabric_parcels.connect_source_id = ?", [$this->of['carrier']->id]);
        DB::statement('analyze fabric_parcels');
        $this->page('suppliers');
        $began = microtime(true);
        $told = $this->page('delivery');
        $first = microtime(true) - $began;
        $began = microtime(true);
        $this->page('delivery');
        [$kept, $all] = [microtime(true) - $began, array_sum(array_map(static fn (array $row): int => $row['cells']['parcels']['value'], $told['blocks']['carriers']['rows']))];

        $this->assertSame(300_001, $all);
        // The budget is two seconds, and 700 ms kept. The machine of a test is shared by many, so it is given three times that.
        $this->assertLessThan(6.0, $first, 'The page of parcels is too slow.');
        $this->assertLessThan(2.1, $kept, 'The kept page of parcels is too slow.');
    }

    /** One a month from January on: two came four days late, three a day early, and the last is due since 28 May. */
    private function sixOrders(): void
    {
        foreach ([1, 2, 3, 4, 5] as $n) {
            $this->ordered($this->of['table'], "P-{$n}", "2026-0{$n}-01", "2026-0{$n}-11", ['received_on' => $n < 3 ? "2026-0{$n}-15" : "2026-0{$n}-10", 'state' => 'received'], [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'received' => 100, 'unit_price' => $n < 5 ? '1.000' : '1.200']]);
        }

        $this->ordered($this->of['table'], 'P-6', '2026-05-20', '2026-05-28', [], [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'received' => 0, 'unit_price' => '1.200']]);
        $this->linked();
    }

    /** So many parcels of one carrier, all but the first delivered after so many days, that one came back. */
    private function parcels(string $carrier, int $many, int $days, string $price, string $currency = 'KWD'): void
    {
        $at = CarbonImmutable::parse('2026-05-05 09:00', 'Asia/Kuwait');
        $there = $at->addDays($days)->utc()->toIso8601ZuluString();
        $this->takeIn($this->of['carrier'], 'parcels', array_map(static fn (int $n): array => [
            'key' => $carrier.$n, 'direction' => 'out', 'order_number' => $carrier.$n, 'carrier' => $carrier, 'service' => 'express', 'state' => $n === 0 ? 'returned' : 'delivered', 'made_at' => $at->utc()->toIso8601ZuluString(), 'delivered_at' => $n === 0 ? null : $there, 'first_try_at' => $there,
            'promised_on' => $at->addDays(2)->toDateString(), 'country' => 'KW', 'zone' => 'A', 'charged_grams' => 1000, 'price' => $price, 'currency' => $currency, 'tries' => 1, 'failure' => $n === 0 ? 'nobody_home' : null,
        ], range(0, $many - 1)));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Fabric;

use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FabricWorld;
use Tests\TestCase;

/** What is not an amount is turned down with a reason, and never becomes a nought, a guess or somebody else's page. */
final class ARowIsReadStrictlyTest extends TestCase
{
    use FabricWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-10 09:00:00');
        $this->openTheFabric();
    }

    /** @return array<string, array{array<string, mixed>, string, string}> */
    public static function broken(): array
    {
        return [
            'words for an amount' => [['total' => 'free'], 'not_an_amount', 'total'],
            'a stroke for an amount' => [['tax' => '-'], 'not_an_amount', 'tax'],
            'an amount with a separator nobody told of' => [['total' => '1,234.50'], 'not_an_amount', 'total'],
            'an amount with its currency beside it' => [['total' => '12 KWD'], 'not_an_amount', 'total'],
            'a yes for an amount' => [['total' => true], 'not_an_amount', 'total'],
            'a list for an amount' => [['total' => ['12']], 'not_an_amount', 'total'],
            'an amount no column holds' => [['total' => '123456789012345'], 'too_large', 'total'],
            'nothing for what has to be there' => [['total' => ''], 'field_missing', 'total'],
            'a state nobody described' => [['state' => 'pending'], 'word_unknown', 'state'],
            'a day for a moment' => [['placed_at' => '2026-03-02'], 'not_a_moment', 'placed_at'],
            'a month that is none' => [['placed_at' => '2026-13-02T10:00:00Z'], 'not_a_moment', 'placed_at'],
            'the name of a country' => [['country' => 'Kuwait'], 'not_a_country', 'country'],
            'the sign of a currency' => [['currency' => 'KD'], 'not_a_currency', 'currency'],
            'a map in a map' => [['refs' => ['invoice' => ['7']]], 'not_a_map', 'refs'],
            'maybe' => [['is_test' => 'maybe'], 'not_a_flag', 'is_test'],
        ];
    }

    #[Test]
    #[DataProvider('broken')]
    public function a_row_that_breaks_its_dataset_is_turned_down_and_holds_up_nobody(array $values, string $why, string $field): void
    {
        $taken = $this->takeIn($this->shop, 'orders', [$this->order('1'), $this->order('2', values: $values), $this->order('3')]);
        self::assertSame([3, 2, [['key' => '2', 'why' => $why, 'field' => $field]]], [$taken->seen, $taken->fresh, $taken->refused]);
        self::assertNull($this->fact($this->shop, 'orders', '2'));
    }

    #[Test]
    public function a_broken_part_turns_the_whole_row_down_and_says_which(): void
    {
        $lines = static fn (array ...$lines): array => ['order_lines' => $lines];
        $taken = $this->takeIn($this->shop, 'orders', [
            $this->order('1', children: $lines(['key' => 'a', 'quantity' => 'two'])),
            $this->order('2', children: $lines(['key' => 'a', 'quantity' => 1], ['key' => 'a', 'quantity' => 1])),
            $this->order('3', children: $lines(['quantity' => 1])),
            $this->order('4', children: ['payout_items' => []]),
        ]);
        self::assertSame([['not_a_number', 'order_lines.quantity'], ['key_twice', 'order_lines.key'], ['key_missing', 'order_lines.key'], ['part_unknown', 'payout_items']], array_map(static fn (array $one): array => [$one['why'], $one['field']], $taken->refused));
        self::assertSame(0, DB::table('fabric_records')->where('legal_entity_id', $this->ours->id)->count());
    }

    #[Test]
    public function what_was_not_told_is_not_a_nought(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order(values: ['tax' => '', 'reduction' => null, 'shipping' => '0', 'is_first_order' => null]));
        $fact = $this->fact($this->shop, 'orders', '1001');
        self::assertSame([null, null, '0.000000', null], [$fact->tax, $fact->reduction, $fact->shipping, $fact->is_first_order]);
        self::assertArrayNotHasKey('tax', json_decode(DB::table('fabric_records')->where('legal_entity_id', $this->ours->id)->value('body'), true));
    }

    #[Test]
    public function a_number_of_the_thing_is_never_taken_for_a_telephone(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order(values: ['number' => '0000012345678'], children: ['order_lines' => [['key' => 'a', 'sku' => '009651234567', 'barcode' => '00012345678905', 'quantity' => 1]]]));
        $line = DB::table('fabric_order_lines')->where('legal_entity_id', $this->ours->id)->sole();
        self::assertSame(['0000012345678', '009651234567', '00012345678905'], [$this->fact($this->shop, 'orders', '1001')->number, $line->sku, $line->barcode]);
    }

    #[Test]
    public function an_amount_is_in_the_currency_of_its_row_or_of_its_source_or_it_is_none(): void
    {
        $silent = $this->sourceOf($this->ours, 'silent', ['currency' => null]);
        $charge = static fn (array $values): Row => new Row('c1', CarbonImmutable::parse('2026-03-02T10:00:00Z'), ['state' => 'captured', 'amount' => '5', 'made_at' => '2026-03-02T10:00:00Z', ...$values]);

        self::assertSame([['key' => 'c1', 'why' => 'currency_unknown', 'field' => 'currency']], $this->takeIn($silent, 'charges', $charge([]))->refused);
        self::assertSame([], $this->takeIn($silent, 'charges', $charge(['currency' => 'aed']))->refused);
        self::assertSame('AED', $this->fact($silent, 'charges', 'c1')->currency);
        $this->takeIn($this->shop, 'charges', $charge([]));
        self::assertSame('KWD', $this->fact($this->shop, 'charges', 'c1')->currency);

        // What a movement was in before it was exchanged is in another currency by its nature: that of the account says nothing.
        $movement = new Row('m1', null, ['state' => 'booked', 'booked_on' => '2026-03-02', 'amount' => '-30.100', 'kind' => 'card', 'original_amount' => '-98.50']);
        self::assertSame([['key' => 'm1', 'why' => 'currency_unknown', 'field' => 'original_currency']], $this->takeIn($this->shop, 'movements', $movement)->refused);
    }

    #[Test]
    public function an_amount_is_kept_as_it_was_told_to_its_last_digit(): void
    {
        $cost = new Row('1', null, ['on_day' => '2026-03-02', 'service' => 'Invented cloud', 'category' => 'compute', 'kind' => 'usage', 'currency' => 'USD', 'amount' => '0.0000123450', 'used' => 1.0E-5]);
        $this->takeIn($this->shop, 'cost_lines', $cost);
        $fact = $this->fact($this->shop, 'cost_lines', '1');
        self::assertSame(['0.000012', '0.00001000'], [$fact->amount, $fact->used]);
        self::assertSame('0.000012345', json_decode(DB::table('fabric_records')->where('legal_entity_id', $this->ours->id)->value('body'), true)['amount']);
    }

    #[Test]
    public function a_moment_counts_for_the_day_of_the_company_and_a_day_for_the_day_that_was_told(): void
    {
        // Half past ten in the evening in London is the next day in Kuwait. Without a zone it is told by the clock of the source.
        $abroad = $this->sourceOf($this->ours, 'abroad', ['zone' => 'America/Los_Angeles']);
        $this->takeIn($this->shop, 'orders', $this->order(values: ['placed_at' => '2026-03-02T22:30:00+00:00']));
        $this->takeIn($abroad, 'orders', $this->order(values: ['placed_at' => '2026-03-02 22:30:00']));
        self::assertSame(['2026-03-03', '2026-03-03'], [$this->fact($this->shop, 'orders', '1001')->on_day, $this->fact($abroad, 'orders', '1001')->on_day]);
        self::assertSame('2026-03-03 06:30:00+00', $this->fact($abroad, 'orders', '1001')->placed_at);

        $this->takeIn($abroad, 'ad_days', new Row('d', null, ['on_day' => '2026-03-02', 'campaign_key' => 'c', 'spend' => '1']));
        self::assertSame('2026-03-02', $this->fact($abroad, 'ad_days', 'd')->on_day);
    }

    #[Test]
    public function a_clock_that_is_ahead_does_not_shut_out_what_comes_after_it(): void
    {
        $taken = $this->takeIn($this->shop, 'orders', $this->order(seen: '2036-03-02T10:00:00Z'));
        self::assertSame([['key' => '1001', 'why' => 'moment_ahead', 'field' => 'seen_at']], $taken->refused);
    }

    #[Test]
    public function a_source_that_was_given_away_meanwhile_brings_nothing_in(): void
    {
        $scope = $this->shop->asScope('invented');
        ConnectSource::query()->withoutLegalEntityScope()->whereKey($this->shop->id)->update(['state' => ConnectSource::ENDED, 'ended_at' => now(), 'ended_why' => 'given_back']);
        $taken = $this->app->make(TakesFactsIn::class)->take($scope, 'orders', [$this->order()], new Taking('full', 'invented', 1));
        self::assertSame([0, 'source_not_given'], [$taken->fresh, $taken->refused[0]['why']]);
        self::assertSame(0, DB::table('fabric_records')->where('legal_entity_id', $this->ours->id)->count());
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>, string, string}> */
    public static function atTheEdge(): array
    {
        return [
            'an amount that is rounded up to a digit more' => [['total' => '99999999999999.9999999'], [], 'too_large', 'total'],
            'a quantity that is' => [[], ['order_lines' => [['key' => 'a', 'quantity' => '99999999999999.99999']]], 'too_large', 'order_lines.quantity'],
            'parts that are no list' => [[], ['order_lines' => null], 'not_a_list', 'order_lines'],
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $children
     */
    #[Test]
    #[DataProvider('atTheEdge')]
    public function what_no_column_holds_is_turned_down_alone(array $values, array $children, string $why, string $field): void
    {
        $taken = $this->takeIn($this->shop, 'orders', [$this->order('1'), $this->order('2', values: $values, children: $children), $this->order('3')]);
        self::assertSame([2, [['key' => '2', 'why' => $why, 'field' => $field]]], [$taken->fresh, $taken->refused]);
    }

    #[Test]
    public function the_largest_amount_a_column_holds_goes_in(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order('1', values: ['total' => '-99999999999999.999999']));
        self::assertSame('-99999999999999.999999', $this->fact($this->shop, 'orders', '1')->total);
    }

    #[Test]
    public function a_state_from_no_year_of_ours_is_turned_down_alone(): void
    {
        foreach ([CarbonImmutable::create(0, 1, 1), CarbonImmutable::create(-5, 1, 1), CarbonImmutable::create(1899, 12, 31)] as $nth => $at) {
            $taken = $this->takeIn($this->shop, 'orders', [$this->order("a{$nth}"), new Row("b{$nth}", $at, $this->order()->values)]);
            self::assertSame([1, 'not_a_moment', 'seen_at'], [$taken->fresh, $taken->refused[0]['why'], $taken->refused[0]['field']]);
        }
    }

    #[Test]
    public function a_number_that_cannot_be_one_does_not_hold_up_a_whole_reading(): void
    {
        $whole = $this->days('2026-03-01', '2026-03-09');
        $this->takeIn($this->shop, 'orders', [$this->order('1'), $this->order('2')]);
        $taken = $this->takeIn($this->shop, 'orders', [$this->order('1'), new Row("\xff\xfe", null, $this->order()->values), new Row("a\0b", null, $this->order()->values)], Taking::FULL, $whole);
        self::assertSame([1, 1, ['key_not_usable', 'key_not_usable']], [$taken->same, $taken->gone, array_column($taken->refused, 'why')]);
        self::assertNotNull($this->fact($this->shop, 'orders', '2')->gone_at);
    }

    #[Test]
    public function a_day_no_month_has_is_no_moment_either(): void
    {
        foreach (['2026-02-31T10:00:00Z', '2026-06-31 10:00', '2025-02-29T10:00:00+03:00'] as $said) {
            self::assertSame([['key' => '1', 'why' => 'not_a_moment', 'field' => 'placed_at']], $this->takeIn($this->shop, 'orders', $this->order('1', values: ['placed_at' => $said]))->refused);
        }

        self::assertSame([], $this->takeIn($this->shop, 'orders', $this->order('1', values: ['placed_at' => '2028-02-29T10:00:00Z']))->refused);
    }

    #[Test]
    public function what_was_paid_out_or_is_to_be_collected_is_not_given_a_currency_by_guess(): void
    {
        $parcel = static fn (array $values): Row => new Row('p', null, ['direction' => 'out', 'state' => 'made', 'made_at' => '2026-03-02T09:00:00Z', 'cod_amount' => '100', ...$values]);
        self::assertSame([['key' => 'p', 'why' => 'currency_unknown', 'field' => 'cod_currency']], $this->takeIn($this->shop, 'parcels', $parcel(['price' => '20', 'currency' => 'SAR']))->refused);
        self::assertSame([], $this->takeIn($this->shop, 'parcels', $parcel(['price' => '2', 'currency' => 'KWD']))->refused);
        self::assertSame('KWD', $this->fact($this->shop, 'parcels', 'p')->cod_currency);

        $charge = new Row('c', null, ['state' => 'captured', 'amount' => '100', 'currency' => 'SAR', 'made_at' => '2026-03-02T09:00:00Z', 'paid_amount' => '97']);
        self::assertSame('paid_currency', $this->takeIn($this->shop, 'charges', $charge)->refused[0]['field']);
        self::assertSame([], $this->takeIn($this->shop, 'charges', new Row('c', null, [...$charge->values, 'paid_currency' => 'SAR']))->refused);
    }

    #[Test]
    public function the_parts_of_a_price_are_amounts_and_none_takes_the_place_of_another(): void
    {
        $parcel = fn (array $parts): array => $this->takeIn($this->shop, 'parcels', new Row('p', null, ['direction' => 'out', 'state' => 'made', 'made_at' => '2026-03-02T09:00:00Z', 'price' => '4', 'price_parts' => $parts]))->refused;
        self::assertSame(['not_an_amount', 'not_an_amount', 'name_twice'], [$parcel(['way' => 'free'])[0]['why'], $parcel(['tax' => '1,250.00'])[0]['why'], $parcel(['Fuel surcharge' => '1.5', 'fuel_surcharge' => '1.5'])[0]['why']]);
        self::assertSame([], $parcel(['Fuel surcharge' => '1.50', 'way' => 2.5]));
        self::assertEquals(['fuel_surcharge' => '1.5', 'way' => '2.5'], json_decode($this->fact($this->shop, 'parcels', 'p')->price_parts, true));

        // Of names that are not of amounts, the same said twice is one.
        self::assertSame('name_twice', $this->takeIn($this->shop, 'orders', $this->order('1', values: ['refs' => ['Invoice' => 'A1', 'invoice' => 'A2']]))->refused[0]['why']);
        self::assertSame([], $this->takeIn($this->shop, 'orders', $this->order('1', values: ['refs' => ['Invoice' => 'A1', 'invoice' => 'A1']]))->refused);
    }

    #[Test]
    public function one_number_is_one_thing_whatever_space_stands_around_it(): void
    {
        $taken = $this->takeIn($this->shop, 'orders', [$this->order('1001'), $this->order("1001\u{A0}"), $this->order("\u{200F} 1001 "), $this->order('A 7'), $this->order("A\u{A0}7")]);
        self::assertSame([2, 3], [$taken->fresh, $taken->same]);
        $this->assertTaken(['same' => 1, 'gone' => 1], $this->takeIn($this->shop, 'orders', [$this->order("1001\u{A0}")], Taking::FULL, $this->days('2026-03-01', '2026-03-09')));
    }
}

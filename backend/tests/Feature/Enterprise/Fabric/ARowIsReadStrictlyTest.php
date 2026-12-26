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
}

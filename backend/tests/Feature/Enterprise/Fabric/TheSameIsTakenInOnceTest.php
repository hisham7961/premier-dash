<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Fabric;

use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Contracts\TellsWhatHappened;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FabricWorld;
use Tests\TestCase;

/** One thing at a source is one fact here, however often, in whatever order and by whichever way it is told. */
final class TheSameIsTakenInOnceTest extends TestCase
{
    use FabricWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-10 09:00:00');
        $this->openTheFabric();
    }

    #[Test]
    public function the_same_page_twice_is_one_fact_one_state_and_one_event(): void
    {
        $this->assertTaken(['fresh' => 1], $this->takeIn($this->shop, 'orders', $this->order()));
        $before = $this->everything();
        $this->travelTo('2026-03-11 09:00:00');

        // By a poll, by a message, in a file and as a repair: the same is the same.
        foreach ([Taking::INCREMENTAL, Taking::MESSAGE, Taking::FILE, Taking::RECONCILE, Taking::REPLAY, Taking::FULL] as $mode) {
            $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', $this->order(), $mode));
        }

        // An amount with idle noughts is the same amount, and a message that gives no moment tells nothing new.
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', $this->order(seen: null, values: ['goods' => 10, 'shipping' => 2.5, 'total' => '12.5000']), Taking::MESSAGE));
        self::assertEquals($before, $this->everything());
        self::assertCount(1, $this->heard);
        self::assertTrue($this->heard[0]->isNew());
        self::assertSame('12.500000', $this->fact($this->shop, 'orders', '1001')->total);
    }

    /** @return array<string, array{list<int>}> */
    public static function orders(): array
    {
        return ['as they happened' => [[0, 1, 2]], 'the last first' => [[2, 1, 0]], 'the middle last' => [[0, 2, 1]], 'the first in between' => [[1, 0, 2]]];
    }

    #[Test]
    #[DataProvider('orders')]
    public function in_whatever_order_the_pages_come_the_newest_state_stands_and_each_state_is_kept_once(array $order): void
    {
        $pages = [
            $this->order(),
            $this->order(seen: '2026-03-03T10:00:00Z', values: ['state' => 'confirmed']),
            $this->order(seen: '2026-03-04T10:00:00Z', values: ['state' => 'shipped', 'shipping' => '0', 'total' => '10'], children: ['order_lines' => [['key' => 'b', 'sku' => 'XYZ', 'quantity' => 1, 'total' => '10']]]),
        ];

        foreach ([...$order, ...$order] as $nth) {
            $this->takeIn($this->shop, 'orders', $pages[$nth]);
        }

        $fact = $this->fact($this->shop, 'orders', '1001');
        self::assertSame(['shipped', '10.000000', '2026-03-02'], [$fact->state, $fact->total, $fact->on_day]);
        self::assertSame(['XYZ'], DB::table('fabric_order_lines')->where('legal_entity_id', $this->ours->id)->pluck('sku')->all());
        $records = DB::table('fabric_records')->where('legal_entity_id', $this->ours->id)->get();
        self::assertCount(3, $records);
        self::assertCount(3, $records->unique('digest'));
        self::assertSame([$fact->fabric_record_id], $records->where('is_last', true)->pluck('id')->all());
    }

    #[Test]
    public function an_older_state_that_comes_late_is_kept_and_changes_nothing_that_stands(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order(seen: '2026-03-04T10:00:00Z', values: ['state' => 'shipped']));
        $stands = $this->fact($this->shop, 'orders', '1001');
        $this->assertTaken(['older' => 1], $this->takeIn($this->shop, 'orders', $this->order(seen: '2026-03-03T10:00:00Z', values: ['state' => 'confirmed'])));

        self::assertEquals($stands, $this->fact($this->shop, 'orders', '1001'));
        self::assertSame([[1, true], [2, false]], $this->states($this->shop, 'orders', '1001'));
        self::assertCount(1, $this->heard, 'an old state is no news');
    }

    #[Test]
    public function a_state_that_was_told_again_holds_against_one_from_in_between(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order(seen: '2026-03-02T10:00:00Z'));
        // Nothing we keep has changed, and still the source stood by it two days later.
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', $this->order(seen: '2026-03-04T10:00:00Z')));
        $this->assertTaken(['older' => 1], $this->takeIn($this->shop, 'orders', $this->order(seen: '2026-03-03T10:00:00Z', values: ['state' => 'confirmed'])));

        $fact = $this->fact($this->shop, 'orders', '1001');
        self::assertSame(['placed', 3], [$fact->state, $fact->revision]);
        self::assertSame([[1, false], [2, false], [3, true]], $this->states($this->shop, 'orders', '1001'));
    }

    #[Test]
    public function two_states_of_one_moment_contradict_each_other_and_the_later_one_stands(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order());
        $this->assertTaken(['changed' => 1], $this->takeIn($this->shop, 'orders', $this->order(values: ['state' => 'cancelled', 'total' => '0'])));
        self::assertSame('cancelled', $this->fact($this->shop, 'orders', '1001')->state);
        self::assertCount(1, $this->clashes);
        self::assertSame(['state', 'total'], $this->clashes[0]->fields);
        self::assertNotSame($this->clashes[0]->earlierRecord, $this->clashes[0]->laterRecord);

        // The first of them once more, out of a page that was asked for again: it was heard already.
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', $this->order()));
        self::assertSame('cancelled', $this->fact($this->shop, 'orders', '1001')->state);
        // Where the span is read to compare, what the source says now is what holds.
        $this->assertTaken(['changed' => 1], $this->takeIn($this->shop, 'orders', $this->order(), Taking::RECONCILE));
        self::assertSame('placed', $this->fact($this->shop, 'orders', '1001')->state);
    }

    #[Test]
    public function without_a_moment_of_the_source_the_one_that_comes_later_holds(): void
    {
        $price = static fn (string $price): Row => new Row('v1', null, ['product_key' => 'p1', 'state' => 'live', 'price' => $price]);
        $this->takeIn($this->shop, 'listings', [$price('5'), $price('4'), $price('5')]);
        self::assertSame([[1, false], [2, false], [3, true]], $this->states($this->shop, 'listings', 'v1'));
        self::assertSame(['5.000000', 'KWD'], [$this->fact($this->shop, 'listings', 'v1')->price, $this->fact($this->shop, 'listings', 'v1')->currency]);

        // A page that is played again brings no older price back.
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'listings', $price('4'), Taking::REPLAY));
        self::assertSame('5.000000', $this->fact($this->shop, 'listings', 'v1')->price);
    }

    #[Test]
    public function the_parts_change_with_their_parent_and_a_row_that_is_silent_of_them_leaves_them(): void
    {
        $line = static fn (string $key, string $sku, int $quantity): array => ['key' => $key, 'sku' => $sku, 'quantity' => $quantity];
        $this->takeIn($this->shop, 'orders', $this->order(children: ['order_lines' => [$line('a', 'ABC', 2), $line('b', 'DEF', 1)]]));
        $kept = DB::table('fabric_order_lines')->where('legal_entity_id', $this->ours->id)->where('key', 'b')->value('id');
        $this->takeIn($this->shop, 'orders', $this->order(seen: '2026-03-03T10:00:00Z', children: ['order_lines' => [$line('b', 'DEF', 3), $line('c', 'GHI', 1)]]));
        $lines = fn (): array => DB::table('fabric_order_lines')->where('legal_entity_id', $this->ours->id)->orderBy('key')->get()->map(static fn (object $one): array => [$one->key, $one->quantity])->all();
        self::assertSame([['b', '3.0000'], ['c', '1.0000']], $lines());
        self::assertSame($kept, DB::table('fabric_order_lines')->where('legal_entity_id', $this->ours->id)->where('key', 'b')->value('id'));

        // A message speaks of the order and not of its lines: they are not told to be gone, and it says nothing new.
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', $this->order(seen: '2026-03-03T10:00:00Z', children: []), Taking::MESSAGE));
        $this->assertTaken(['changed' => 1], $this->takeIn($this->shop, 'orders', $this->order(seen: '2026-03-04T10:00:00Z', values: ['state' => 'shipped'], children: []), Taking::MESSAGE));
        self::assertCount(2, $lines());
        // One that says there are none does.
        $this->takeIn($this->shop, 'orders', $this->order(seen: '2026-03-05T10:00:00Z', children: ['order_lines' => []]));
        self::assertSame([], $lines());
    }

    #[Test]
    public function what_is_missing_from_a_whole_span_is_gone_and_only_there(): void
    {
        foreach ([$this->shop, $this->other, $this->strange] as $source) {
            $this->takeIn($source, 'orders', [
                $this->order('1', values: ['placed_at' => '2026-03-01T12:00:00Z']), $this->order('2', values: ['placed_at' => '2026-03-02T12:00:00Z']), $this->order('3', values: ['placed_at' => '2026-03-03T12:00:00Z']),
            ]);
        }

        $taken = $this->takeIn($this->shop, 'orders', [$this->order('1', values: ['placed_at' => '2026-03-01T12:00:00Z'])], Taking::RECONCILE, $this->days('2026-03-01', '2026-03-02'));
        $this->assertTaken(['same' => 1, 'gone' => 1], $taken);
        self::assertSame(1, $taken->seen);
        self::assertSame([null, false, null], [$this->fact($this->shop, 'orders', '1')->gone_at, $this->fact($this->shop, 'orders', '2')->gone_at === null, $this->fact($this->shop, 'orders', '3')->gone_at]);
        self::assertSame('12.500000', $this->fact($this->shop, 'orders', '2')->total, 'what it was stays');
        self::assertSame(1, DB::table('fabric_orders')->whereIn('legal_entity_id', [$this->ours->id, $this->theirs->id])->whereNotNull('gone_at')->count());
        self::assertTrue($this->heard[count($this->heard) - 1]->isGone);

        // Once more is nothing more, and one that is read again is not gone any longer, though its own moment is an old one.
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', [$this->order('1', values: ['placed_at' => '2026-03-01T12:00:00Z'])], Taking::RECONCILE, $this->days('2026-03-01', '2026-03-02')));
        $this->assertTaken(['changed' => 1], $this->takeIn($this->shop, 'orders', $this->order('2', values: ['placed_at' => '2026-03-02T12:00:00Z'])));
        self::assertNull($this->fact($this->shop, 'orders', '2')->gone_at);
        self::assertSame([[1, false], [2, false], [3, true]], $this->states($this->shop, 'orders', '2'));
    }

    #[Test]
    public function the_days_of_a_whole_span_are_those_of_the_source(): void
    {
        $abroad = $this->sourceOf($this->ours, 'abroad', ['zone' => 'America/Los_Angeles']);
        // The first of March in Los Angeles at nine in the evening is the second in Kuwait.
        $this->takeIn($abroad, 'orders', [$this->order('1', values: ['placed_at' => '2026-03-02T05:00:00Z'])]);
        self::assertSame('2026-03-02', $this->fact($abroad, 'orders', '1')->on_day);

        // Everything of its second of March does not speak of it.
        $this->assertTaken([], $this->takeIn($abroad, 'orders', [], Taking::RECONCILE, $this->days('2026-03-02', '2026-03-02')));
        $this->assertTaken(['gone' => 1], $this->takeIn($abroad, 'orders', [], Taking::RECONCILE, $this->days('2026-03-01', '2026-03-01')));
    }

    #[Test]
    public function a_reading_that_broke_off_or_turned_a_row_down_marks_nothing_as_gone(): void
    {
        $this->takeIn($this->shop, 'orders', [$this->order('1'), $this->order('2')]);
        $breaksOff = function () {
            yield $this->order('1');
            throw new \RuntimeException('the invented source went away');
        };

        try {
            $this->app->make(TakesFactsIn::class)->take($this->shop->asScope('invented'), 'orders', $breaksOff(), new Taking(Taking::RECONCILE, 'invented', 1, whole: $this->days('2026-03-01', '2026-03-09')));
            self::fail('a reading that broke off came to its end');
        } catch (\RuntimeException) {
        }

        // The second is there and cannot be read: that is no reason to call it gone.
        $taken = $this->takeIn($this->shop, 'orders', [$this->order('1'), $this->order('2', values: ['total' => 'much'])], Taking::RECONCILE, $this->days('2026-03-01', '2026-03-09'));
        self::assertSame([['key' => '2', 'why' => 'not_an_amount', 'field' => 'total']], $taken->refused);
        self::assertSame(0, DB::table('fabric_orders')->where('legal_entity_id', $this->ours->id)->whereNotNull('gone_at')->count());
    }

    #[Test]
    public function what_was_taken_away_before_it_was_ever_seen_does_not_come_back_late(): void
    {
        $this->takeIn($this->shop, 'orders', $this->gone('1001', '2026-03-05T10:00:00Z'));
        self::assertNull($this->fact($this->shop, 'orders', '1001'));
        $this->takeIn($this->shop, 'orders', $this->order());

        $fact = $this->fact($this->shop, 'orders', '1001');
        self::assertSame(['12.500000', 1], [$fact->total, $fact->revision]);
        self::assertNotNull($fact->gone_at);
        self::assertCount(0, $this->heard);
    }

    #[Test]
    public function one_number_in_two_shops_and_two_companies_is_three_things(): void
    {
        foreach ([[$this->shop, '1'], [$this->other, '2'], [$this->strange, '3']] as [$source, $total]) {
            $this->takeIn($source, 'orders', $this->order(values: ['total' => $total]));
        }

        self::assertSame(['1.000000', '2.000000', '3.000000'], array_map(fn (ConnectSource $source): string => $this->fact($source, 'orders', '1001')->total, [$this->shop, $this->other, $this->strange]));
        self::assertSame(3, DB::table('fabric_order_lines')->whereIn('legal_entity_id', [$this->ours->id, $this->theirs->id])->count());
    }

    #[Test]
    public function a_page_goes_in_whole_or_not_at_all(): void
    {
        $this->app->bind(TellsWhatHappened::class, static fn (): TellsWhatHappened => new class implements TellsWhatHappened
        {
            public function tell(array $changes): void
            {
                throw new \RuntimeException('nobody could write it down');
            }
        });

        try {
            $this->takeIn($this->shop, 'orders', [$this->order('1'), $this->order('2')]);
            self::fail('it went in without its events');
        } catch (\RuntimeException) {
        }

        self::assertSame([0, 0, 0], array_map(fn (string $table): int => DB::table($table)->where('legal_entity_id', $this->ours->id)->count(), ['fabric_orders', 'fabric_order_lines', 'fabric_records']));
    }

    #[Test]
    public function a_long_reading_is_cut_into_pages_and_loses_nothing(): void
    {
        $rows = (function () {
            for ($nth = 1; $nth <= 1201; $nth++) {
                yield new Row((string) $nth, CarbonImmutable::parse('2026-03-02T10:00:00Z'), ['on_day' => '2026-03-02', 'campaign_key' => 'c1', 'spend' => '0.1', 'currency' => 'KWD']);
            }
        })();
        $taken = $this->app->make(TakesFactsIn::class)->take($this->shop->asScope('invented'), 'ad_days', $rows, new Taking(Taking::BACKFILL, 'invented', 1));
        self::assertSame([1201, 1201], [$taken->seen, $taken->fresh]);
        self::assertSame('120.100000', DB::table('fabric_ad_days')->where('legal_entity_id', $this->ours->id)->sum('spend'));
    }

    /** @return array<string, mixed> */
    private function everything(): array
    {
        return array_map(fn (string $table): array => DB::table($table)->where('legal_entity_id', $this->ours->id)->orderBy('id')->get()->all(), ['fabric_orders', 'fabric_order_lines', 'fabric_records']);
    }

    #[Test]
    public function a_deletion_that_is_told_again_holds_against_a_state_from_in_between(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order('1', '2026-03-02T10:00:00Z'));

        foreach (['1', 'never seen'] as $key) {
            $this->takeIn($this->shop, 'orders', $this->gone($key, '2026-03-03T10:00:00Z'), Taking::MESSAGE);
            $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', $this->gone($key, '2026-03-05T10:00:00Z'), Taking::MESSAGE));
            $this->assertTaken(['older' => 1], $this->takeIn($this->shop, 'orders', $this->order($key, '2026-03-04T10:00:00Z', ['state' => 'confirmed']), Taking::MESSAGE));
            self::assertNotNull($this->fact($this->shop, 'orders', $key)->gone_at);
        }

        $this->assertTaken(['changed' => 1], $this->takeIn($this->shop, 'orders', $this->order('1', '2026-03-06T10:00:00Z'), Taking::MESSAGE));
        self::assertNull($this->fact($this->shop, 'orders', '1')->gone_at);
    }

    #[Test]
    public function what_a_whole_file_or_a_reading_names_again_is_there_although_a_clock_is_ahead(): void
    {
        $whole = $this->days('2026-03-01', '2026-03-09');

        foreach ([[$this->shop, Taking::FILE, '2026-03-02T10:00:00Z'], [$this->other, Taking::FULL, now()->addMinutes(5)->toIso8601ZuluString()]] as [$source, $mode, $seen]) {
            $both = [$this->order('1'), $this->order('2', $seen)];
            $this->takeIn($source, 'orders', $both, $mode, $whole);
            $this->assertTaken(['same' => 1, 'gone' => 1], $this->takeIn($source, 'orders', [$both[0]], $mode, $whole));
            $this->assertTaken(['same' => 1, 'changed' => 1], $this->takeIn($source, 'orders', $both, $mode, $whole));
            self::assertNull($this->fact($source, 'orders', '2')->gone_at);
        }
    }

    #[Test]
    public function what_a_message_brings_in_while_everything_is_read_is_not_missing(): void
    {
        $whole = $this->days('2026-03-01', '2026-03-09');
        $this->takeIn($this->shop, 'orders', $this->order('old'));
        $rows = function () {
            yield $this->order('1');
            $this->takeIn($this->shop, 'orders', $this->order('new'), Taking::MESSAGE);
        };
        $this->assertTaken(['fresh' => 1, 'gone' => 1], $this->app->make(TakesFactsIn::class)->take($this->shop->asScope('invented'), 'orders', $rows(), new Taking(Taking::FULL, 'invented', 1, whole: $whole)));
        self::assertNull($this->fact($this->shop, 'orders', 'new')->gone_at);
        self::assertNotNull($this->fact($this->shop, 'orders', 'old')->gone_at);
    }
}

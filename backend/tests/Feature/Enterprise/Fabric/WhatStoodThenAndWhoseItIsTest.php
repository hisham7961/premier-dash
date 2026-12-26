<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Fabric;

use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Fabric\History\Changes;
use App\Domain\Fabric\History\Step;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FabricWorld;
use Tests\TestCase;

/** What a budget, a price or a state was on a day, and who may see any of it. */
final class WhatStoodThenAndWhoseItIsTest extends TestCase
{
    use FabricWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-20 09:00:00');
        $this->openTheFabric();
    }

    private function budget(string $day, string $amount, string $state = 'on'): Row
    {
        return new Row('c1', CarbonImmutable::parse($day.'T08:00:00Z'), ['level' => 'campaign', 'state' => $state, 'budget_day' => $amount, 'currency' => 'KWD']);
    }

    #[Test]
    public function how_a_budget_went_is_told_in_the_order_it_happened_whatever_came_first(): void
    {
        // The change of the seventh was learned of last.
        $this->takeIn($this->shop, 'campaigns', [$this->budget('2026-03-01', '10'), $this->budget('2026-03-12', '30'), $this->budget('2026-03-14', '30', 'paused')]);
        $this->takeIn($this->shop, 'campaigns', $this->budget('2026-03-07', '20'));
        $this->takeIn($this->shop, 'campaigns', $this->gone('c1', '2026-03-16T08:00:00Z'));

        $of = fn (string $from, string $to) => $this->unattended($this->ours, fn () => Changes::of(Reference::toSource($this->shop->id, 'campaigns', 'c1'), 'budget_day', $this->days($from, $to)));
        $course = $of('2026-03-05', '2026-03-18');
        self::assertSame('10', $course->atStart?->value);
        self::assertSame([['2026-03-07', '20', false], ['2026-03-12', '30', false], ['2026-03-16', null, true]], array_map(static fn (Step $step): array => [$step->at->toDateString(), $step->value, $step->isGone], $course->steps));
        self::assertSame(['10', '20', '30'], array_map(static fn (string $day): string => $course->on(CarbonImmutable::parse($day.'T12:00:00Z'))->value, ['2026-03-06', '2026-03-07', '2026-03-15']));
        self::assertTrue($course->hasChanged());

        // Before the first of it nobody knows, and that is not a nought.
        $early = $of('2026-02-01', '2026-02-20');
        self::assertSame([null, [], null], [$early->atStart, $early->steps, $early->on(CarbonImmutable::parse('2026-02-10'))]);
        self::assertFalse($of('2026-03-01', '2026-03-05')->hasChanged(), 'to be seen for the first time is no change');
    }

    #[Test]
    public function of_two_states_of_one_moment_the_one_that_was_believed_counts(): void
    {
        $this->takeIn($this->shop, 'campaigns', [$this->budget('2026-03-01', '10'), $this->budget('2026-03-07', '20')]);
        $this->takeIn($this->shop, 'campaigns', $this->budget('2026-03-07', '25'));
        $course = $this->unattended($this->ours, fn () => Changes::of(Reference::toSource($this->shop->id, 'campaigns', 'c1'), 'budget_day', $this->days('2026-03-05', '2026-03-10')));
        self::assertSame(['25'], array_column($course->steps, 'value'));
    }

    #[Test]
    public function how_a_person_or_the_text_of_a_bank_went_is_not_told(): void
    {
        foreach ([['orders', 'customer'], ['movements', 'about'], ['orders', 'nothing_like_it']] as [$dataset, $field]) {
            try {
                Changes::of(Reference::toSource($this->shop->id, $dataset, '1'), $field, $this->days('2026-03-01', '2026-03-02'));
                self::fail($field.' was told');
            } catch (InvalidArgumentException) {
            }
        }
        self::assertNull((new Reference('order', 'odoo:3', '1'))->source());
        $this->expectException(InvalidArgumentException::class);
        new Reference('order', 'elsewhere:3', '1');
    }

    #[Test]
    public function facts_and_states_are_read_inside_the_company_in_scope_whatever_is_asked_for(): void
    {
        foreach ([$this->shop, $this->strange] as $source) {
            $this->takeIn($source, 'orders', $this->order());
            $this->takeIn($source, 'campaigns', [$this->budget('2026-03-01', '10'), $this->budget('2026-03-07', '20')]);
        }

        $both = [(int) $this->ours->id, (int) $this->theirs->id];
        $asked = fn (): array => [
            Read::of('orders', $both)->pluck('legal_entity_id')->all(),
            count(Changes::of(Reference::toSource($this->strange->id, 'campaigns', 'c1'), 'budget_day', $this->days('2026-03-05', '2026-03-10'))->steps),
        ];
        self::assertSame([[$both[0]], 0], $this->unattended($this->ours, $asked));
        self::assertSame([[$both[1]], 1], $this->unattended($this->theirs, $asked));
        self::assertSame([[], 0], $asked(), 'with nobody in scope there is nothing');
        self::assertSame([$both[0]], $this->readingAs($this->insider, $asked)[0]);
    }

    #[Test]
    public function a_look_leaves_out_what_is_gone_and_what_was_only_tried(): void
    {
        $this->takeIn($this->shop, 'orders', [
            $this->order('1'), $this->order('2', values: ['is_test' => true]), $this->order('3', values: ['is_test' => false, 'placed_at' => '2026-04-01T09:00:00Z']), $this->order('4'), $this->gone('4', '2026-03-05T09:00:00Z'),
        ], Taking::FULL);
        $keys = fn (...$how): array => $this->unattended($this->ours, fn (): array => Read::of('orders', [(int) $this->ours->id], ...$how)->orderBy('key')->pluck('key')->all());
        self::assertSame(['1', '3'], $keys());
        self::assertSame(['1'], $keys(days: $this->days('2026-03-02', '2026-03-02')));
        self::assertSame(['1', '3', '4'], $keys(withGone: true));
        self::assertSame(['1', '2', '3'], $keys(withTests: true));
        $this->unattended($this->ours, function (): void {
            $order = Read::of('orders', [(int) $this->ours->id])->where('key', '1')->sole();
            self::assertSame(['12.500000', 1], [$order->total, $order->revision]);
            self::assertSame(['ABC'], $order->lines->pluck('sku')->all());
            self::assertSame('invented', $order->record->read_by);
            self::assertInstanceOf(ConnectSource::class, $order->connectSource);
        });
    }

    /** A part names its company, its source and its parent together, so the database itself refuses one that mixes two. */
    #[Test]
    public function the_database_takes_no_fact_and_no_part_of_another_company(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order());
        $order = $this->fact($this->shop, 'orders', '1001');
        $refused = 0;

        foreach ([
            fn () => \DB::table('fabric_order_lines')->insert(['legal_entity_id' => $this->theirs->id, 'connect_source_id' => $this->shop->id, 'parent_id' => $order->id, 'key' => 'x', 'quantity' => 1]),
            fn () => \DB::table('fabric_order_lines')->insert(['legal_entity_id' => $this->theirs->id, 'connect_source_id' => $this->strange->id, 'parent_id' => $order->id, 'key' => 'x', 'quantity' => 1]),
            fn () => \DB::table('fabric_orders')->where('id', $order->id)->update(['legal_entity_id' => $this->theirs->id]),
            fn () => \DB::table('fabric_records')->where('id', $order->fabric_record_id)->update(['legal_entity_id' => $this->theirs->id]),
            fn () => \DB::table('fabric_records')->where('id', $order->fabric_record_id)->update(['body' => '{"total": "1"}']),
            fn () => \DB::table('fabric_records')->where('id', $order->fabric_record_id)->delete(),
        ] as $wrong) {
            try {
                \DB::transaction($wrong);
            } catch (QueryException) {
                $refused++;
            }
        }

        self::assertSame(6, $refused);
    }

    #[Test]
    public function what_has_no_day_of_its_own_counts_for_the_one_it_was_last_told_on(): void
    {
        $offer = static fn (string $seen): Row => new Row('l', CarbonImmutable::parse($seen), ['product_key' => 'x', 'state' => 'live', 'price' => '5']);
        $this->takeIn($this->shop, 'listings', $offer('2026-03-01T10:00:00Z'));
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'listings', $offer('2026-03-09T10:00:00Z')));
        self::assertSame('2026-03-09', $this->fact($this->shop, 'listings', 'l')->on_day);

        // Gone, it counts for the last day it was there; and what happened on a day stays on it.
        $this->takeIn($this->shop, 'listings', $this->gone('l', '2026-03-10T08:00:00Z'));
        $this->takeIn($this->shop, 'orders', [$this->order('1', '2026-03-02T10:00:00Z'), $this->order('1', '2026-03-09T10:00:00Z')]);
        self::assertSame(['2026-03-09', '2026-03-02'], [$this->fact($this->shop, 'listings', 'l')->on_day, $this->fact($this->shop, 'orders', '1')->on_day]);
    }

    #[Test]
    public function what_came_back_of_a_trial_is_no_money_either(): void
    {
        $this->takeIn($this->shop, 'charges', new Row('c', null, ['state' => 'captured', 'amount' => '100', 'made_at' => '2026-03-02T09:00:00Z', 'is_test' => true]));
        $this->takeIn($this->shop, 'orders', $this->order('o', values: ['is_test' => true]));
        $back = static fn (string $key, array $of): Row => new Row($key, null, ['state' => 'done', 'amount' => '100', 'made_at' => '2026-03-02T09:00:00Z', ...$of]);
        $this->takeIn($this->shop, 'refunds', [$back('a', ['charge_key' => 'c']), $back('b', ['order_key' => 'o']), $back('d', ['charge_key' => 'not known']), $back('e', [])]);
        // The same number in another shop is another payment.
        $this->takeIn($this->other, 'refunds', $back('f', ['charge_key' => 'c']));

        $this->unattended($this->ours, function (): void {
            $id = (int) $this->ours->id;
            self::assertSame(['d', 'e', 'f'], Read::of('refunds', [$id])->orderBy('key')->pluck('key')->all());
            self::assertSame(5, Read::of('refunds', [$id], withTests: true)->count());
        });
    }
}

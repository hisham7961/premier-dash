<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Fabric;

use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Files\Shapes\Cells;
use App\Domain\Connect\Files\Shapes\Shape;
use App\Domain\Connect\Files\Shapes\Shaper;
use App\Domain\Connect\Files\Written\Amounts;
use App\Domain\Connect\Files\Written\WrittenDays;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Connect\Reading\Rows;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Fabric\Intake\Persons;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FabricWorld;
use Tests\TestCase;

/** A message tells what changed and not the whole thing. What it does not speak of is what was told before; what it tells empty is not known any more. */
final class WhatARowIsSilentOfStaysTest extends TestCase
{
    use FabricWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-10 09:00:00');
        $this->openTheFabric([P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_BANK_DETAILS]);
    }

    /** @param  array<string, mixed>  $values */
    private function word(string $seen, array $values, array $children = []): Row
    {
        return new Row('1', CarbonImmutable::parse($seen), ['placed_at' => '2026-03-02T09:00:00Z', 'state' => 'shipped', 'currency' => 'KWD', 'total' => '12.500', ...$values], $children);
    }

    #[Test]
    public function a_field_stays_until_it_is_told_otherwise_and_one_that_is_told_empty_is_unknown(): void
    {
        $who = $this->customer('a@mail.example');
        $this->takeIn($this->shop, 'orders', $this->order('1', values: ['is_test' => true, 'payment_state' => 'paid', 'tax' => '1.5', 'customer' => $who]));

        $this->assertTaken(['changed' => 1], $this->takeIn($this->shop, 'orders', $this->word('2026-03-02T11:00:00Z', []), Taking::MESSAGE));
        $fact = $this->fact($this->shop, 'orders', '1');
        self::assertSame(['shipped', true, 'paid', '1.500000', $who, '10.000000'], [$fact->state, $fact->is_test, $fact->payment_state, $fact->tax, $fact->customer, $fact->goods]);
        // Money of a trial is no money, however little the message says.
        self::assertSame(0, $this->unattended($this->ours, fn (): int => Read::of('orders', [(int) $this->ours->id])->count()));

        // The same message again is nothing new.
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', $this->word('2026-03-02T11:00:00Z', []), Taking::MESSAGE));

        $this->assertTaken(['changed' => 1], $this->takeIn($this->shop, 'orders', $this->word('2026-03-02T12:00:00Z', ['tax' => null, 'payment_state' => '']), Taking::MESSAGE));
        $fact = $this->fact($this->shop, 'orders', '1');
        self::assertSame([null, null, true, $who], [$fact->tax, $fact->payment_state, $fact->is_test, $fact->customer]);
    }

    #[Test]
    public function a_part_keeps_what_its_row_does_not_speak_of(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order('1', children: ['order_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 2, 'cost' => '3'], ['key' => 'b', 'sku' => 'DEF', 'quantity' => 1]]]));
        $this->takeIn($this->shop, 'orders', $this->word('2026-03-02T11:00:00Z', [], ['order_lines' => [['key' => 'a', 'quantity' => 1], ['key' => 'c', 'quantity' => 4]]]), Taking::MESSAGE);

        $lines = DB::table('fabric_order_lines')->where('legal_entity_id', $this->ours->id)->orderBy('key')->get(['key', 'sku', 'quantity', 'cost'])->map(static fn (object $line): array => array_values((array) $line))->all();
        self::assertSame([['a', 'ABC', '1.0000', '3.000000'], ['c', null, '4.0000', null]], $lines);

        $this->takeIn($this->shop, 'orders', $this->word('2026-03-02T12:00:00Z', [], ['order_lines' => [['key' => 'a', 'quantity' => 1, 'sku' => null]]]), Taking::MESSAGE);
        $line = DB::table('fabric_order_lines')->where('legal_entity_id', $this->ours->id)->sole();
        self::assertSame([null, '3.000000'], [$line->sku, $line->cost]);
    }

    #[Test]
    public function an_amount_stays_in_the_currency_it_was_told_in_or_it_does_not_stay(): void
    {
        $price = static fn (string $seen, array $values): Row => new Row('l', CarbonImmutable::parse($seen), ['product_key' => 'p', 'state' => 'live', ...$values]);
        $this->takeIn($this->shop, 'listings', $price('2026-03-02T10:00:00Z', ['price' => '50', 'was_price' => '70', 'currency' => 'SAR']));

        // Silent of its currency it is in the one that was told for it, and not in that of the shop.
        $this->takeIn($this->shop, 'listings', $price('2026-03-03T10:00:00Z', ['price' => '45']));
        $fact = $this->fact($this->shop, 'listings', 'l');
        self::assertSame(['45.000000', '70.000000', 'SAR'], [$fact->price, $fact->was_price, $fact->currency]);

        // Told in another one now. Seventy of the old would be read as seventy of the new.
        $this->takeIn($this->shop, 'listings', $price('2026-03-04T10:00:00Z', ['price' => '12', 'currency' => 'USD']));
        $fact = $this->fact($this->shop, 'listings', 'l');
        self::assertSame(['12.000000', null, 'USD'], [$fact->price, $fact->was_price, $fact->currency]);
    }

    #[Test]
    public function an_older_row_is_filled_with_what_was_known_then_and_not_with_what_came_since(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order('1', '2026-03-02T10:00:00Z', ['tax' => '1']));
        $this->takeIn($this->shop, 'orders', $this->order('1', '2026-03-02T12:00:00Z', ['tax' => '2', 'state' => 'delivered']));
        $this->assertTaken(['older' => 1], $this->takeIn($this->shop, 'orders', $this->word('2026-03-02T11:00:00Z', []), Taking::MESSAGE));

        $body = json_decode(DB::table('fabric_records')->where('legal_entity_id', $this->ours->id)->where('revision', 3)->value('body'), true);
        self::assertSame(['shipped', '1'], [$body['state'], $body['tax']]);
        self::assertSame('delivered', $this->fact($this->shop, 'orders', '1')->state);
    }

    #[Test]
    public function what_comes_back_is_what_it_was_and_the_text_of_a_bank_stays_closed(): void
    {
        $this->takeIn($this->shop, 'orders', $this->order('1', values: ['is_test' => true]));
        $this->takeIn($this->shop, 'orders', $this->gone('1', '2026-03-03T10:00:00Z'));
        $this->takeIn($this->shop, 'orders', $this->word('2026-03-04T10:00:00Z', []), Taking::MESSAGE);
        self::assertTrue($this->fact($this->shop, 'orders', '1')->is_test);

        $movement = static fn (string $seen, array $values): Row => new Row('m', CarbonImmutable::parse($seen), ['state' => 'pending', 'booked_on' => '2026-03-02', 'amount' => '-5', 'kind' => 'transfer', ...$values]);
        $this->takeIn($this->shop, 'movements', $movement('2026-03-02T10:00:00Z', ['about' => 'Invented rent']));
        $this->takeIn($this->shop, 'movements', $movement('2026-03-03T10:00:00Z', ['state' => 'booked']));
        $fact = $this->fact($this->shop, 'movements', 'm');
        self::assertSame('booked', $fact->state);
        $this->unattended($this->ours, fn () => self::assertSame(['Invented rent'], array_values(Read::wordsOfTheBank([(int) $this->ours->id], [(int) $fact->id], $this->owner))));

        $this->takeIn($this->shop, 'movements', $movement('2026-03-04T10:00:00Z', ['about' => null]));
        self::assertNull($this->fact($this->shop, 'movements', 'm')->about);
    }

    #[Test]
    public function an_answer_without_any_of_the_places_says_nothing_of_a_field(): void
    {
        $reads = Reads::read('orders', ['rows' => 'orders', 'by' => ['kind' => 'none'], 'map' => [
            'key' => 'id', 'placed_at' => 'at', 'state' => ['is' => 'placed'], 'total' => ['total', 'money'], 'number' => ['first_of' => ['name', 'code']], 'tax' => ['sum_of' => ['vat', 'duty'], 'money'], 'city' => 'city',
        ]]);
        $rows = new Rows($reads, $this->app->make(Persons::class), (int) $this->ours->id, 'KWD', 'UTC');
        $of = static fn (array $raw): array => $rows->of([[['id' => 1, 'at' => '2026-03-02T09:00:00Z', 'total' => '5', ...$raw], []]], [])['rows'][0]->values;

        self::assertSame([], array_intersect_key($of([]), ['number' => 1, 'tax' => 1, 'city' => 1]));
        self::assertSame(['number' => null, 'city' => null], array_intersect_key($of(['code' => null, 'city' => '']), ['number' => 1, 'tax' => 1, 'city' => 1]));
        self::assertSame(['not_a_moment'], array_column($rows->of([[['id' => 1, 'at' => '2026-02-31T09:00:00Z', 'total' => '5'], []]], [])['refused'], 'why'));
    }

    #[Test]
    public function an_empty_cell_of_a_file_makes_unknown_and_a_column_that_is_not_there_does_not(): void
    {
        $columns = ['placed_at' => ['from' => 'Day'], 'state' => ['is' => 'placed'], 'total' => ['from' => 'Total'], 'city' => ['from' => 'City'], 'number' => ['from' => 'Name']];
        $line = ['No' => '1', 'Day' => '2026-03-02 09:00', 'Total' => '5', 'City' => ''];
        $cells = new Cells(WrittenDays::YEAR_FIRST, Amounts::POINT, 'UTC', static fn (): ?string => null);

        foreach ([[], [['dataset' => 'order_lines', 'columns' => ['quantity' => ['from' => 'Pieces'], 'sku' => ['from' => 'Sku']]]]] as $children) {
            $shape = Shape::of(['dataset' => 'orders', 'columns' => $columns, 'children' => $children, 'key' => ['from' => 'No'], 'days' => WrittenDays::YEAR_FIRST, 'amounts' => Amounts::POINT, 'currency' => 'KWD']);
            [$found] = iterator_to_array((new Shaper($shape, $cells))->rows([2 => $line + ($children === [] ? [] : ['Pieces' => '1', 'Sku' => ''])]), false);
            self::assertNotNull($found->row, (string) $found->why);
            self::assertTrue(array_key_exists('city', $found->row->values) && $found->row->values['city'] === null);
            self::assertArrayNotHasKey('number', $found->row->values);
            self::assertSame($children === [] ? [] : [null], array_column($found->row->children['order_lines'] ?? [], 'sku'));
        }
    }
}

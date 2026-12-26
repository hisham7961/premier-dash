<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Connect;

use App\Domain\Connect\Adapters\OneOfEach;
use App\Domain\Connect\Manifest\FieldTold;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Fabric\Datasets\Datasets;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Some providers put amounts into a list, each under its word. What is not there, and what is there twice, is no amount. */
final class WhereAValueStandsTest extends TestCase
{
    private const ORDER = ['id' => 1, 'sums' => [['code' => 'vat', 'value' => '1.50'], ['code' => 'Total', 'value' => '11.50'], ['code' => 'fee', 'value' => '1'], ['code' => 'fee', 'value' => '2'], ['value' => '9']]];

    #[Test]
    public function the_one_that_bears_a_word_is_found_wherever_it_stands_in_the_list(): void
    {
        self::assertSame([true, '1.50'], Place::read('sums[code=vat].value')->in(self::ORDER));
        self::assertSame([true, '11.50'], Place::read('sums[code=total].value')->in(self::ORDER));
        self::assertFalse(Place::read('sums[code=vat].value')->findsSeveral());
    }

    #[Test]
    public function one_that_is_not_there_was_not_told_and_one_that_is_there_twice_is_not_known(): void
    {
        self::assertSame([false, null], Place::read('sums[code=shipping].value')->in(self::ORDER));
        self::assertSame([false, null], Place::read('sums[code=shipping].value')->in(['sums' => null]));
        self::assertSame([true, null], Place::read('sums[code=fee].value')->in(self::ORDER));
    }

    #[Test]
    public function rows_can_stand_below_the_one_that_bears_a_word(): void
    {
        $answer = ['groups' => [['kind' => 'fees', 'rows' => [['id' => 1]]], ['kind' => 'sales', 'rows' => [['id' => 2], ['id' => 3]]]]];
        self::assertSame([['id' => 2], ['id' => 3]], array_column(Place::read('groups[kind=sales].rows')->rowsIn($answer), 0));
        self::assertNull(Place::read('groups[kind=taxes].rows')->rowsIn($answer));
    }

    #[Test]
    public function a_condition_of_another_kind_cannot_be_written(): void
    {
        foreach (['sums[code>1].value', 'sums[=vat].value', 'sums[code=].value', 'sums[code=a=b].value', 'sums[code={x}].value'] as $written) {
            try {
                Place::read($written);
                self::fail($written);
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function every_thing_of_a_list_is_counted_or_none(): void
    {
        self::assertSame(['1', '2'], Place::read('fees[*].total')->inEach(['fees' => [['total' => '1'], ['total' => '2']]]));
        self::assertSame([], Place::read('fees[*].total')->inEach(['fees' => []]));
        self::assertNull(Place::read('fees[*].total')->inEach(['fees' => [['total' => '1'], ['amount' => '2']]]));
        self::assertSame(['1', '2', '3'], Place::read('a[*].b[*].c')->inEach(['a' => [['b' => [['c' => '1'], ['c' => '2']]], ['b' => [['c' => '3']]]]]));
    }

    #[Test]
    public function only_a_sum_may_be_made_of_a_whole_list(): void
    {
        $charges = Datasets::get('orders')->fields['other_charges'];
        self::assertNull(FieldTold::whyNot($charges, ['sum_of' => ['fees[*].total'], 'money']));
        self::assertSame('not_a_place', FieldTold::whyNot($charges, ['sum_of' => ['fee'], 'money']));
        self::assertNull(FieldTold::whyNot($charges, ['sum_of' => ['-fee'], 'money']), 'told as less than nothing, wanted as what it is');
        self::assertSame('not_a_place', FieldTold::whyNot($charges, ['first_of' => ['fees[*].total', 'fee'], 'money']));
        // What is taken off is looked for where it stands, not under a name with a dash.
        $less = ['sum_of' => ['row', '-parts[*].off'], 'money'];
        self::assertNull(FieldTold::whyNot($charges, $less));
        self::assertSame(['row', 'parts[*].off'], FieldTold::read($charges, $less)->places());
    }

    #[Test]
    public function each_thing_of_a_further_answer_is_a_row_that_knows_where_it_was_found(): void
    {
        $shape = new OneOfEach('@refunds');
        $order = ['id' => 7, '@refunds' => [['id' => 'a'], ['id' => 'b']]];
        self::assertSame([['of' => $order, 'id' => 'a'], ['of' => $order, 'id' => 'b']], $shape->shape('returns', $order));
        self::assertSame([], $shape->shape('returns', ['id' => 7, '@refunds' => []]));
        // Without the list nobody knows that there are none.
        self::assertSame([['of' => ['id' => 7]]], $shape->shape('returns', ['id' => 7]));
    }
}

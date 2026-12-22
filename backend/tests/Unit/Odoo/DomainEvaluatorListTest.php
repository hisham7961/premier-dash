<?php

declare(strict_types=1);

namespace Tests\Unit\Odoo;

use App\Domain\Odoo\Support\DomainEvaluator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * `in` answers the same whether or not the list can be looked up directly.
 *
 * A list of nothing but integers is looked up; anything else is compared entry by entry, because
 * Odoo's own loose comparison (an id against its string, `false` against a missing value) has to
 * keep holding. The two paths must never disagree about a record.
 */
final class DomainEvaluatorListTest extends TestCase
{
    /** @return iterable<string, array{0: mixed, 1: array<mixed>, 2: bool}> */
    public static function lists(): iterable
    {
        yield 'an id among integers' => [7, [5, 6, 7], true];
        yield 'an id not among integers' => [8, [5, 6, 7], false];
        yield 'a many2one is compared by its id' => [[7, 'Label'], [5, 6, 7], true];
        yield 'nothing is in an empty list' => [7, [], false];
        yield 'an id among strings' => [7, ['5', '7'], true];
        yield 'an id in a mixed list' => [7, [5, '7'], true];
        yield 'a string id among integers' => ['7', [5, 6, 7], true];
        yield 'an unset relation is not an id' => [false, [5, 6, 7], false];
        yield 'an unset relation in a list that names false' => [false, [5, false], true];
        yield 'text among text' => ['posted', ['draft', 'posted'], true];
    }

    /** @param  array<mixed>  $list */
    #[Test]
    #[DataProvider('lists')]
    public function in_and_not_in_agree_on_every_kind_of_list(mixed $actual, array $list, bool $expected): void
    {
        self::assertSame($expected, DomainEvaluator::matches([['field', 'in', $list]], ['field' => $actual]));
        self::assertSame(! $expected, DomainEvaluator::matches([['field', 'not in', $list]], ['field' => $actual]));
    }

    #[Test]
    public function a_second_list_is_not_answered_from_the_first(): void
    {
        self::assertTrue(DomainEvaluator::matches([['id', 'in', [1, 2]]], ['id' => 1]));
        self::assertFalse(DomainEvaluator::matches([['id', 'in', [3, 4]]], ['id' => 1]));
        self::assertTrue(DomainEvaluator::matches([['id', 'in', ['1', '2']]], ['id' => 1]));
        self::assertTrue(DomainEvaluator::matches([['id', 'in', [1, 2]]], ['id' => 1]));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Strategy;

use App\Domain\Reporting\Files\BundledTable;
use App\Providers\Strategy\FeasibilityTables;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What a feasibility paper says on paper: the outcome first, and the three cases of a figure on one line. */
final class FeasibilityTablesTest extends TestCase
{
    /** @return list<BundledTable> */
    private static function tables(): array
    {
        return iterator_to_array((new FeasibilityTables(static fn (string $key): string => substr((string) strrchr('.'.$key, '.'), 1)))->of([
            ['about', 'Budget', null, '12000', 'KWD', null, null],
            ['summary', null, 'One year, one partner.', null, null, null, null],
            ['verdict', 'Met', null, null, null, null, null],
            ['verdict', null, 'Every condition is met.', null, null, null, null],
            ['cases', 'Alone, base: Sales', null, '10.000', 'KWD', null, null],
            ['cases', 'Alone, base: Return', '5%', null, null, null, null],
            ['cases', 'Alone, best: Sales', null, '12.000', 'KWD', 'A guess', null],
            ['cases', 'Alone, worst: Sales', 'Nobody knows', null, null, null, null],
            ['cases', 'Together, base: Sales', null, '20.000', 'KWD', null, null],
        ]), false);
    }

    #[Test]
    public function the_outcome_leads_and_no_part_is_told_twice_or_left_out(): void
    {
        self::assertSame(['verdict: Met', 'about', 'summary', 'cases: Alone', 'cases: Together'], array_column(self::tables(), 'title'));
        self::assertSame([['Every condition is met.']], iterator_to_array(self::tables()[0]->lines(), false));
    }

    #[Test]
    public function a_part_has_the_columns_it_says_something_in(): void
    {
        self::assertSame(['item', 'amount', 'currency'], array_keys(self::tables()[1]->columns));
        self::assertTrue(self::tables()[2]->isProse());
    }

    #[Test]
    public function a_figure_has_its_three_cases_beside_each_other_as_they_came(): void
    {
        [, , , $alone, $together] = self::tables();

        self::assertSame(['item', 'base', 'best', 'worst', 'basis'], array_keys($alone->columns));
        self::assertSame([['Sales', '10.000 KWD', '12.000 KWD', 'Nobody knows', 'A guess'], ['Return', '5%', null, null, '']], iterator_to_array($alone->lines(), false));
        self::assertSame([['Sales', '20.000 KWD', null, null]], iterator_to_array($together->lines(), false));
    }
}

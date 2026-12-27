<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise;

use App\Domain\Enterprise\Assurance\CameOnce;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WhatCameInIsCountedOnceTest extends TestCase
{
    /** @return iterable<string, array{0: list<array{by: array<string, string>, came: string, sales: list<string>}>, 1: list<string>}> */
    public static function what(): iterable
    {
        $leak = static fn (array $by): array => ['by' => $by, 'came' => (string) array_sum($by), 'sales' => []];
        $case = static fn (string $came, string ...$sales): array => ['by' => [], 'came' => $came, 'sales' => $sales];

        yield 'two of other sales' => [[$leak(['a' => '30']), $leak(['b' => '30'])], ['30', '30']];
        yield 'two of one sale' => [[$leak(['a' => '30']), $leak(['a' => '30'])], ['30', '0']];
        yield 'the second knows of more of it' => [[$leak(['a' => '10']), $leak(['a' => '30', 'b' => '5'])], ['10', '25']];
        yield 'a case of the same sale' => [[$leak(['a' => '30']), $case('40', 'a')], ['30', '10']];
        yield 'a payout with that sale in it' => [[$leak(['a' => '100']), $case('7', 'p', 'a', 'b')], ['100', '0']];
        yield 'a payout in which more was missing than that sale' => [[$case('150', 'p', 'a', 'b'), $leak(['a' => '100'])], ['50', '100']];
        yield 'a payout with other sales' => [[$leak(['a' => '100']), $case('7', 'p', 'b', 'c')], ['100', '7']];
        yield 'one payout that was short and then late at the bank' => [[$case('7', 'p', 'a', 'b'), $case('97', 'p', 'a', 'b')], ['7', '90']];
        yield 'what is of no sale' => [[$case('4'), $case('4')], ['4', '4']];
    }

    /**
     * @param  list<array{by: array<string, string>, came: string, sales: list<string>}>  $of
     * @param  list<string>  $counts
     */
    #[DataProvider('what')]
    public function test_no_payment_is_in_the_sum_twice(array $of, array $counts): void
    {
        $told = CameOnce::among($of);
        ksort($told);
        self::assertSame(array_map(static fn (string $one): string => $one.'.000000', $counts), array_values($told));
    }
}

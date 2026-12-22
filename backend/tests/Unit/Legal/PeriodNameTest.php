<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Support\PeriodName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PeriodNameTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string, 2: string, 3: string}> */
    public static function spans(): iterable
    {
        yield 'a month' => ['2026-11-01', '2026-11-30', 'November 2026', 'نوفمبر 2026'];
        yield 'a February' => ['2026-02-01', '2026-02-28', 'February 2026', 'فبراير 2026'];
        yield 'a quarter' => ['2026-07-01', '2026-09-30', 'July to September 2026', 'يوليو إلى سبتمبر 2026'];
        yield 'a quarter over the new year' => ['2026-11-01', '2027-01-31', 'November 2026 to January 2027', 'نوفمبر 2026 إلى يناير 2027'];
        yield 'a calendar year' => ['2026-01-01', '2026-12-31', 'The year 2026', 'سنة 2026'];
        yield 'a year of its own' => ['2026-04-01', '2027-03-31', 'April 2026 to March 2027', 'أبريل 2026 إلى مارس 2027'];
        yield 'one that opens mid-month' => ['2026-04-15', '2026-07-14', '15 April to 14 July 2026', '15 أبريل إلى 14 يوليو 2026'];
        yield 'part of one month' => ['2026-11-01', '2026-11-15', '1 to 15 November 2026', '1 إلى 15 نوفمبر 2026'];
        yield 'one day' => ['2026-11-16', '2026-11-16', '16 November 2026', '16 نوفمبر 2026'];
    }

    #[DataProvider('spans')]
    public function test_a_period_is_called_by_its_months(string $from, string $to, string $english, string $arabic): void
    {
        self::assertSame($english, PeriodName::between($from, $to, 'en'));
        self::assertSame($arabic, PeriodName::between($from, $to, 'ar'));
    }

    public function test_a_day_in_a_sentence_is_written_out(): void
    {
        self::assertSame('5 March 2026', PeriodName::day('2026-03-05', 'en'));
        self::assertSame('5 مارس 2026', PeriodName::day('2026-03-05', 'ar'));
    }
}

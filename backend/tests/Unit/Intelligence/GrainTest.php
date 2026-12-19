<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Intelligence\Grain;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Where a bucket ends.
 *
 * Only one thing in this class needs proving by example: a month is not thirty days, a
 * quarter is not ninety, and a forecast that treats a half-elapsed bucket as a whole one
 * projects the missing half forward as a fall.
 */
final class GrainTest extends TestCase
{
    #[Test]
    public function a_bucket_ends_the_instant_before_the_next_one_starts(): void
    {
        $cases = [
            [Grain::HOUR, '2026-03-01 09:00:00', '2026-03-01 09:59:59'],
            [Grain::DAY, '2026-03-01 00:00:00', '2026-03-01 23:59:59'],
            // The business week starts on Saturday, but bucketEnd only adds to what it is
            // given: a Saturday bucket runs to the Friday night after it.
            [Grain::WEEK, '2026-02-28 00:00:00', '2026-03-06 23:59:59'],
            [Grain::MONTH, '2026-02-01 00:00:00', '2026-02-28 23:59:59'],
            [Grain::QUARTER, '2026-01-01 00:00:00', '2026-03-31 23:59:59'],
            [Grain::YEAR, '2026-01-01 00:00:00', '2026-12-31 23:59:59'],
        ];

        foreach ($cases as [$grain, $bucket, $expected]) {
            self::assertSame(
                $expected,
                Grain::bucketEnd($grain, $bucket)->format('Y-m-d H:i:s'),
                $grain.' ended in the wrong place',
            );
        }
    }

    #[Test]
    public function february_is_as_long_as_that_february_actually_is(): void
    {
        // 2028 is a leap year; a month is not a fixed number of days anywhere in this engine.
        self::assertSame('2028-02-29 23:59:59', Grain::bucketEnd(Grain::MONTH, '2028-02-01 00:00:00')->format('Y-m-d H:i:s'));
        self::assertSame('2026-02-28 23:59:59', Grain::bucketEnd(Grain::MONTH, '2026-02-01 00:00:00')->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function a_bucket_is_read_in_the_business_timezone(): void
    {
        $end = Grain::bucketEnd(Grain::DAY, '2026-03-01 00:00:00');

        self::assertSame('Asia/Kuwait', $end->timezoneName);
        // Midnight Kuwait, not midnight UTC: the day closes at 21:00 UTC, and three hours
        // adrift would put every daily bucket of the series in the wrong day.
        self::assertSame('2026-03-01 20:59:59', $end->utc()->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function a_moment_is_floored_to_the_bucket_it_falls_in(): void
    {
        $moment = CarbonImmutable::parse('2026-07-16 14:45:00', 'Asia/Kuwait');

        self::assertSame('2026-07-16 14:00:00', Grain::bucketStart(Grain::HOUR, $moment)->format('Y-m-d H:i:s'));
        self::assertSame('2026-07-16 00:00:00', Grain::bucketStart(Grain::DAY, $moment)->format('Y-m-d H:i:s'));
        self::assertSame('2026-07-01 00:00:00', Grain::bucketStart(Grain::MONTH, $moment)->format('Y-m-d H:i:s'));
        self::assertSame('2026-07-01 00:00:00', Grain::bucketStart(Grain::QUARTER, $moment)->format('Y-m-d H:i:s'));
        self::assertSame('2026-01-01 00:00:00', Grain::bucketStart(Grain::YEAR, $moment)->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function a_weekly_bucket_starts_on_the_business_week(): void
    {
        // 16 July 2026 is a Thursday. Kuwait's week begins on Saturday, so the bucket it falls
        // in opened on Saturday 11 July — not on Carbon's default Monday the 13th, which would
        // split the weekend across two buckets and disagree with the weekly buckets
        // `date_trunc` and `weekShiftDays` produce in SQL.
        $thursday = CarbonImmutable::parse('2026-07-16 14:45:00', 'Asia/Kuwait');

        self::assertSame('Thursday', $thursday->format('l'));
        self::assertSame('2026-07-11 00:00:00', Grain::bucketStart(Grain::WEEK, $thursday)->format('Y-m-d H:i:s'));

        // And a Saturday is already the start of its own week.
        $saturday = CarbonImmutable::parse('2026-07-11 09:00:00', 'Asia/Kuwait');
        self::assertSame('2026-07-11 00:00:00', Grain::bucketStart(Grain::WEEK, $saturday)->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function a_bucket_start_is_read_in_the_business_timezone(): void
    {
        // 00:30 UTC on 1 July is already 03:30 on 1 July in Kuwait, and both floor to the same
        // month; but 22:00 UTC on 30 June is 01:00 on 1 July in Kuwait, and reading it as June
        // would put the figure in the wrong bucket.
        $lateJune = CarbonImmutable::parse('2026-06-30 22:00:00', 'UTC');

        $start = Grain::bucketStart(Grain::MONTH, $lateJune);

        self::assertSame('Asia/Kuwait', $start->timezoneName);
        self::assertSame('2026-07-01 00:00:00', $start->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function an_unknown_grain_is_refused_for_a_bucket_start_too(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Grain::bucketStart('fortnight', CarbonImmutable::parse('2026-03-01 00:00:00', 'Asia/Kuwait'));
    }

    #[Test]
    public function an_unknown_grain_is_refused_rather_than_guessed(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Grain::bucketEnd('fortnight', '2026-03-01 00:00:00');
    }

    #[Test]
    public function the_last_complete_bucket_is_the_one_before_the_one_still_filling(): void
    {
        // The question a forecast asks: at this moment, has this month finished?
        $now = CarbonImmutable::parse('2026-12-14 19:30:00', 'Asia/Kuwait');

        self::assertTrue(Grain::bucketEnd(Grain::MONTH, '2026-11-01 00:00:00')->lessThanOrEqualTo($now));
        self::assertFalse(Grain::bucketEnd(Grain::MONTH, '2026-12-01 00:00:00')->lessThanOrEqualTo($now));
    }
}

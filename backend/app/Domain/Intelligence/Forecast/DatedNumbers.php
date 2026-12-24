<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Grain;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * A projection of any numbers that carry a day: a price seen on a page, a count somebody noted, a reading
 * of a guardian.
 *
 * The door in front of {@see ForecastEngine}, for numbers that do not come out of the mirror. They are put
 * into days, weeks or months here, and what was not used is named: a number without a value, one of a day
 * to come, one of a month that is still running. A period nobody read is a gap for the engine and never
 * the number of the one before it.
 */
final class DatedNumbers
{
    /** The last number of a period stands for it: a price, a stock, a rank. */
    public const LAST = 'last';

    /** The numbers of a period add up: sales, visits. */
    public const SUM = 'sum';

    /** Their mean stands for it. */
    public const MEAN = 'mean';

    public function __construct(private readonly ForecastEngine $engine) {}

    /**
     * @param  iterable<array{on: ?string, value: string|int|null}>  $numbers  Exact decimals, never floats.
     * @param  string  $today  The day of whoever asks, as `Y-m-d`; the period it stands in is not finished.
     * @param  bool  $neverBelowNought  A price, a quantity or a count.
     */
    public function project(
        iterable $numbers, string $grain, int $periods, string $today, string $within = self::LAST, bool $neverBelowNought = true,
    ): DatedOutlook {
        if (! Grain::valid($grain) || ! in_array($within, [self::LAST, self::SUM, self::MEAN], true) || $periods < 1) {
            throw new \InvalidArgumentException('A projection needs a grain, a way to put a period together and at least one period.');
        }

        $day = CarbonImmutable::parse($today, BusinessTime::zone())->startOfDay();
        $running = Grain::bucketStart($grain, $day);
        $read = $left = [];

        foreach ($numbers as $number) {
            $on = self::day($number['on'] ?? null);
            $value = self::value($number['value'] ?? null);
            $why = match (true) {
                $on === null => 'no_day',
                $value === null => 'no_value',
                $on->isAfter($day) => 'day_to_come',
                ! Grain::bucketStart($grain, $on)->isBefore($running) => 'period_still_running',
                default => null,
            };

            if ($why !== null) {
                $left[$why][] = $on?->toDateString();

                continue;
            }

            $read[Grain::bucketStart($grain, $on)->toDateString()][] = [$on->toDateString(), $value];
        }

        $byPeriod = array_map(static fn (array $of) => self::together($of, $within), $read);
        $history = Series::of($byPeriod);
        $last = $history->buckets()[$history->count() - 1] ?? null;

        return new DatedOutlook(
            $this->engine->project($history, $grain, $periods, null, $neverBelowNought && ! $history->hasNegative()),
            $history,
            array_map(static fn (array $days): array => [
                'count' => count($days), 'days' => array_slice(array_values(array_unique(array_filter($days))), 0, 20),
            ], $left),
            $last === null ? null : self::between($last, $running, $grain),
            $grain,
        );
    }

    /** @param  non-empty-list<array{0: string, 1: BigDecimal}>  $of */
    private static function together(array $of, string $within): BigDecimal
    {
        if ($within === self::LAST) {
            // Of two on one day the one that was told later.
            usort($of, static fn (array $a, array $b) => $a[0] <=> $b[0]);

            return $of[count($of) - 1][1];
        }

        $sum = array_reduce($of, static fn (BigDecimal $sum, array $one) => $sum->plus($one[1]), BigDecimal::zero());

        return $within === self::SUM ? $sum : $sum->dividedBy(count($of), 12, RoundingMode::HalfUp);
    }

    /** How many finished periods lie after the last one with a number: nought where it is up to date. */
    private static function between(string $last, CarbonImmutable $running, string $grain): int
    {
        $periods = 0;

        for ($at = Series::step(CarbonImmutable::parse($last, BusinessTime::zone()), $grain, 1); $at->isBefore($running) && $periods < 1000; $at = Series::step($at, $grain, 1)) {
            $periods++;
        }

        return $periods;
    }

    private static function day(mixed $on): ?CarbonImmutable
    {
        if (! is_string($on) || preg_match('/^\d{4}-\d{2}-\d{2}/', $on) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', substr($on, 0, 10), BusinessTime::zone()) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function value(mixed $value): ?BigDecimal
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        try {
            return BigDecimal::of($value);
        } catch (MathException) {
            return null;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Seasons\Season;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Whether what the forecast engine projects may be told as a forecast.
 *
 * The engine makes the projection and measures it on periods it had not seen. Here it has to have enough finished
 * periods, and to miss them by clearly less than somebody who says "as last time". A season by the moon moves through
 * the year, so no season of twelve months shows it: it is only reckoned with once it was seen in two years, and only
 * where it did the same in both.
 */
final readonly class Ahead
{
    public const int VERSION = 1;

    /** Finished periods, at least. */
    public const array LEAST = ['day' => 42, 'week' => 12, 'month' => 8, 'quarter' => 8];

    /** By how much less than "as last time" it has to miss, out of a hundred. */
    public const int BETTER_BY = 5;

    private const int YEARS_OF_THE_MOON = 2;

    /**
     * @param  Projection  $projection  of the engine
     * @param  array<string, string|BigDecimal>  $history  the finished periods it was made from, by their first day
     * @param  list<Season>  $seasons  those by the moon that touch the history or what is to come
     */
    public static function of(Projection $projection, array $history, string $grain, array $seasons = []): AheadTold
    {
        ksort($history);
        $has = count($history);
        $needs = self::LEAST[$grain] ?? max(self::LEAST);
        $last = $history === [] ? null : (string) end($history);

        if ($has < $needs) {
            return new AheadTold(AheadTold::TOO_SHORT, needs: $needs, has: $has, last: $last);
        }

        if (! $projection->available || $projection->method === null) {
            return new AheadTold(AheadTold::NOT_POSSIBLE, needs: $needs, has: $has, last: $last, why: ['en' => (string) $projection->reason, 'ar' => (string) $projection->reasonAr]);
        }

        $simple = null;

        foreach ($projection->considered as $one) {
            $simple = $one['method'] === ForecastMethod::NAIVE ? $one['accuracy']->mae : $simple;
        }

        $error = $projection->accuracy->mae;
        $told = [$projection->method, $projection->methodVersion(), $error === null ? null : self::plain($error), $simple === null ? null : self::plain($simple)];

        if ($error === null || $simple === null || $projection->method === ForecastMethod::NAIVE || $error->multipliedBy(100)->isGreaterThan($simple->multipliedBy(100 - self::BETTER_BY))) {
            return new AheadTold(AheadTold::NO_BETTER, [], ...$told, last: $last, needs: $needs, has: $has);
        }

        [$points, $moon] = self::underTheMoon($projection->points, $history, $grain, $seasons);

        return new AheadTold(AheadTold::OFFERED, $points, ...$told, errorPercent: $projection->accuracy->mape === null ? null : self::plain($projection->accuracy->mape), last: $last, needs: $needs, has: $has, moon: $moon);
    }

    /**
     * @param  list<array{bucket: string, value: BigDecimal, lower: ?BigDecimal, upper: ?BigDecimal}>  $points
     * @param  array<string, string|BigDecimal>  $history
     * @param  list<Season>  $seasons
     * @return array{list<array{bucket: string, value: BigDecimal, lower: ?BigDecimal, upper: ?BigDecimal}>, ?array{key: string, seen: int, factor: ?string}}
     */
    private static function underTheMoon(array $points, array $history, string $grain, array $seasons): array
    {
        $moon = null;

        foreach (array_unique(array_map(static fn (Season $one): string => $one->key, $seasons)) as $key) {
            $its = array_values(array_filter($seasons, static fn (Season $one): bool => $one->key === $key));
            $ahead = array_filter($points, static fn (array $one): bool => self::liesIn($one['bucket'], $grain, $its));

            if ($ahead === []) {
                continue;
            }

            $factors = [];

            foreach ($its as $season) {
                $factor = self::factor($season, $its, $history, $grain);
                $factor === null || $factors[] = $factor;
            }

            $isAlike = count($factors) >= self::YEARS_OF_THE_MOON && (array_all($factors, static fn (BigDecimal $one): bool => $one->isGreaterThan(1)) || array_all($factors, static fn (BigDecimal $one): bool => $one->isLessThan(1)));
            $moon ??= ['key' => $key, 'seen' => count($factors), 'factor' => null];

            if (! $isAlike) {
                continue;
            }

            usort($factors, static fn (BigDecimal $one, BigDecimal $other): int => $one->compareTo($other));
            [$least, $most] = [$factors[0], $factors[count($factors) - 1]];
            $middle = array_reduce($factors, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero())->dividedBy(count($factors), 6, RoundingMode::HalfUp);
            $moon = ['key' => $key, 'seen' => count($factors), 'factor' => (string) $middle];

            foreach (array_keys($ahead) as $at) {
                $points[$at] = [
                    'bucket' => $points[$at]['bucket'], 'value' => $points[$at]['value']->multipliedBy($middle)->toScale(6, RoundingMode::HalfUp),
                    'lower' => $points[$at]['lower']?->multipliedBy($least)->toScale(6, RoundingMode::HalfUp), 'upper' => $points[$at]['upper']?->multipliedBy($most)->toScale(6, RoundingMode::HalfUp),
                ];
            }
        }

        return [$points, $moon];
    }

    /**
     * A season against the periods right before and after it, or null where it was not seen whole.
     *
     * @param  list<Season>  $all
     * @param  array<string, string|BigDecimal>  $history
     */
    private static function factor(Season $season, array $all, array $history, string $grain): ?BigDecimal
    {
        $buckets = array_map(strval(...), array_keys($history));
        $inside = array_values(array_filter(array_keys($buckets), static fn (int $at): bool => self::liesIn($buckets[$at], $grain, [$season])));

        if ($inside === [] || $inside[0] === 0 || $inside[count($inside) - 1] === count($buckets) - 1) {
            return null;
        }

        $beside = $grain === 'month' ? 2 : 4;
        $around = array_filter([...range(max(0, $inside[0] - $beside), $inside[0] - 1), ...range($inside[count($inside) - 1] + 1, min(count($buckets) - 1, $inside[count($inside) - 1] + $beside))], static fn (int $at): bool => ! self::liesIn($buckets[$at], $grain, $all));
        $mean = static fn (array $these): BigDecimal => array_reduce($these, static fn (BigDecimal $sum, int $at): BigDecimal => $sum->plus($history[$buckets[$at]]), BigDecimal::zero())->dividedBy(max(1, count($these)), 12, RoundingMode::HalfUp);

        return $around === [] || ! $mean($around)->isPositive() ? null : $mean($inside)->dividedBy($mean($around), 6, RoundingMode::HalfUp);
    }

    /**
     * Whether at least half of a period lies in one of them.
     *
     * @param  list<Season>  $seasons
     */
    private static function liesIn(string $bucket, string $grain, array $seasons): bool
    {
        $from = strtotime(substr($bucket, 0, 10).' UTC');
        $to = strtotime(substr(Grain::bucketEnd($grain, substr($bucket, 0, 10))->toDateString(), 0, 10).' UTC');
        $days = intdiv($to - $from, 86400) + 1;

        return array_any($seasons, static fn (Season $one): bool => 2 * (intdiv(min($to, strtotime($one->to.' UTC')) - max($from, strtotime($one->from.' UTC')), 86400) + 1) >= $days);
    }

    private static function plain(BigDecimal $number): string
    {
        return (string) $number->toScale(6, RoundingMode::HalfUp);
    }
}

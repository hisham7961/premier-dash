<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Intelligence\Grain;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The deterministic methods a projection may be made with, and what each needs to be honest.
 *
 * Section 15 of the brief: *"Use deterministic statistical methods. Do not delegate
 * mathematical forecasting entirely to an LLM."* Every method here is arithmetic a reader
 * could redo on paper, each states what it assumes, and each declares the number of
 * observations below which it is not offered at all.
 *
 * None of them models promotions, holidays, price changes or anything else that actually
 * moves a business. They extend the shape of the past. That is said on screen rather than
 * implied, because *"Do not present forecasts as guaranteed future outcomes"* is only met by
 * describing what was done.
 */
final class ForecastMethod
{
    /** The last measured value, repeated. The baseline every other method must beat. */
    public const NAIVE = 'naive';

    /** The value from one season ago — last December for this December. */
    public const SEASONAL_NAIVE = 'seasonal_naive';

    /** The mean of the last few buckets. Steadies a noisy series; ignores any trend. */
    public const MOVING_AVERAGE = 'moving_average';

    /** Ordinary least squares through every point, extended forward. */
    public const LINEAR_TREND = 'linear_trend';

    /** A trend fitted to deseasonalised values, then the season put back. */
    public const SEASONAL_TREND = 'seasonal_trend';

    public const ALL = [
        self::NAIVE,
        self::SEASONAL_NAIVE,
        self::MOVING_AVERAGE,
        self::LINEAR_TREND,
        self::SEASONAL_TREND,
    ];

    /** The window a moving average averages over. */
    public const WINDOW = 3;

    /** Working precision for the intermediate arithmetic, well past any currency's scale. */
    public const SCALE = 12;

    /**
     * How many measured buckets a method needs before it may be offered.
     *
     * Below this a method is not merely less accurate, it is unsupported: a trend through two
     * points is a line through two points, and a seasonal method with less than two full
     * seasons has never seen the season repeat.
     */
    public static function minimumObservations(string $method, ?int $season): int
    {
        return match ($method) {
            self::NAIVE => 2,
            self::MOVING_AVERAGE => self::WINDOW + 1,
            self::LINEAR_TREND => 4,
            self::SEASONAL_NAIVE => 2 * ($season ?? PHP_INT_MAX),
            self::SEASONAL_TREND => 2 * ($season ?? PHP_INT_MAX) + 2,
            default => PHP_INT_MAX,
        };
    }

    public static function needsSeason(string $method): bool
    {
        return in_array($method, [self::SEASONAL_NAIVE, self::SEASONAL_TREND], true);
    }

    /**
     * The season length that fits a grain, or null where there is no repeating cycle to find.
     *
     * A yearly series has no season inside it. A weekly series repeats annually at 52, which
     * needs 104 weeks of history before it may be used — often more than the mirror holds,
     * and the engine will simply offer a different method rather than pretend.
     */
    public static function seasonFor(string $grain): ?int
    {
        return match ($grain) {
            Grain::HOUR => 24,
            Grain::DAY => 7,
            Grain::WEEK => 52,
            Grain::MONTH => 12,
            Grain::QUARTER => 4,
            default => null,
        };
    }

    /** @return array{en: string, ar: string} */
    public static function label(string $method): array
    {
        return match ($method) {
            self::NAIVE => ['en' => 'Last value repeated', 'ar' => 'تكرار آخر قيمة'],
            self::SEASONAL_NAIVE => ['en' => 'Same period last cycle', 'ar' => 'الفترة نفسها من الدورة السابقة'],
            self::MOVING_AVERAGE => ['en' => 'Moving average', 'ar' => 'المتوسط المتحرك'],
            self::LINEAR_TREND => ['en' => 'Straight-line trend', 'ar' => 'الاتجاه الخطي'],
            self::SEASONAL_TREND => ['en' => 'Trend with season', 'ar' => 'الاتجاه مع الموسمية'],
            default => ['en' => $method, 'ar' => $method],
        };
    }

    /** @return array{en: string, ar: string} */
    public static function methodology(string $method, ?int $season): array
    {
        $cycle = $season ?? 0;

        return match ($method) {
            self::NAIVE => [
                'en' => 'Every future bucket is the last measured one. It assumes nothing changes, and it is kept as the baseline any other method has to beat on this history before it is used.',
                'ar' => 'كل فترة قادمة تساوي آخر فترة مقاسة. يفترض ألا شيء يتغيّر، ويُبقى أساساً يجب أن تتفوّق عليه أي طريقة أخرى على هذا التاريخ قبل استخدامها.',
            ],
            self::SEASONAL_NAIVE => [
                'en' => "Every future bucket is the measured value from {$cycle} buckets earlier — this month against the same month a cycle ago. It assumes the season repeats and the level does not drift.",
                'ar' => "كل فترة قادمة تساوي القيمة المقاسة قبل {$cycle} فترة — هذا الشهر مقابل الشهر نفسه من الدورة السابقة. يفترض تكرار الموسم وثبات المستوى.",
            ],
            self::MOVING_AVERAGE => [
                'en' => 'The mean of the last '.self::WINDOW.' measured buckets, repeated forward. It steadies a noisy series and deliberately carries no trend, so a growing business is under-forecast by it.',
                'ar' => 'متوسط آخر '.self::WINDOW.' فترات مقاسة، مكرَّراً إلى الأمام. يهدّئ السلسلة المتقلبة ولا يحمل اتجاهاً عمداً، فيقلّل من تقدير نشاط متنامٍ.',
            ],
            self::LINEAR_TREND => [
                'en' => 'A least-squares straight line through every measured bucket, extended forward. It assumes the rate of change holds, which it does not do indefinitely: the further out a bucket is, the less the line is worth.',
                'ar' => 'خط مستقيم بطريقة المربعات الصغرى عبر كل الفترات المقاسة، ممتداً إلى الأمام. يفترض ثبات معدّل التغيّر، وهو ما لا يدوم: كلما بعُدت الفترة قلّت قيمة الخط.',
            ],
            self::SEASONAL_TREND => [
                'en' => "The season is measured first — each position in the {$cycle}-bucket cycle against the overall average — then removed, a straight line is fitted to what is left, and the season is put back on the projection.",
                'ar' => "يُقاس الموسم أولاً — كل موضع في دورة من {$cycle} فترة مقابل المتوسط العام — ثم يُزال، ويُركَّب خط مستقيم على الباقي، ثم يُعاد الموسم إلى الإسقاط.",
            ],
            default => ['en' => '', 'ar' => ''],
        };
    }

    /**
     * Project $horizon buckets beyond $history, or null when this method cannot read it.
     *
     * @return list<BigDecimal>|null
     */
    public static function project(string $method, Series $history, int $horizon, ?int $season): ?array
    {
        $values = $history->values();
        $count = count($values);

        if ($count < self::minimumObservations($method, $season)) {
            return null;
        }

        return match ($method) {
            self::NAIVE => array_fill(0, $horizon, $values[$count - 1]),
            self::MOVING_AVERAGE => self::flat(self::mean(array_slice($values, -self::WINDOW)), $horizon),
            self::SEASONAL_NAIVE => self::seasonalNaive($values, $horizon, (int) $season),
            self::LINEAR_TREND => self::line($values, $horizon),
            self::SEASONAL_TREND => self::seasonalTrend($values, $horizon, (int) $season),
            default => null,
        };
    }

    /** @return list<BigDecimal> */
    private static function flat(BigDecimal $value, int $horizon): array
    {
        return array_fill(0, $horizon, $value);
    }

    /**
     * @param  list<BigDecimal>  $values
     * @return list<BigDecimal>
     */
    private static function seasonalNaive(array $values, int $horizon, int $season): array
    {
        $count = count($values);
        $out = [];

        for ($step = 1; $step <= $horizon; $step++) {
            // Walk back whole cycles until the index lands inside the measured history, so a
            // horizon longer than one cycle repeats the same cycle rather than running off.
            $index = $count - $season + (($step - 1) % $season);
            $out[] = $values[$index];
        }

        return $out;
    }

    /**
     * Ordinary least squares on (index, value), extended forward.
     *
     * @param  list<BigDecimal>  $values
     * @return list<BigDecimal>
     */
    private static function line(array $values, int $horizon): array
    {
        [$intercept, $slope] = self::fit($values);
        $count = count($values);
        $out = [];

        for ($step = 1; $step <= $horizon; $step++) {
            $out[] = $intercept->plus($slope->multipliedBy($count - 1 + $step));
        }

        return $out;
    }

    /**
     * @param  list<BigDecimal>  $values
     * @return array{BigDecimal, BigDecimal} Intercept and slope.
     */
    public static function fit(array $values): array
    {
        $count = count($values);
        $meanIndex = BigDecimal::of($count - 1)->dividedBy(2, self::SCALE, RoundingMode::HalfUp);
        $meanValue = self::mean($values);

        $numerator = BigDecimal::zero();
        $denominator = BigDecimal::zero();

        foreach ($values as $index => $value) {
            $dx = BigDecimal::of($index)->minus($meanIndex);
            $numerator = $numerator->plus($dx->multipliedBy($value->minus($meanValue)));
            $denominator = $denominator->plus($dx->multipliedBy($dx));
        }

        // Every index is the same only when there is one point, which `minimumObservations`
        // already refuses; the guard is here so the method is safe to call from anywhere.
        $slope = $denominator->isZero()
            ? BigDecimal::zero()
            : $numerator->dividedBy($denominator, self::SCALE, RoundingMode::HalfUp);

        return [$meanValue->minus($slope->multipliedBy($meanIndex)), $slope];
    }

    /**
     * @param  list<BigDecimal>  $values
     * @return list<BigDecimal>
     */
    private static function seasonalTrend(array $values, int $horizon, int $season): array
    {
        $factors = self::seasonalOffsets($values, $season);

        $deseasonalised = [];

        foreach ($values as $index => $value) {
            $deseasonalised[] = $value->minus($factors[$index % $season]);
        }

        $projected = self::line($deseasonalised, $horizon);
        $count = count($values);
        $out = [];

        foreach ($projected as $step => $value) {
            $out[] = $value->plus($factors[($count + $step) % $season]);
        }

        return $out;
    }

    /**
     * How far each position in the cycle sits from the overall average — an additive season.
     *
     * Additive rather than multiplicative on purpose: a multiplicative factor is undefined
     * when the average is zero and explodes when it is near zero, and a business with a quiet
     * month is exactly the case this has to survive.
     *
     * @param  list<BigDecimal>  $values
     * @return list<BigDecimal>
     */
    private static function seasonalOffsets(array $values, int $season): array
    {
        $overall = self::mean($values);
        $factors = [];

        for ($position = 0; $position < $season; $position++) {
            $atPosition = [];

            for ($index = $position; $index < count($values); $index += $season) {
                $atPosition[] = $values[$index];
            }

            $factors[] = $atPosition === [] ? BigDecimal::zero() : self::mean($atPosition)->minus($overall);
        }

        // Offsets have to sum to zero, or the season moves the level as well as the shape.
        $drift = array_reduce(
            $factors,
            static fn (BigDecimal $carry, BigDecimal $factor): BigDecimal => $carry->plus($factor),
            BigDecimal::zero(),
        )->dividedBy($season, self::SCALE, RoundingMode::HalfUp);

        return array_map(static fn (BigDecimal $factor): BigDecimal => $factor->minus($drift), $factors);
    }

    /** @param list<BigDecimal> $values */
    public static function mean(array $values): BigDecimal
    {
        if ($values === []) {
            return BigDecimal::zero();
        }

        $total = array_reduce(
            $values,
            static fn (BigDecimal $carry, BigDecimal $value): BigDecimal => $carry->plus($value),
            BigDecimal::zero(),
        );

        return $total->dividedBy(count($values), self::SCALE, RoundingMode::HalfUp);
    }
}

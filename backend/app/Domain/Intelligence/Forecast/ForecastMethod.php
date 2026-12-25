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

    /** The same idea as a moving average, with the older buckets fading instead of dropping. */
    public const EXPONENTIAL_SMOOTHING = 'exponential_smoothing';

    /** For a sparse series: a demand size and an interval between demands, smoothed separately. */
    public const CROSTON = 'croston';

    /** Croston with Syntetos and Boylan's correction for its known upward bias. */
    public const CROSTON_SBA = 'croston_sba';

    public const ALL = [
        self::NAIVE,
        self::SEASONAL_NAIVE,
        self::MOVING_AVERAGE,
        self::EXPONENTIAL_SMOOTHING,
        self::LINEAR_TREND,
        self::SEASONAL_TREND,
        self::CROSTON,
        self::CROSTON_SBA,
    ];

    /**
     * The number of each method as it is worked out today.
     *
     * It goes up with whatever changes what the method says of the same history: its arithmetic, its
     * weights, its window, what it leaves out. A forecast that is kept keeps the number it was made with,
     * so that one method worked out in two ways can be told apart by whoever looks back.
     */
    public const VERSIONS = [
        self::NAIVE => '1',
        self::SEASONAL_NAIVE => '1',
        self::MOVING_AVERAGE => '1',
        self::EXPONENTIAL_SMOOTHING => '1',
        self::LINEAR_TREND => '1',
        self::SEASONAL_TREND => '1',
        self::CROSTON => '1',
        self::CROSTON_SBA => '1',
    ];

    /** The intermittent-demand methods, which are offered only on a sparse series. */
    public const INTERMITTENT = [self::CROSTON, self::CROSTON_SBA];

    /** The window a moving average averages over. */
    public const WINDOW = 3;

    /**
     * The weight exponential smoothing puts on the newest bucket.
     *
     * 0.3 puts the effective length of the average at roughly 2/α − 1, a little under six
     * buckets, which sits deliberately beside the three-bucket moving average already here: the
     * pair then says one thing each. A moving average drops the fourth-oldest bucket off a cliff
     * and weights the other three alike; this one lets them fade. A reader comparing the two
     * errors is comparing those two readings of the same history, not two arbitrary constants.
     */
    public const ALPHA = '0.3';

    /**
     * The weight Croston puts on each new demand event.
     *
     * Lower than {@see self::ALPHA}, and not as a matter of taste. A Croston update happens only
     * on a bucket that recorded demand, so on a product sold eight times in sixty days the
     * constant is applied eight times rather than sixty — one unusual order at 0.3 would move
     * the rate most of the way towards itself and stay there for the rest of the series. 0.2 is
     * also inside the 0.1 to 0.3 band Croston's own method is normally used in, for this reason.
     */
    public const CROSTON_ALPHA = '0.2';

    /** Demand events a Croston variant needs: two measured intervals, so one real update. */
    public const MINIMUM_DEMAND_EVENTS = 3;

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
            self::EXPONENTIAL_SMOOTHING => 3,
            self::LINEAR_TREND => 4,
            // A bucket count is the wrong measure for these two and is deliberately permissive
            // here: what they actually need is demand *events*, which a count of buckets cannot
            // see. Sixty buckets holding one order is sixty observations and one event.
            // {@see self::MINIMUM_DEMAND_EVENTS}, checked by `project()` and by the engine's own
            // candidate gate, is the real floor; this one only keeps a two-bucket series out.
            self::CROSTON, self::CROSTON_SBA => self::MINIMUM_DEMAND_EVENTS,
            self::SEASONAL_NAIVE => 2 * ($season ?? PHP_INT_MAX),
            self::SEASONAL_TREND => 2 * ($season ?? PHP_INT_MAX) + 2,
            default => PHP_INT_MAX,
        };
    }

    public static function needsSeason(string $method): bool
    {
        return in_array($method, [self::SEASONAL_NAIVE, self::SEASONAL_TREND], true);
    }

    /** Whether this method may only be offered on a sparse series. */
    public static function needsIntermittence(string $method): bool
    {
        return in_array($method, self::INTERMITTENT, true);
    }

    /**
     * Whether this method's answer is one measured bucket, repeated.
     *
     * The distinction exists because of what that does to a sparse series. On a dense history a
     * repeated last value is the honest baseline every other method has to beat — it assumes
     * nothing changes, which is often nearly right. On a series that is mostly nothing it is a
     * coin toss decided by where the window happened to close: the same six orders, read over
     * eighteen months, project nought, and read over sixteen project 46. Nothing about the
     * demand differs between those two questions.
     *
     * That is the same window-dependence {@see self::decompose()} refuses for Croston's opening
     * interval, and it is refused here for the same reason: a projection whose answer moves
     * forty-sixfold with the choice of window is a projection of the window.
     */
    public static function repeatsOneBucket(string $method): bool
    {
        return in_array($method, [self::NAIVE, self::SEASONAL_NAIVE], true);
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
            self::EXPONENTIAL_SMOOTHING => ['en' => 'Exponential smoothing', 'ar' => 'التنعيم الأسّي'],
            self::CROSTON => ['en' => 'Intermittent demand (Croston)', 'ar' => 'الطلب المتقطّع (كروستون)'],
            self::CROSTON_SBA => ['en' => 'Intermittent demand (bias-corrected)', 'ar' => 'الطلب المتقطّع (مصحَّح الانحياز)'],
            default => ['en' => $method, 'ar' => $method],
        };
    }

    /**
     * The name of a method with the number it was worked out by. A forecast kept before methods had numbers
     * has none, and none is given to it.
     *
     * @return array{en: string, ar: string}
     */
    public static function named(string $method, ?string $version): array
    {
        $label = self::label($method);

        return $version === null ? $label : ['en' => "{$label['en']}, version {$version}", 'ar' => "{$label['ar']}، الإصدار {$version}"];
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
            self::EXPONENTIAL_SMOOTHING => [
                'en' => 'A weighted average of every measured bucket, with each older one counting '.self::ALPHA.' times less than the one after it, repeated forward. It is the moving average with the oldest buckets fading rather than dropping out, and it carries no trend either, so a growing business is under-forecast by it.',
                'ar' => 'متوسط مرجَّح لكل الفترات المقاسة، تحمل كل فترة أقدم وزناً أقل من تاليتها بمقدار '.self::ALPHA.'، مكرَّراً إلى الأمام. وهو المتوسط المتحرك مع تلاشي أقدم الفترات بدل خروجها دفعة واحدة، ولا يحمل اتجاهاً هو أيضاً، فيقلّل من تقدير نشاط متنامٍ.',
            ],
            self::CROSTON => [
                'en' => 'For a series that is mostly nothing. The buckets that recorded demand are read as two separate series — how much was demanded, and how many buckets passed between one demand and the next — each smoothed with a weight of '.self::CROSTON_ALPHA.' applied once per demand rather than once per bucket. The projection is the smoothed size divided by the smoothed interval: a rate per bucket, flat going forward. It assumes demand keeps arriving at the same size and the same spacing, and it says nothing about *when* the next one lands.',
                'ar' => 'لسلسلة معظمها لا شيء. تُقرأ الفترات التي سجّلت طلباً كسلسلتين منفصلتين — كم كان الطلب، وكم فترة مرّت بين طلب وآخر — تُنعَّم كل منهما بوزن '.self::CROSTON_ALPHA.' يُطبَّق مرة لكل طلب لا مرة لكل فترة. والإسقاط هو الحجم المنعَّم مقسوماً على الفاصل المنعَّم: معدّل لكل فترة، ثابت إلى الأمام. يفترض أن الطلب يصل بالحجم نفسه والتباعد نفسه، ولا يقول شيئاً عن *موعد* وصول الطلب التالي.',
            ],
            self::CROSTON_SBA => [
                'en' => 'Croston\'s decomposition with Syntetos and Boylan\'s correction: the rate is multiplied by 1 − '.self::CROSTON_ALPHA.' ÷ 2. Croston\'s estimator is biased upwards because the average of a size divided by an interval is not the average size divided by the average interval, and the gap grows with the smoothing weight. The correction removes that much of it exactly, which on a slow-moving line is the difference between a reorder suggestion and an overstock.',
                'ar' => 'تفكيك كروستون مع تصحيح سينتيتوس وبويلان: يُضرَب المعدّل في 1 − '.self::CROSTON_ALPHA.' ÷ 2. ذلك أن مقدِّر كروستون منحاز إلى الأعلى، لأن متوسط حاصل قسمة حجم على فاصل ليس متوسط الحجم مقسوماً على متوسط الفاصل، ويتّسع الفرق كلما زاد وزن التنعيم. والتصحيح يزيل ذلك القدر بالضبط، وهو على صنف بطيء الحركة الفرق بين اقتراح شراء وتكديس.',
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
            self::EXPONENTIAL_SMOOTHING => self::flat(self::smoothed($values), $horizon),
            self::LINEAR_TREND => self::line($values, $horizon),
            self::SEASONAL_TREND => self::seasonalTrend($values, $horizon, (int) $season),
            self::CROSTON => self::croston($history, $horizon, corrected: false),
            self::CROSTON_SBA => self::croston($history, $horizon, corrected: true),
            default => null,
        };
    }

    /** @return list<BigDecimal> */
    private static function flat(BigDecimal $value, int $horizon): array
    {
        return array_fill(0, $horizon, $value);
    }

    /**
     * A weighted average of every bucket, the newest counting most.
     *
     * Written forwards from the oldest bucket rather than as a sum of powers, which is the same
     * arithmetic and the form a reader can follow: each step moves the level a fixed fraction of
     * the way towards the bucket just read. The level starts at the first measured bucket, so
     * the first step has something to move from.
     *
     * @param  list<BigDecimal>  $values
     */
    private static function smoothed(array $values): BigDecimal
    {
        $alpha = BigDecimal::of(self::ALPHA);
        $level = $values[0];

        foreach (array_slice($values, 1) as $value) {
            $level = $level->plus(
                $value->minus($level)->multipliedBy($alpha)->toScale(self::SCALE, RoundingMode::HalfUp),
            );
        }

        return $level->toScale(self::SCALE, RoundingMode::HalfUp);
    }

    /**
     * Croston's decomposition: a demand size and an interval, smoothed apart and then divided.
     *
     * The point of reading a sparse series this way is that the two questions have different
     * answers. "How much, when it sells" and "how often it sells" both move, and a method that
     * averages over the quiet buckets conflates them — fewer, larger orders and more, smaller
     * ones look identical to a moving average and are not the same thing to anyone ordering
     * stock.
     *
     * The estimates start from the first two demand events rather than from the series boundary:
     * the size from the first one, the interval from the gap between the first and the second.
     * Initialising the interval from the start of the window instead would make the answer depend
     * on where the window happened to open — the same product asked about over ninety days and
     * over sixty would report different rates with the same orders in them — and that is a
     * property of the question, not of the demand. Updating then runs from the third event, which
     * is why {@see self::MINIMUM_DEMAND_EVENTS} is three: at two there is nothing to smooth, only
     * one observation divided by one interval.
     *
     * @return list<BigDecimal>|null
     */
    private static function croston(Series $history, int $horizon, bool $corrected): ?array
    {
        if (! $history->isIntermittent() || $history->demandEvents() < self::MINIMUM_DEMAND_EVENTS) {
            return null;
        }

        [$size, $interval] = self::decompose($history);

        if ($size === null || $interval === null || $interval->isZero()) {
            return null;
        }

        $rate = $size->dividedBy($interval, self::SCALE, RoundingMode::HalfUp);

        if ($corrected) {
            // 1 − α/2 exactly, not an approximation of it: the bias Croston's ratio carries is a
            // known function of the smoothing weight, and this is that function.
            $factor = BigDecimal::one()->minus(
                BigDecimal::of(self::CROSTON_ALPHA)->dividedBy(2, self::SCALE, RoundingMode::HalfUp),
            );
            $rate = $rate->multipliedBy($factor)->toScale(self::SCALE, RoundingMode::HalfUp);
        }

        return self::flat($rate, $horizon);
    }

    /**
     * The smoothed demand size and the smoothed interval between demands.
     *
     * Public because it is the part of an intermittent projection a reader can act on: a flat
     * rate of 13.5 a month says far less than "about 45 units, roughly every three months", and
     * no other method here has two numbers to give.
     *
     * @return array{BigDecimal|null, BigDecimal|null} Size and interval, null where there are too few events.
     */
    public static function decompose(Series $history): array
    {
        $values = $history->values();
        $events = [];

        foreach ($values as $index => $value) {
            if (! $value->isZero()) {
                $events[] = ['index' => $index, 'value' => $value];
            }
        }

        if (count($events) < 2) {
            return [null, null];
        }

        $alpha = BigDecimal::of(self::CROSTON_ALPHA);
        $size = $events[0]['value'];
        $interval = BigDecimal::of($events[1]['index'] - $events[0]['index']);

        foreach (array_slice($events, 2) as $position => $event) {
            $gap = BigDecimal::of($event['index'] - $events[$position + 1]['index']);

            $size = $size->plus($event['value']->minus($size)->multipliedBy($alpha))
                ->toScale(self::SCALE, RoundingMode::HalfUp);
            $interval = $interval->plus($gap->minus($interval)->multipliedBy($alpha))
                ->toScale(self::SCALE, RoundingMode::HalfUp);
        }

        return [$size, $interval];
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
        /*
         * Measured against a centred moving average, not against the mean of the raw series.
         *
         * Taking each cycle position's mean against the overall mean folds the trend's own
         * within-cycle drift into the offsets. On a clean straight line with no season at all and a
         * whole number of cycles, position p's mean sits b·(p − (season−1)/2) away from the overall
         * mean, where b is the slope — so the method reported a season that was purely the trend,
         * subtracted it before fitting, and flattened the line. Three years of monthly history
         * rising by 10 a month projected 1284.571 where the truth is 1360: about 5.5% low in the
         * first bucket, on the shape a growing business actually has, with no band drawn beside it.
         *
         * Fitting a straight line to the raw series and taking the residuals — the obvious
         * correction, and the one the review proposed — does not work either: it breaks the
         * opposite case. A pure repeating cycle is not symmetric about its own centre, so ordinary
         * least squares finds a slope in it (1.818 for 10/20/30/40 over three cycles), and the
         * residuals of that line are no longer the season. The regression test for a season with no
         * trend fails, which is how this was caught.
         *
         * A centred moving average over one whole cycle is exact for both. Averaging a full cycle
         * cancels the season and leaves the level, so for a pure season the average is flat at the
         * series mean and the residuals are the season itself; for a pure trend the average lies on
         * the line and the residuals are nought. It is the textbook classical decomposition, and it
         * is textbook for this reason. An even-length season uses the 2×season form — half weight
         * at each end — because an even window has no single centre bucket.
         *
         * The average cannot be formed within half a season of either end, so the positional means
         * are taken over the buckets it covers. Where it covers nothing — a history shorter than
         * one cycle, which `minimumObservations` already refuses for the seasonal methods — the
         * offsets are nought, which is the honest answer: no season was measured.
         */
        $count = count($values);
        $trend = self::centredAverage($values, $season);
        $factors = [];

        for ($position = 0; $position < $season; $position++) {
            $atPosition = [];

            for ($index = $position; $index < $count; $index += $season) {
                if ($trend[$index] !== null) {
                    $atPosition[] = $values[$index]->minus($trend[$index]);
                }
            }

            $factors[] = $atPosition === [] ? BigDecimal::zero() : self::mean($atPosition);
        }

        // Offsets have to sum to zero, or the season moves the level as well as the shape.
        $drift = array_reduce(
            $factors,
            static fn (BigDecimal $carry, BigDecimal $factor): BigDecimal => $carry->plus($factor),
            BigDecimal::zero(),
        )->dividedBy($season, self::SCALE, RoundingMode::HalfUp);

        return array_map(static fn (BigDecimal $factor): BigDecimal => $factor->minus($drift), $factors);
    }

    /**
     * The level of the series at each bucket, with one whole cycle averaged out of it.
     *
     * Null wherever the window would run past an end. For an even season the window is
     * `season + 1` buckets with half weight on the first and last, which is the usual way of
     * centring an even-length average on a bucket rather than between two.
     *
     * @param  list<BigDecimal>  $values
     * @return list<BigDecimal|null>
     */
    private static function centredAverage(array $values, int $season): array
    {
        $count = count($values);
        $half = intdiv($season, 2);
        $even = $season % 2 === 0;
        $out = [];

        for ($index = 0; $index < $count; $index++) {
            $first = $index - $half;
            $last = $even ? $index + $half : $index + $half;

            if ($first < 0 || $last > $count - 1) {
                $out[] = null;

                continue;
            }

            $total = BigDecimal::zero();

            for ($at = $first; $at <= $last; $at++) {
                $weight = $even && ($at === $first || $at === $last) ? '0.5' : '1';
                $total = $total->plus($values[$at]->multipliedBy($weight));
            }

            $out[] = $total->dividedBy($season, self::SCALE, RoundingMode::HalfUp);
        }

        return $out;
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

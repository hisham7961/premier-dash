<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Intelligence\Grain;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Projects a measured series forward, having first proved on that series which method to use.
 *
 * The whole design is one idea: **no method is trusted, each is scored.** Every method the
 * history is long enough to support is backtested over the same held-out buckets, and the one
 * with the smallest mean absolute error wins. The losers are returned too, with their errors,
 * so the choice is inspectable rather than asserted. A method the history is too short to hold
 * out from is returned with the reason it could not be scored, not with a blank error, and a
 * method held out from fewer times than an error may be published over is compared on what was
 * measured while publishing none of it.
 *
 * Nothing here is learned, fitted iteratively or random. The same history gives the same
 * projection every time, which is what makes it checkable — and, per section 15, it is
 * deterministic statistics rather than anything a language model produced.
 */
final class ForecastEngine
{
    /** Below this, no method is offered at all, whatever its own minimum says. */
    public const FLOOR = 4;

    /** How many held-out windows the backtest scores over, at most. */
    public const FOLDS = 4;

    /**
     * How many held-out windows a method must be scored over before its error is published.
     *
     * One fold is one origin: it says how wrong the method was on a single occasion, and an
     * MAE, a MAPE, an RMSE and a 95% band built from it read as evidence while resting on one
     * comparison. Five monthly buckets at a horizon of one used to produce exactly that — three
     * error figures and a band of ±9.8, all of them one subtraction. Two is the fewest from
     * which a spread exists at all, and below it the engine says it could not score the method
     * rather than quoting a number for it.
     *
     * **Publication, not eligibility.** This gates what the answer prints, never which methods
     * the comparison may look at, and the difference is not a nicety. Applied to eligibility it
     * takes a candidate out of the running for as long as it cannot be *published*, which is
     * `minimum + 2 × window` observations rather than `minimum + window` — at a horizon of six
     * that silenced `seasonal_naive` from twenty-four observations to thirty-five instead of
     * twenty-nine. On a monthly series whose every December recorded 500 and every other month
     * 100, thirty observations then chose a moving average with a measured MAE of 100.0000 over
     * a seasonal method with a measured MAE of 0.0000, and projected 100.000 for a December —
     * a fifth of what every measured December of that series recorded. See `Accuracy`'s
     * provisional state, which is how a measurement is kept out of the answer without being
     * kept out of the comparison.
     */
    public const MIN_FOLDS = 2;

    /** 1.96 standard errors — the usual 95% band for a symmetric error distribution. */
    private const Z = '1.96';

    /** @return array{0: string, 1: string} so many days, weeks or months, as people count them. Fewer than eleven */
    private static function spans(string $grain, int $many): array
    {
        [$one, $alone, $two, $few] = match ($grain) {
            'day' => ['day', 'يوم واحد', 'يومان', 'أيام'],
            'week' => ['week', 'أسبوع واحد', 'أسبوعان', 'أسابيع'],
            'month' => ['month', 'شهر واحد', 'شهران', 'أشهر'],
            'quarter' => ['quarter', 'ربع سنة واحد', 'ربعا سنة', 'أرباع سنة'],
            'year' => ['year', 'سنة واحدة', 'سنتان', 'سنوات'],
            default => ['period', 'فترة واحدة', 'فترتان', 'فترات'],
        };

        return [$many.' '.$one.($many === 1 ? '' : 's'), match ($many) {
            1 => $alone, 2 => $two, default => $many.' '.$few,
        }];
    }

    /**
     * @param  int  $horizon  How many buckets to project.
     * @param  string|null  $force  A method to use instead of the best-scoring one.
     * @param  bool  $nonNegative  True where the measure cannot go below nought — a quantity or a
     *                             count. A straight line fitted to a declining history is otherwise
     *                             extrapolated straight through zero, and the reorder engine read
     *                             the resulting negative rate as "no demand".
     */
    public function project(Series $history, string $grain, int $horizon, ?string $force = null, bool $nonNegative = false): Projection
    {
        $count = $history->count();

        if ($count < self::FLOOR) {
            [$takes, $takesAr] = self::spans($grain, self::FLOOR);
            [$has, $hasAr] = self::spans($grain, $count);

            return Projection::insufficient(
                'There is not enough recorded history for a forecast yet. It takes at least '.str_replace(' ', ' full ', $takes).', and '.($count === 0 ? 'none is' : $has.($count === 1 ? ' is' : ' are')).' recorded.',
                'لا يكفي المسجَّل حتى الآن لإعطاء توقّع. يلزم ما لا يقل عن '.$takesAr.' مكتملة، والمسجَّل '.($count === 0 ? 'لا شيء بعد' : $hasAr).'.',
                needs: self::FLOOR,
                has: $count,
            );
        }

        // A gap is not a zero, and it is not a shorter history either. Every method here reads
        // the series as a run of consecutive buckets — the trend regresses on position and the
        // seasonal offsets index by position — so a missing bucket silently shortens the
        // distance between its neighbours. On a line rising by exactly 100 a month with April
        // absent, the slope is read as 110.9091 and the third projected bucket comes out at
        // 2460.000 where the right answer is 2400.000.
        //
        // The fit is moved off the hole rather than the question refused, and the difference
        // matters because of where most holes come from. The caller makes them itself: an
        // unavailable bucket is dropped from the series instead of being read as zero — that
        // is what `meta.buckets_not_measured` counts — and a ratio metric is unavailable in any
        // bucket whose denominator is zero there, which one quiet month is enough to produce.
        // Refusing for that threw away every other month of a perfectly good history, and left
        // both clients drawing their "some buckets could not be measured" note beside a chart
        // that was never drawn. So the fit runs on the buckets that end the history, which is
        // the run a projection extends in any case, and what falls behind the hole is named on
        // the answer rather than dropped in silence.
        $gaps = $history->gaps($grain);
        $season = ForecastMethod::seasonFor($grain);
        $excluded = [];
        $excludedBecause = null;

        if ($gaps !== []) {
            $named = self::nameBuckets($gaps, $grain, 'en');
            $namedAr = self::nameBuckets($gaps, $grain, 'ar');
            $holes = count($gaps);
            $usable = $history->contiguousTail($grain);

            if ($usable->count() < self::FLOOR) {
                return Projection::insufficient(
                    ($holes === 1 ? 'This bucket has' : 'These '.$holes.' buckets have').' no measured figure ('
                        .$named.'), and the run of consecutive buckets that ends this history is '
                        .$usable->count().' '.($usable->count() === 1 ? 'bucket' : 'buckets').' long, '
                        .'where '.self::FLOOR.' are needed. A bucket the engine '
                        .'could not measure is not a bucket the business did not trade, and a method '
                        .'fitted across a hole reads the distance between its neighbours as shorter '
                        .'than it is. A coarser grain may close the holes, and a figure this mirror '
                        .'can measure in every bucket would not have them.',
                    'لا يوجد رقم مقاس لـ '.Figures::periods($holes).' ('.$namedAr.')، وأطول سلسلة فترات متتالية تُنهي '
                        .'هذا التاريخ طولها '.$usable->count().' والمطلوب '.self::FLOOR.'. الفترة التي '
                        .'تعذّر قياسها ليست فترة لم يتاجر فيها النشاط، والطريقة المركَّبة عبر فجوة تقرأ '
                        .'المسافة بين جارَيها أقصر مما هي. قد يغلق تفصيلٌ أخشن هذه الفجوات، ومؤشرٌ '
                        .'يمكن قياسه في كل فترة لا فجوات فيه.',
                    needs: self::FLOOR,
                    has: $usable->count(),
                );
            }

            // The trim must not quietly cost the engine the answer it would have given. Both
            // `candidates()` and `backtest()` read the length of the series they are handed, so
            // moving the fit onto a short run can take a method away outright, and can leave it
            // a candidate while taking away the one held-out window that lets it publish an
            // error — and a method that publishes nothing cannot win the comparison, so the
            // answer silently becomes the simplest method on a quarter of the history. Measured
            // on thirty-five monthly buckets whose every December records 500, at a horizon of
            // six: a hole twenty-six to twenty-nine buckets from the end leaves `seasonal_naive`
            // a candidate on the tail, takes away its only fold, and the answer came back
            // `moving_average` with the candidate set unchanged. Two things are therefore asked
            // of the run, and a run that fails either is refused with the hole named — which is
            // what this engine did for *every* hole before the trim existed, kept for the holes
            // that cost something.
            //
            // Refusing is the conservative side of a line drawn deliberately: `buckets_excluded`
            // says what the fit left out, and no client renders it yet, so a tail fit would
            // reach the reader as an ordinary projection. The day both clients show it, the
            // second clause here is the one to revisit; `docs/v2/FORECASTING.md` section 9 says so.
            $reachable = function (Series $series) use ($season, $force, $horizon): array {
                return array_values(array_filter(
                    $this->candidates($series, $season, $force),
                    fn (string $method): bool => $series->count() >= $this->scoreableFrom($method, $season, $horizon, $series),
                ));
            };

            $wholeReachable = $reachable($history);
            $tailReachable = $reachable($usable);
            $wholeSeasonal = array_values(array_filter($wholeReachable, ForecastMethod::needsSeason(...)));
            $tailSeasonal = array_values(array_filter($tailReachable, ForecastMethod::needsSeason(...)));

            $lost = [];
            $shortfall = null;

            if ($wholeReachable !== [] && $tailReachable === []) {
                // Nothing on the run can be tested at all, so whatever comes back is the
                // simplest method carrying a card that says it was never scored.
                $lost = $wholeReachable;
            } elseif ($wholeSeasonal !== [] && $tailSeasonal === []) {
                // The run cannot see the season this history has. This is the December case.
                $lost = $wholeSeasonal;
            }

            if ($lost !== []) {
                $shortfall = min(array_map(
                    fn (string $method): int => $this->scoreableFrom($method, $season, $horizon, $usable),
                    $lost,
                ));
                $lostEn = implode(', ', array_map(
                    static fn (string $method): string => ForecastMethod::label($method)['en'],
                    $lost,
                ));
                $lostAr = implode('، ', array_map(
                    static fn (string $method): string => ForecastMethod::label($method)['ar'],
                    $lost,
                ));

                return Projection::insufficient(
                    ($holes === 1 ? 'This bucket has' : 'These '.$holes.' buckets have').' no measured '
                        .'figure ('.$named.'). A method fitted across a hole reads the distance between '
                        .'its neighbours as shorter than it is, so the fit moves onto the run of '
                        .'consecutive buckets that ends this history — but that run is only '
                        .$usable->count().' '.($usable->count() === 1 ? 'bucket' : 'buckets').' long '
                        .'against '.$count.' measured in this period, which is too short to fit and '
                        .'test '.$lostEn.' over '.$horizon.' '.($horizon === 1 ? 'bucket' : 'buckets')
                        .'. A history projected without the method its own length supports reads its '
                        .'strongest bucket as an ordinary one, so this question is refused rather than '
                        .'answered from the tail. Narrow the period to a continuous run, or choose a '
                        .'coarser grain that closes the holes.',
                    'لا يوجد رقم مقاس لـ '.Figures::periods($holes).' ('.$namedAr.'). الطريقة المركَّبة عبر فجوة تقرأ '
                        .'المسافة بين جارَيها أقصر مما هي، فينتقل التركيب إلى سلسلة الفترات المتتالية '
                        .'التي تُنهي هذا التاريخ — غير أن طولها '.$usable->count().' فقط مقابل '.Figures::periods($count)
                        .' مقاسة في هذه المدة، وهو أقصر من أن تُركَّب عليه وتُختبر على مدى '
                        .Figures::periods($horizon).': '.$lostAr.'. والتاريخ المُسقَط دون الطريقة التي يدعمها طوله '
                        .'يقرأ أقوى فتراته فترةً عادية، لذلك يُرفض هذا السؤال بدل الإجابة عنه من '
                        .'الذيل. ضيّق المدة إلى سلسلة متصلة، أو اختر تفصيلاً أخشن يغلق الفجوات.',
                    needs: $shortfall,
                    has: $usable->count(),
                );
            }

            $excluded = array_slice($history->buckets(), 0, $count - $usable->count());
            $excludedBecause = [
                'en' => 'Only the '.$usable->count().' consecutive buckets that end this history can be '
                    .'fitted on. '
                    .($holes === 1 ? '1 earlier bucket has' : $holes.' earlier buckets have').' no measured '
                    .'figure ('.$named.') — a bucket the engine could not measure is not a bucket the '
                    .'business did not trade — and a method fitted across a hole reads the distance '
                    .'between its neighbours as shorter than it is, so the '.count($excluded).' measured '
                    .(count($excluded) === 1 ? 'bucket' : 'buckets').' behind it take no part.',
                'ar' => 'لا يمكن التركيب إلا على '.Figures::periods($usable->count()).' متتالية تُنهي هذا التاريخ. '
                    .'لا يوجد رقم مقاس لـ '
                    .Figures::periods($holes).' أسبق ('.$namedAr.') — والفترة التي تعذّر قياسها ليست فترة لم يتاجر فيها '
                    .'النشاط — والطريقة المركَّبة عبر فجوة تقرأ المسافة بين جارَيها أقصر مما هي، فلا يدخل '
                    .'في التركيب ما خلفها من فترات مقاسة، وعددها '.count($excluded).'.',
            ];

            $history = $usable;
            $count = $usable->count();
        }

        /*
         * One demand in the whole history is a size with no interval, and a rate is a size over
         * an interval.
         *
         * This is the refusal §33 asks for where the evidence is not weak but absent. Measured on
         * eight monthly buckets recording a single order of 40: the continuous methods are all
         * still candidates, the mean of the last three buckets is 13.333, and that is what the
         * engine published — a monthly rate two and a half times the 5 a month the series records,
         * built from one order whose spacing nothing in the history measures. The order may be
         * annual, may be the first of many, may never repeat; the series does not say, and an
         * average over buckets chosen by the window answers a question the data cannot.
         *
         * Nought demands is a different case and is answered rather than refused: a line that
         * recorded nothing in every measured bucket has a measured rate, and it is nought. The
         * mirror does not fill a bucket with a zero outside imported history, so these are
         * measured zeros and not silence.
         */
        if ($history->isIntermittent() && $history->demandEvents() === 1) {
            return Projection::insufficient(
                'This history records demand once, in '.$count.' measured '
                    .($count === 1 ? 'bucket' : 'buckets').'. One demand gives a size and no '
                    .'interval, and how much arrives per bucket is a size divided by an interval, '
                    .'so there is no rate here to project — an average over the buckets would be '
                    .'an artefact of where the window was cut. A second demand, or a coarser grain '
                    .'that puts two inside one bucket, would give the spacing this needs.',
                'يسجّل هذا التاريخ طلباً واحداً في '.Figures::periods($count).' مقاسة. والطلب الواحد يعطي حجماً '
                    .'بلا فاصل، وكمية ما يصل في الفترة هي حجم مقسوم على فاصل، فلا معدّل هنا '
                    .'لإسقاطه — وأي متوسط على الفترات سيكون أثراً لموضع قطع النافذة لا أكثر. '
                    .'طلبٌ ثانٍ، أو تفصيلٌ أخشن يضع طلبين في فترة واحدة، يعطي التباعد المطلوب.',
                needs: 2,
                has: 1,
            );
        }

        $candidates = $this->candidates($history, $season, $force);

        if ($candidates === []) {
            $sparse = $force !== null
                && ForecastMethod::needsIntermittence($force)
                && ! $history->isIntermittent();

            $reason = match (true) {
                // Said as what it is rather than as a length. Forcing an intermittent method onto
                // a series that sells in most buckets is not a short history, and telling the
                // caller to fetch more of it would send them after something that would not help.
                $sparse => 'That method reads a series that is mostly nothing — it divides a demand size by the number of buckets between demands. This series records demand in more than three buckets in four'
                    .($history->hasNegative() ? ', and it has buckets below nought, which is neither a demand nor an interval' : '')
                    .', so there is nothing for it to decompose.',
                $force !== null => 'That method needs more history than this question has.',
                default => 'No projection method fits this history.',
            };
            $reasonAr = match (true) {
                $sparse => 'تقرأ هذه الطريقة سلسلة معظمها لا شيء — إذ تقسم حجم الطلب على عدد الفترات بين طلب وآخر. وهذه السلسلة تسجّل طلباً في أكثر من ثلاث فترات من أربع'
                    .($history->hasNegative() ? '، وفيها فترات دون الصفر، وهي ليست حجماً ولا فاصلاً' : '')
                    .'، فلا شيء لديها لتفكّكه.',
                $force !== null => 'تحتاج هذه الطريقة إلى تاريخ أطول مما لدى هذا السؤال.',
                default => 'لا توجد طريقة إسقاط تناسب هذا التاريخ.',
            };

            // The hole is the reason `has` is what it is, and this branch used to drop it. A
            // forced method on a history of twenty-nine measured monthly buckets with one hole
            // four from the end serialised as `observations_available: 4` beside a
            // `meta.observations` of 29 in the same payload, with nothing in either language to
            // account for the difference — and both clients read both fields.
            if ($excludedBecause !== null) {
                $reason .= ' '.$excludedBecause['en'];
                $reasonAr .= ' '.$excludedBecause['ar'];
            }

            return Projection::insufficient(
                $reason,
                $reasonAr,
                needs: $force !== null ? ForecastMethod::minimumObservations($force, $season) : null,
                has: $count,
            );
        }

        $scored = [];
        $best = null;
        $bestAccuracy = null;
        $bestSpread = [];
        $bestMae = null;

        foreach ($candidates as $method) {
            [$accuracy, $spread] = $this->backtest($history, $method, $season, $horizon);
            $scored[] = ['method' => $method, 'accuracy' => $accuracy];

            // `selectionMae` and not `mae`, because publishing an error and choosing on one are
            // different claims. A method measured over a single held-out window publishes
            // nothing — one origin is not evidence of how wrong it is — but its error on that
            // window was measured all the same, and the method it would lose the comparison to
            // by default was measured on the same series. Gating the comparison on publication
            // handed a monthly series whose every December recorded 500 to a moving average
            // projecting 100.000 for the next one.
            $mae = $accuracy->selectionMae;

            // Strictly better, so a tie goes to the method already chosen; the candidate
            // order runs from simplest to most elaborate, and a tie never buys complexity.
            if ($mae !== null && ($bestMae === null || $mae->compareTo($bestMae) < 0)) {
                $best = $method;
                $bestAccuracy = $accuracy;
                $bestSpread = $spread;
                $bestMae = $mae;
            }
        }

        if ($best === null) {
            // Not one candidate could be held out from even once. The simplest is used, and it
            // carries its own card rather than a blank one: the sentence saying it could not be
            // scored and the observations that would take is exactly what a reader needs here,
            // and `Accuracy::none()` used to answer the question with nine nulls while the
            // identical method, listed again two lines below as a candidate, explained itself.
            $best = $candidates[0];
            $bestAccuracy = $scored[0]['accuracy'];
            $bestSpread = [];
        }

        $values = ForecastMethod::project($best, $history, $horizon, $season) ?? [];
        $buckets = $this->futureBuckets($history, $grain, $horizon);

        $points = [];

        foreach ($values as $step => $value) {
            [$lower, $upper] = $this->band($value, $bestSpread[$step + 1] ?? null);
            $points[] = [
                'bucket' => $buckets[$step],
                'value' => $value,
                'lower' => $lower,
                'upper' => $upper,
            ];
        }

        $floored = null;

        if ($nonNegative) {
            [$points, $floored] = Projection::floorAtZero($points);
        }

        return Projection::made(
            $best,
            $points,
            $bestAccuracy,
            ForecastMethod::needsSeason($best) ? $season : null,
            $scored,
            // A band is drawn only where there were errors to measure. Backtest folds that
            // were all exact give a width of zero, and a zero-width band reads as certainty
            // rather than as the absence of evidence, so none is drawn.
            array_filter($bestSpread, static fn (BigDecimal $rmse): bool => ! $rmse->isZero()) !== [],
            $excluded,
            $excludedBecause,
            $this->decomposition($best, $history),
            $floored,
            // Why there is no band, where the reason is this one rather than an exact backtest:
            // the error published beside the chart is an error in a total over several buckets,
            // and a band drawn per bucket would be a different measurement wearing the same
            // ribbon. Said here rather than left to a generic "no band" line on each client.
            $bestAccuracy->spanBuckets > 1 ? $this->rateNotSchedule($bestAccuracy->spanBuckets) : null,
        );
    }

    /**
     * Why a sparse projection carries no band, in the reader's own words.
     *
     * @return array{en: string, ar: string}
     */
    private function rateNotSchedule(int $span): array
    {
        return [
            'en' => 'No band is drawn. On a series this sparse the methods were compared on how much '
                .'arrives over '.$span.' buckets rather than on which bucket it arrives in, so the '
                .'error figures beside this chart are errors in that total. A band drawn around a '
                .'single bucket would be a spread of a different quantity, and this method projects '
                .'a rate rather than a schedule: it says how much, not when.',
            'ar' => 'لا يُرسم نطاق. فعلى سلسلة بهذا التناثر قُورنت الطرق على كم يصل خلال '.Figures::periods($span)
                .' لا على أي فترة يصل فيها، فأرقام الخطأ بجانب هذا الرسم أخطاء في ذلك الإجمالي. '
                .'والنطاق المرسوم حول فترة واحدة تشتّتٌ لكمية أخرى، وهذه الطريقة تُسقِط معدّلاً لا '
                .'جدولاً: تقول كم لا متى.',
        ];
    }

    /**
     * The two numbers behind an intermittent projection, or null for every other method.
     *
     * Read off the whole history and not off the last backtest fold: the projection returned is
     * the one fitted on everything measured, so the figures beside it have to be that fit's own
     * or they describe a different answer.
     *
     * @return array{size: string, interval: string, events: int, buckets: int}|null
     */
    private function decomposition(string $method, Series $history): ?array
    {
        if (! ForecastMethod::needsIntermittence($method)) {
            return null;
        }

        [$size, $interval] = ForecastMethod::decompose($history);

        if ($size === null || $interval === null) {
            return null;
        }

        return [
            'size' => (string) $size->toScale(3, RoundingMode::HalfUp),
            'interval' => (string) $interval->toScale(3, RoundingMode::HalfUp),
            'events' => $history->demandEvents(),
            'buckets' => $history->count(),
        ];
    }

    /**
     * The first few missing buckets, written for a sentence rather than for a database.
     *
     * A bucket key arrives as the engine grouped it, which for a monthly grain is
     * `2023-02-01 00:00:00`. A reader is told the month, February 2023, and of a week its days; a
     * bucket that really is an hour keeps its hour, because then the hour is the information.
     *
     * Three at most, because the sentence names examples and not the whole list; the count
     * beside it is what says how many there are.
     *
     * @param  list<string>  $gaps
     */
    private static function nameBuckets(array $gaps, string $grain, string $locale): string
    {
        $named = array_map(
            static fn (string $bucket): string => $grain === Grain::HOUR
                ? PeriodName::day(substr($bucket, 0, 10), $locale).' '.substr($bucket, 11, 5)
                : PeriodName::between(substr($bucket, 0, 10), Series::step(CarbonImmutable::parse($bucket), $grain, 1)->subDay()->toDateString(), $locale, within: true),
            array_slice($gaps, 0, 3),
        );
        $comma = $locale === 'ar' ? '، ' : ', ';

        return implode($comma, $named).(count($gaps) > 3 ? $comma.'…' : '');
    }

    /**
     * The shortest history `backtest()` can hold a single window out of for this method.
     *
     * It mirrors the loop in `backtest()` rather than restating a number: a fold exists where
     * `count - (fold * window) >= minimum`, and `fold = 1` is the weakest of those. It is the
     * line between a method that publishes nothing because it was never tested and one that
     * was tested once, and `project()`'s gap guard reads it to see whether moving the fit onto
     * a shorter run would take a method's evidence away.
     */
    private function scoreableFrom(string $method, ?int $season, int $horizon, Series $history): int
    {
        return max(ForecastMethod::minimumObservations($method, $season), self::FLOOR)
            + $this->window($history, $horizon);
    }

    /**
     * How many buckets one held-out window covers.
     *
     * Normally the horizon, capped at six: a method is judged over the distance it will actually
     * be used across, so one that is excellent a bucket ahead and useless six ahead cannot win a
     * six-bucket question.
     *
     * **On a sparse series it is widened to the average spacing between demands**, and that is
     * the one place this engine lets the window part company with the horizon. The reason is
     * what a narrow window can measure on such a series: asked whether a product sold in a given
     * month, a method that has the rate exactly right and one that predicts nothing at all score
     * the same two times in three, and the one predicting nothing scores better. That is not a
     * flaw in the error measure — mean absolute error is minimised by the median, and the median
     * of a series that is mostly nothing is nothing. It is a question none of these methods
     * claims to answer: Croston's own description says it tells you the rate and says nothing
     * about *when* the next demand lands.
     *
     * Over a window wide enough to contain one, the quantity being scored becomes the total,
     * which is a question the data does answer and the one a reorder is built on. Measured on a
     * series of 40 to 50 units every third month for eighteen months: scored bucket by bucket,
     * the error is strictly increasing in the forecast rate, so the comparison prefers the
     * lowest rate offered and would prefer nought if nought were on the table. Scored over the
     * spacing, it is minimised at about fifteen a month, which is what the series records.
     */
    private function window(Series $history, int $horizon): int
    {
        $window = max(1, min($horizon, 6));

        if (! $history->isIntermittent()) {
            return $window;
        }

        // Capped at six as well: beyond that a window costs folds faster than it buys evidence,
        // and a method scored over one window is a method that publishes nothing.
        return max(1, min(max($window, $history->averageDemandInterval()), 6));
    }

    /**
     * The methods this history is long enough for, simplest first.
     *
     * @return list<string>
     */
    private function candidates(Series $history, ?int $season, ?string $force): array
    {
        $wanted = $force !== null ? [$force] : ForecastMethod::ALL;
        $out = [];

        foreach ($wanted as $method) {
            if (! in_array($method, ForecastMethod::ALL, true)) {
                continue;
            }

            if (ForecastMethod::needsSeason($method) && $season === null) {
                continue;
            }

            /*
             * The intermittent methods are gated here and not left to fail in the backtest.
             *
             * A null projection is already skipped fold by fold, so letting Croston through on a
             * dense series would be safe and would read wrong: the method would be listed among
             * the candidates carrying "could not be backtested on this history", which says the
             * history was too short when what happened is that the series was never the shape
             * this method reads. A candidate that was never applicable is worse than an absent
             * one, because a reader checking why it lost is given a reason that is not the
             * reason.
             */
            if (ForecastMethod::needsIntermittence($method)
                && (! $history->isIntermittent() || $history->demandEvents() < ForecastMethod::MINIMUM_DEMAND_EVENTS)) {
                continue;
            }

            /*
             * And the mirror of it: a repeated-bucket method is withdrawn from a sparse series.
             *
             * This is the one place where the intermittent work changed an answer the engine
             * already gave, and it had to. A series recording 40 to 50 units every third month
             * for eighteen months, asked three months ahead, chose `naive` and projected
             * **0.000** — the series ends on a quiet bucket, so the last value repeated is
             * nought, and nought scored the lowest mean absolute error of any candidate because
             * two buckets in three really are nought. The error measure was not wrong. The answer
             * was: a reorder built on it would have ordered nothing for a line that has sold
             * reliably for a year and a half.
             *
             * Dropping it is not special pleading for Croston, which did not win here either —
             * the straight-line trend did, at a rate of about fourteen a month, which is the
             * right shape of answer. What makes `naive` inadmissible on this series is that its
             * answer is a property of the window: the same six orders read over sixteen months
             * project 46 instead. On a dense history none of that applies and it stays the
             * baseline every other method must beat.
             */
            if (ForecastMethod::repeatsOneBucket($method) && $history->isIntermittent()) {
                continue;
            }

            if ($history->count() < ForecastMethod::minimumObservations($method, $season)) {
                continue;
            }

            $out[] = $method;
        }

        return $out;
    }

    /**
     * Rolling-origin backtest: fit on a prefix, score against what came next, step forward.
     *
     * The window is the horizon being asked for, so a method is judged on the distance it
     * will actually be used over — a method that is excellent one bucket ahead and useless
     * six ahead must not win a six-bucket question.
     *
     * Two things come back. The pooled accuracy over every held-out bucket is what methods are
     * compared on, because comparing them needs one number each. The spread of the errors at
     * **each step** is what the bands are drawn from, because a step-1 error and a step-6 error
     * are different quantities and averaging them together loses exactly the information the
     * band is supposed to carry.
     *
     * On an intermittent series the comparison moves to the total over a window — see
     * `window()` — and no per-step spread comes back at all. The band and the published error
     * have to be measurements of the same quantity or the reader is handed two answers and no way
     * to choose between them, and the per-bucket residual on such a series is the question the
     * method does not answer. So no band is drawn there, and `Projection` says why in the place
     * the band's own sentence would have gone.
     *
     * @return array{Accuracy, array<int, BigDecimal>} The pooled accuracy, and the RMSE at each step.
     */
    private function backtest(Series $history, string $method, ?int $season, int $horizon): array
    {
        $count = $history->count();
        $minimum = max(ForecastMethod::minimumObservations($method, $season), self::FLOOR);
        $window = $this->window($history, $horizon);
        $total = $history->isIntermittent();

        $basis = $total ? [
            'en' => 'Each figure is the error in the TOTAL over a held-out window of '.$window.' buckets, not in a single bucket. This series records demand in fewer than three buckets in four, and over one bucket a method with the rate exactly right and one predicting nothing score alike — so the methods were compared on the quantity the series supports, which is how much arrives over a stretch rather than which bucket it arrives in.',
            'ar' => 'كل رقم هو الخطأ في الإجمالي على نافذة محجوزة من '.Figures::periods($window).'، لا في فترة واحدة. فهذه السلسلة تسجّل طلباً في أقل من ثلاث فترات من أربع، وعلى فترة واحدة تتساوى طريقةٌ معدّلها صحيح تماماً وأخرى لا تتوقّع شيئاً — لذا قُورنت الطرق على الكمية التي تدعمها السلسلة، وهي كم يصل خلال مدة لا في أي فترة يصل.',
        ] : null;

        $pairs = [];
        $byStep = [];
        $folds = 0;

        for ($fold = self::FOLDS; $fold >= 1; $fold--) {
            $cut = $count - ($fold * $window);

            if ($cut < $minimum) {
                continue;
            }

            $fitted = $history->first($cut);
            $predicted = ForecastMethod::project($method, $fitted, $window, $season);

            if ($predicted === null) {
                continue;
            }

            $actuals = array_slice($history->values(), $cut, $window);
            $folds++;

            $actualTotal = BigDecimal::zero();
            $predictedTotal = BigDecimal::zero();

            foreach ($actuals as $step => $actual) {
                if (! $total) {
                    $pairs[] = ['actual' => $actual, 'predicted' => $predicted[$step]];
                    // Only where the comparison is per bucket. On a sparse series the pairs are
                    // window TOTALS, and filling this from the per-bucket residuals all the same
                    // published an error in one quantity beside a band drawn from another: on the
                    // 100, 0, 100, 0 fixture, an RMSE of 0.0000 — honest, the two-bucket totals
                    // match exactly — beside a ribbon 98 wide, which is the spread of the ±50
                    // single-bucket residuals. A reader cannot act on both, and nothing on the
                    // screen said they were answers to different questions. The per-bucket
                    // residual is the question `window()` records that none of these methods
                    // claims to answer, so it is not measured rather than measured and mislabelled.
                    $byStep[$step + 1][] = $predicted[$step]->minus($actual);
                }

                $actualTotal = $actualTotal->plus($actual);
                $predictedTotal = $predictedTotal->plus($predicted[$step]);
            }

            if ($total) {
                $pairs[] = ['actual' => $actualTotal, 'predicted' => $predictedTotal];
            }
        }

        if ($folds < self::MIN_FOLDS) {
            $needs = $minimum + (self::MIN_FOLDS * $window);

            if ($folds === 0) {
                return [
                    Accuracy::unscoreable(
                        'Could not be backtested on this history: '.self::MIN_FOLDS.' held-out windows of '
                            .$window.' '.($window === 1 ? 'bucket' : 'buckets').' are needed, which takes '
                            .$needs.' observations, and this history has '.$count.'.',
                        'تعذّر اختبارها تاريخياً على هذا التاريخ: المطلوب '.self::MIN_FOLDS.' نافذة محجوزة '
                            .'من '.Figures::periods($window).'، أي '.$needs.' قياساً، وهذا التاريخ لديه '.$count.'.',
                        $folds,
                        $needs,
                    ),
                    [],
                ];
            }

            // Held out from once, which is a measurement and is not a published error. The
            // pairs go to `provisional()` so the comparison in `project()` can read the MAE
            // and no client can read any of the three figures, and the spread comes back empty
            // so no band is drawn: one origin gives one residual at each step, and a spread
            // over one residual is not a spread.
            return [
                Accuracy::provisional(
                    $pairs,
                    $folds,
                    'Measured over '.$folds.' held-out '.($folds === 1 ? 'window' : 'windows').' of '
                        .$window.' '.($window === 1 ? 'bucket' : 'buckets').' and compared on, but not '
                        .'published: '.self::MIN_FOLDS.' windows are needed before an error figure is '
                        .'quoted, which takes '.$needs.' observations, and this history has '.$count.'. '
                        .'One origin says how wrong the method was on a single occasion and leaves no '
                        .'spread at any step to draw a band from.',
                    'قيست على '.$folds.' نافذة محجوزة من '.Figures::periods($window).' وقورنت بها، دون نشرها: المطلوب '
                        .self::MIN_FOLDS.' نافذة قبل ذكر رقم خطأ، أي '.$needs.' قياساً، وهذا التاريخ لديه '
                        .$count.'. الأصل الواحد يقول كم أخطأت الطريقة في مناسبة واحدة، ولا يترك عند أي '
                        .'خطوة تشتّتاً يُرسم منه نطاق.',
                    $needs,
                    $basis,
                    $total ? $window : 1,
                ),
                [],
            ];
        }

        $spread = [];

        foreach ($byStep as $step => $errors) {
            $squared = BigDecimal::zero();

            foreach ($errors as $error) {
                $squared = $squared->plus($error->multipliedBy($error));
            }

            $spread[$step] = $squared
                ->dividedBy(count($errors), ForecastMethod::SCALE, RoundingMode::HalfUp)
                ->sqrt(4, RoundingMode::HalfUp);
        }

        return [Accuracy::of($pairs, $folds, $basis, $total ? $window : 1), $spread];
    }

    /**
     * The band around a projected value, from the errors measured at that same distance.
     *
     * No √h factor, and the reason is worth keeping: the backtest already measures a step-6
     * error over six buckets, so widening a step-averaged RMSE by √6 on top of that counts the
     * dependence on distance twice. It was wrong in both directions at once — 18% too narrow at
     * step 1 and, on a series whose errors do not grow with the horizon, twelve times too wide
     * at step 3. A step the backtest never reached gets no band rather than an extrapolated
     * one, which is the honest answer to a question no held-out bucket was asked.
     *
     * @return array{?BigDecimal, ?BigDecimal}
     */
    private function band(BigDecimal $value, ?BigDecimal $rmse): array
    {
        if ($rmse === null || $rmse->isZero()) {
            return [null, null];
        }

        $width = $rmse->multipliedBy(self::Z)->toScale(4, RoundingMode::HalfUp);

        return [$value->minus($width), $value->plus($width)];
    }

    /**
     * The buckets that come after the history, written exactly as the engine writes its own.
     *
     * The format is copied from the last measured bucket rather than chosen here, so a
     * projected point and a measured point can be plotted on one axis without the client
     * having to normalise two spellings of the same month.
     *
     * @return list<string>
     */
    private function futureBuckets(Series $history, string $grain, int $horizon): array
    {
        $buckets = $history->buckets();
        $lastText = $buckets[count($buckets) - 1];
        $format = str_contains($lastText, ':') ? 'Y-m-d H:i:s' : 'Y-m-d';
        $last = CarbonImmutable::parse($lastText);
        $out = [];

        for ($step = 1; $step <= $horizon; $step++) {
            $out[] = Series::step($last, $grain, $step)->format($format);
        }

        return $out;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * When a monitored registration threshold is projected to be crossed — V4 §10, R10.13.
 *
 * {@see ThresholdPosition} answers where an entity stands today and deliberately refuses to say
 * when a limit will be reached, because §10 qualifies the forecast with "only with appropriate
 * assumptions and coverage" and a trend line alone has neither. R10.13 asks for exactly the two
 * things it said were missing, so this class supplies them: the projection arrives with the
 * method that produced it and the backtest error it was scored on, and the coverage it rested on
 * travels with the answer.
 *
 * **It still is not a due date, and it is not an obligation.** A projected crossing says a figure
 * is expected to reach a limit, nothing more. Whether the entity must then register depends on
 * the rule's own applicability, which `ObligationEngine` decides from evidence this class does not
 * gather — the same separation `ThresholdPosition` keeps between `crossed` and *must register*.
 * And no rule reads this: `DerivedFigure` records why a rule that read a projection would be
 * deciding a registration obligation from an extrapolation, which is the thing §10 forbids.
 *
 * ## The arithmetic, and why it is the whole point of this class
 *
 * A threshold is a figure measured **over a window**, and the six windows this platform supports
 * do not share one arithmetic. Getting this wrong produces a precise-looking date that is wrong
 * by months, in the direction that tells a business to register before it must.
 *
 * - **A rolling window slides.** As the date advances a month, a projected month enters the window
 *   and a measured month *leaves it*. The total therefore changes by
 *   `(entering projection − leaving measurement)`, and it can **fall** while every projected month
 *   is positive. Taking today's rolling total and adding the projected monthly rate assumes
 *   nothing leaves, and crosses early.
 * - **A calendar or fiscal year resets.** At 300,000 in December against a 375,000 limit, January
 *   begins again at nought and the crossing moves nearly a year out. An accumulator that carries
 *   December's total into January crosses immediately and is wrong by a year.
 * - **A quarter and a month reset on a shorter cycle.**
 * - **`since_inception` never resets**, which is why it is refused rather than projected: its total
 *   includes everything before the imported history, so the figure the projection would be added
 *   to is not known in the first place.
 *
 * Rather than four arithmetics, there is one: for each future month, ask
 * `DerivedFigures::windowStartOn()` where that month's window begins — the same placement the
 * position screen uses — and sum every month from there to it. Sliding, resetting and
 * accumulating all fall out of where the window starts, and the two screens cannot disagree about
 * where that is, because they ask the same method.
 *
 * ## An incomplete window stops the walk, and does not skip it
 *
 * Where a month inside some future window is in neither the measurements nor the projection, that
 * window's total is unknown. The walk **stops there** rather than carrying on to a later month,
 * because a later crossing is not evidence that the unknown month did not cross first. Reporting
 * the later date would be asserting a crossing in a window nobody summed.
 */
final class ThresholdCrossing
{
    /** How many months past the horizon a crossing is looked for at most, whatever is asked. */
    public const MAX_HORIZON = 36;

    public function __construct(private readonly DerivedFigures $figures = new DerivedFigures) {}

    /**
     * Fold a measured history and a projection into the first month a limit is reached.
     *
     * Takes plain bucket maps rather than a `Projection`, because the projecting is done by an
     * engine in a module this one may not import, so a controller composes the two and passes the
     * points across as decimal strings. `ForecastEngine`'s own refusal travels separately and is
     * never reinterpreted here.
     *
     * @param  array<string, string>  $measured  Bucket `Y-m` to decimal string, as measured.
     * @param  array<string, string>  $projected  Bucket `Y-m` to decimal string, as projected.
     * @return array{
     *     crosses: ?bool,
     *     bucket: ?string,
     *     not_after: ?string,
     *     at_figure: ?string,
     *     limit: string,
     *     window: string,
     *     months_examined: int,
     *     still_rising_at_horizon: ?bool,
     *     window_totals: array<string, string>,
     *     unavailable_reason: ?string,
     *     reason: ?string,
     *     reason_ar: ?string,
     * }
     */
    public function fold(
        LegalEntity $entity,
        string $window,
        string $limit,
        array $measured,
        array $projected,
        CarbonImmutable $asOf,
    ): array {
        $answer = [
            'crosses' => null,
            'bucket' => null,
            'not_after' => null,
            'at_figure' => null,
            'limit' => $limit,
            'window' => $window,
            'months_examined' => 0,
            'still_rising_at_horizon' => null,
            'window_totals' => [],
        ];

        if ($window === 'since_inception') {
            /*
             * Refused by name rather than projected. The window's total reaches back before the
             * imported history, so the figure a projection would be added to is not known — and a
             * crossing date computed from an unknown starting total is a date with no basis,
             * however sound the projection on top of it.
             */
            return array_replace($answer, [
                'unavailable_reason' => Unavailable::BEFORE_COVERAGE,
                'reason' => 'A threshold measured since inception cannot be forecast: its total '
                    .'includes trading from before the imported history, so there is no known '
                    .'figure for a projection to be added to.',
                'reason_ar' => 'لا يمكن توقّع حدٍّ يُقاس منذ التأسيس: إجماليه يشمل نشاطاً سابقاً '
                    .'للسجل المستورد، فلا يوجد رقم معلوم يُضاف إليه التوقّع.',
            ]);
        }

        if ($projected === []) {
            return array_replace($answer, [
                'unavailable_reason' => Unavailable::INSUFFICIENT_HISTORY,
                'reason' => 'Nothing was projected, so no crossing can be placed.',
                'reason_ar' => 'لم يُتوقَّع أي رقم، فلا يمكن تحديد موعد التجاوز.',
            ]);
        }

        $ceiling = BigDecimal::of($limit);
        $months = array_keys($projected);
        sort($months);
        $months = array_slice($months, 0, self::MAX_HORIZON);

        $totals = [];
        $examined = 0;

        foreach ($months as $month) {
            $end = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->endOfMonth();

            [$start, $why] = $this->figures->windowStartOn($entity, $window, $end);

            if ($start === null) {
                return array_replace($answer, [
                    'months_examined' => $examined,
                    'window_totals' => $totals,
                    'unavailable_reason' => Unavailable::DATA_NOT_AVAILABLE,
                    'reason' => 'This window cannot be placed on a future date for this entity: '
                        .str_replace('_', ' ', (string) $why).'.',
                    'reason_ar' => 'تعذّر تحديد بداية هذه النافذة لتاريخ مستقبلي لهذا الكيان.',
                ]);
            }

            if ($start->day !== 1) {
                /*
                 * The window does not begin on a month boundary, and this fold counts in whole
                 * months. A fiscal year recorded as starting on the 15th is the real case:
                 * `DerivedFigures::financialPeriodStart()` reads `start_day` from the entity's own
                 * `fiscal_period` fact, and a business may genuinely have one.
                 *
                 * Summing whole months anyway would put half of one month's trading inside a
                 * window that legally excludes it, which moves a crossing date by up to a month in
                 * either direction. Refused by name instead, because the alternative is a date
                 * computed against a window the entity's own accounts do not have — the same
                 * reason `financialPeriodStart()` refuses an entity that records no period at all.
                 */
                return array_replace($answer, [
                    'months_examined' => $examined,
                    'window_totals' => $totals,
                    'unavailable_reason' => Unavailable::DATA_NOT_AVAILABLE,
                    'reason' => sprintf(
                        'This window begins on day %d of a month, and a crossing is placed by whole '
                        .'months, so no date can be given without counting trading into a window '
                        .'that excludes it.',
                        $start->day,
                    ),
                    'reason_ar' => sprintf(
                        'تبدأ هذه النافذة في اليوم %d من الشهر، وتحديد التجاوز يتم بأشهر كاملة، '
                        .'فلا يمكن إعطاء تاريخ دون إدخال نشاط في نافذة لا تشمله.',
                        $start->day,
                    ),
                ]);
            }

            [$total, $missing] = $this->sumWindow($start, $end, $measured, $projected);

            if ($missing !== null) {
                /*
                 * Stopped, not skipped. A month with no figure makes this window's total unknown,
                 * and a crossing found in a LATER window would be reported as the first one while
                 * resting on the assumption that the unknown month did not cross. Where the walk
                 * has already found months it could total, they are published, so a reader can see
                 * how far the answer got before it ran out of evidence.
                 */
                return array_replace($answer, [
                    'months_examined' => $examined,
                    'window_totals' => $totals,
                    'unavailable_reason' => Unavailable::DATA_NOT_AVAILABLE,
                    'reason' => sprintf(
                        'The window ending %s has no figure for %s, so its total is not known and '
                        .'no crossing can be placed on or after it.',
                        $end->toDateString(),
                        $missing,
                    ),
                    'reason_ar' => sprintf(
                        'النافذة المنتهية في %s لا تملك رقماً لشهر %s، فإجماليها غير معلوم ولا '
                        .'يمكن تحديد تجاوز عنده أو بعده.',
                        $end->toDateString(),
                        $missing,
                    ),
                ]);
            }

            $examined++;
            $totals[$month] = (string) $total;

            // At the boundary, not past it — the same comparison `ThresholdPosition` makes, so the
            // forecast and the position cannot disagree about a figure that equals the limit.
            if ($total->isGreaterThanOrEqualTo($ceiling)) {
                return array_replace($answer, [
                    'crosses' => true,
                    'bucket' => $month,
                    'not_after' => $end->toDateString(),
                    'at_figure' => (string) $total,
                    'months_examined' => $examined,
                    'window_totals' => $totals,
                    'unavailable_reason' => null,
                    'reason' => null,
                    'reason_ar' => null,
                ]);
            }
        }

        /*
         * Whether the window total was still climbing when the horizon ran out.
         *
         * A rolling window drops a month as it gains one, so once only projected months remain in
         * it the total is wholly determined by the projected rates — and if those rates are no
         * longer lifting it by the last month examined, extending the horizon cannot reach the
         * limit either. A twelve-month window at a flat rate settles at exactly twelve times that
         * rate and stays there for ever.
         *
         * Said because the alternative is worse. "Not reached within the 12 months projected" is
         * true, and it invites the reader to ask for 24 — which, at these rates, returns the same
         * answer after the same wait. This is arithmetic over totals already computed above, not a
         * projection past them, and it is deliberately the weaker claim: that the total is not
         * rising at the horizon, never that it never will.
         *
         * It is an argument about a window that rolls and holds nothing measured any more. One that starts
         * anew each year is small again after every start, and says nothing here about the years ahead.
         */
        $rising = null;
        $rolls = RuleOutcome::rollingMonths($window) !== null && isset($start) && $start->format('Y-m') >= $months[0];

        if ($rolls && count($totals) >= 2) {
            $tail = array_slice($totals, -2);
            $rising = BigDecimal::of(end($tail))->isGreaterThan(BigDecimal::of(reset($tail)));
        }

        return array_replace($answer, [
            'crosses' => false,
            'months_examined' => $examined,
            'window_totals' => $totals,
            'still_rising_at_horizon' => $rising,
            'unavailable_reason' => null,
            'reason' => sprintf(
                'The limit is not reached within the months projected (%d). That is not a '
                .'statement about any month after them.%s',
                $examined,
                $rising === false
                    ? ' At the rates projected the window total is no longer rising by the end of '
                      .'that horizon, so asking for a longer one would not reach this limit.'
                    : '',
            ),
            'reason_ar' => sprintf(
                'لم يُبلَغ الحدّ خلال الأشهر المُسقَطة، وعددها %d. وهذا ليس حكماً على أي شهر بعدها.%s',
                $examined,
                $rising === false
                    ? ' وعند المعدّلات المُسقَطة لم يعد إجمالي النافذة يرتفع بنهاية هذا الأفق، '
                      .'فطلب أفق أطول لن يبلغ هذا الحدّ.'
                    : '',
            ),
        ]);
    }

    /**
     * Every month from the window's first to its last, totalled, or the first one with no figure.
     *
     * A measurement is preferred to a projection for the same month: where the window reaches back
     * into history, the recorded figure is what happened and the projected one is what a method
     * guessed would happen, and a window that mixed them inconsistently would move under a reader.
     *
     * @param  array<string, string>  $measured
     * @param  array<string, string>  $projected
     * @return array{0: BigDecimal, 1: ?string}
     */
    private function sumWindow(
        CarbonImmutable $start,
        CarbonImmutable $end,
        array $measured,
        array $projected,
    ): array {
        $total = BigDecimal::zero();
        $cursor = $start->startOfMonth();
        $last = $end->startOfMonth();
        $guard = 0;

        while ($cursor->lessThanOrEqualTo($last) && $guard++ < 500) {
            $bucket = $cursor->format('Y-m');
            $value = $measured[$bucket] ?? $projected[$bucket] ?? null;

            if ($value === null) {
                return [$total, $bucket];
            }

            $total = $total->plus(BigDecimal::of($value));
            $cursor = $cursor->addMonthNoOverflow();
        }

        return [$total, null];
    }
}

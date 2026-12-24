<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Forecast\AnomalyDetector;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\SeriesScan;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * A period whose running costs do not look like the other periods'.
 *
 * §39 asks for "unusual expenses" beside unusual revenue, and the statistic is the same one:
 * {@see SeriesScan} runs the modified Z-score and owns every judgement about what counts as a
 * measurement, what counts as a baseline, which bucket is worst and which buckets the range cuts
 * short. This class is the expense half of the question - the figure it asks about, and the three
 * things a reader has to know before acting on the answer.
 *
 * The figure is `cash_operating_expenses`: operating expenses with the depreciation charge taken
 * out. Depreciation is a periodic charge against assets bought in some earlier period, and leaving
 * it in would make a detector that mostly reports the month the accountant posted the annual
 * schedule - true, dull, and nothing an owner can act on. The same registry entry the finance
 * screen reads, so a figure flagged here and the figure on that screen are one measurement.
 *
 * **A high period and a low period are not the same finding, and the low one is the careful
 * sentence.** A cost spike is read straight: something was bought, and the ledger lines under it
 * say what. A trough is not a saving until someone has checked the period's bills are entered,
 * because this figure moves on the accounting date and an unentered bill is simply absent. Saying
 * which of those it is would be inventing a cause, which §39 forbids; naming both and sending the
 * reader to the ledger is not. So the trough is reported as notable rather than urgent, and its
 * action is to check the books rather than to celebrate.
 */
final class UnusualExpense implements AnswersNobody, Detector
{
    use HasLimits;

    /** A month ends on a working day or the one before it. */
    private const DAYS_AROUND = 4;

    public function __construct(
        private readonly SeriesScan $scan,
        private readonly FinanceMetrics $finance,
        private readonly QueryEngine $engine,
        private readonly Reading $reading,
    ) {}

    public function key(): string
    {
        return 'unusual_expense';
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_EXPENSES;
    }

    /**
     * Wages and rent stand out of the days around them each month. As much on about the same day of the month
     * before is how they are posted, and nothing unusual.
     */
    private function comesEachMonth(Anomaly $one, MetricContext $context, ?User $user): bool
    {
        if ($one->direction !== Anomaly::HIGH) {
            return false;
        }

        $day = CarbonImmutable::parse(substr($one->bucket, 0, 10), BusinessTime::zone())->subMonthNoOverflow();
        $around = $context->withRange(DateRange::of($day->subDays(self::DAYS_AROUND), $day->addDays(self::DAYS_AROUND)));
        $rows = $this->engine->run(AnalyticsQuery::asked(['metrics' => ['cash_operating_expenses'], 'grain' => 'day', 'limit' => 2 * self::DAYS_AROUND + 2, 'totals' => false], $user, $around), $around)->rows;

        foreach ($rows as $row) {
            $value = $row->metrics['cash_operating_expenses'] ?? null;
            $amount = $value instanceof Metric ? $this->reading->amount($value) : null;

            if ($amount !== null && $amount->multipliedBy(3)->isGreaterThanOrEqualTo($one->observed->multipliedBy(2))) {
                return true;
            }
        }

        return false;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $grain = $context->range->granularity();

        $scanned = $this->scan->worst(
            'cash_operating_expenses',
            $grain,
            $context,
            $user,
            'costs posted',
            'مصروفات مرحَّلة',
            $grain === 'day' ? fn (Anomaly $one): bool => $this->comesEachMonth($one, $context, $user) : null,
        );

        if ($scanned instanceof Unavailable) {
            return $scanned;
        }

        if ($scanned === null) {
            return [];
        }

        $worst = $scanned['worst'];
        $found = $scanned['found'];
        $seasonRemoved = $scanned['season_removed'];
        // Why it was not removed, when it was not: a short count and a disagreement
        // between the positions are different reasons and the card states whichever applies.
        $seasonObservations = $scanned['season_observations'] ?? null;

        $high = $worst->direction === Anomaly::HIGH;
        $beside = $this->besideThem($context);
        $currency = $context->reportingCurrency;
        $observed = Figures::money($worst->observed, $currency);
        $expected = Figures::money($worst->expected, $currency);
        // Isolated in the Arabic only. An English sentence needs no bidi controls, and a card
        // that carried invisible ones would pass them on to every export and every screen reader.
        $observedAr = Figures::inline($observed);
        $expectedAr = Figures::inline($expected);

        $when = $this->scan->label($worst->bucket, $grain, false);
        $whenAr = $this->scan->label($worst->bucket, $grain, true);
        $grainAr = Grain::noun($grain, 'ar');

        return [new Insight(
            kind: $this->key(),
            // A cost spike is money already spent and is the urgent one. A trough is reported
            // because it is as likely to be a gap in the books as a quiet period, and neither
            // of those is urgent: one is a question for the bookkeeper, the other is good news.
            severity: $high ? Insight::URGENT : Insight::NOTABLE,
            title: [
                'en' => $high
                    ? 'Unusually high operating costs in '.$when
                    : 'Unusually low operating costs in '.$when,
                'ar' => $high
                    ? 'مصروفات تشغيلية مرتفعة بشكل غير معتاد في '.$whenAr
                    : 'مصروفات تشغيلية منخفضة بشكل غير معتاد في '.$whenAr,
            ],
            body: [
                'en' => $observed.' against a typical '.$expected.' for this period. '
                    .$found.' such '.$this->scan->noun($grain, $found).' '
                    .($found === 1 ? 'was' : 'were').' found. '
                    .($high
                        ? 'The ledger lines behind it say what was bought.'
                        : 'A period whose bills are not all entered yet reads the same way as a '
                            .'cheap one.').$beside['en'],
                'ar' => $observedAr.' مقابل المعتاد '.$expectedAr.' لهذه الفترة. عُثر على '
                    .$found.' حالة. '
                    .($high
                        ? 'وبنود القيود خلفه تقول ما الذي اشتُري.'
                        : 'والفترة التي لم تُدخَل كل فواتيرها بعدُ تُقرأ كالفترة الرخيصة نفسها.').$beside['ar'],
            ],
            figures: [
                // The reader's label; the exact bucket key travels in the drilldown below,
                // where it is what the query needs.
                'bucket' => $when,
                'direction' => $worst->direction,
                'observed' => $observed,
                'expected' => $expected,
                // See `AnomalousPeriod`: the score is published only in the branch where it
                // discriminates, and the share of the typical figure where it does not.
                'score' => $worst->scoreDiscriminates()
                    ? (string) $worst->score->toScale(2, RoundingMode::HalfUp)
                    : null,
                'gap_share_percent' => $worst->shareOfBaseline === null
                    ? null
                    : (string) $worst->shareOfBaseline->toScale(2, RoundingMode::HalfUp),
                'spread_basis' => $worst->spreadName(false),
                'found' => $found,
            ],
            where: [
                'route' => '/statistics',
                'query' => [
                    'metric' => 'cash_operating_expenses',
                    'grain' => $grain,
                    'bucket' => $worst->bucket,
                ],
            ],
            method: [
                'en' => 'A modified Z-score on '.$worst->spreadName(false).' of operating expenses '
                    .'excluding depreciation per '.$grain.', flagged above '
                    .AnomalyDetector::THRESHOLD.'. Needs at least '.AnomalyDetector::FLOOR.' '
                    .Grain::noun($grain).'s with costs posted. Measured on posted journal lines by '
                    .'their accounting date, which is when the cost was booked and not when it was '
                    .'paid. A '.$grain.' the range covers only in part is left out rather than read '
                    .'as a cheap one. No finding is reported against a typical figure of nothing. '
                    .$this->scan->seasonSentence($seasonRemoved, $grain, false, $seasonObservations)
                    .($worst->spreadCaveat(false) === '' ? '' : ' '.$worst->spreadCaveat(false)),
                'ar' => 'درجة Z معدَّلة على '.$worst->spreadName(true).' للمصروفات التشغيلية باستثناء '
                    .'الإهلاك لكل '.$grainAr.'، تُعلَّم فوق '.AnomalyDetector::THRESHOLD.'. تحتاج '
                    .AnomalyDetector::FLOOR.' '.$grainAr.' فيه مصروفات مرحَّلة على الأقل. وهي مقيسة '
                    .'على بنود القيود المرحَّلة بتاريخها المحاسبي، أي حين حُمِّلت الكلفة لا حين '
                    .'سُدِّدت. والـ'.$grainAr.' الذي تغطّيه المدة جزئياً يُستبعد بدل أن يُقرأ فترةً '
                    .'رخيصة. ولا يُعلَّم شيء مقابل معتادٍ قدرُه لا شيء. '
                    .$this->scan->seasonSentence($seasonRemoved, $grain, true, $seasonObservations)
                    .($worst->spreadCaveat(true) === '' ? '' : ' '.$worst->spreadCaveat(true)),
            ],
            direction: $high ? Insight::UP : Insight::DOWN,
            companyIds: $context->companyIds,
            // Absolute, like every other detector's: `InsightEngine` orders by -weight within a
            // severity, and a signed score would sort a collapse behind every milder finding.
            weight: (float) $worst->score->abs()->__toString(),
            // The bucket, so each unusual period is its own finding: an owner who has looked at
            // one odd month and filed it has said nothing about the next odd month.
            subject: $worst->bucket,
            action: $high
                ? [
                    'en' => 'Read the largest ledger lines in that '.$grain.' before treating it as '
                        .'overspend: an annual premium or a licence renewal falling in one period '
                        .'is unusual and correct.',
                    'ar' => 'اقرأ أكبر بنود القيود في ذلك الـ'.$grainAr.' قبل أن تعدّه إنفاقاً '
                        .'زائداً: فقسط سنوي أو تجديد رخصة يقع في فترة واحدة أمر غير معتاد وصحيح.',
                ]
                : [
                    'en' => 'Check the '.$grain.'\'s bills are all entered before reading this as a '
                        .'saving — this figure moves on the accounting date, and a bill nobody has '
                        .'entered is not a cost that was not incurred.',
                    'ar' => 'تحقّق من إدخال كل فواتير ذلك الـ'.$grainAr.' قبل قراءة هذا توفيراً — '
                        .'فالرقم يتحرّك بالتاريخ المحاسبي، والفاتورة التي لم يُدخلها أحد ليست كلفةً '
                        .'لم تقع.',
                ],
            report: ['id' => 'financial_summary'],
            limitations: [
                [
                    'en' => 'Posted journal lines on their accounting date, so this says what was '
                        .'booked in the period and not what was paid out of it.',
                    'ar' => 'بنود قيود مرحَّلة بتاريخها المحاسبي، فهذا يقول ما حُمِّل في الفترة لا ما '
                        .'خرج منها.',
                ],
                [
                    'en' => 'A bill entered after the fact still carries its own accounting date, so '
                        .'a period already scanned can gain costs later.',
                    'ar' => 'والفاتورة المُدخَلة لاحقاً تحمل تاريخها المحاسبي، فالفترة المفحوصة قد '
                        .'تكتسب مصروفات بعد فحصها.',
                ],
                [
                    'en' => 'Depreciation is excluded, so the period an asset schedule was posted in '
                        .'does not read as unusual here.',
                    'ar' => 'والإهلاك مستبعَد، فالفترة التي رُحِّل فيها جدول أصول لا تُقرأ غير معتادة '
                        .'هنا.',
                ],
                [
                    'en' => 'An account the mirror has not classified is outside this figure '
                        .'altogether, so a period can be understated rather than unusual.',
                    'ar' => 'والحساب الذي لم تصنّفه المرآة خارج هذا الرقم كلياً، فقد تكون الفترة '
                        .'منقوصة لا غير معتادة.',
                ],
                [
                    'en' => 'Flagged against the median of this series, so a short or irregular '
                        .'series makes a weaker claim than a long steady one.',
                    'ar' => 'وتُعلَّم مقابل وسيط هذه السلسلة، فالسلسلة القصيرة أو غير المنتظمة تجعل '
                        .'الادعاء أضعف من سلسلة طويلة مستقرة.',
                ],
            ],
        )];
    }

    /**
     * What stands beside these costs because nobody knows its kind: one of its months may be the unusual one.
     *
     * @return array{en: string, ar: string}
     */
    private function besideThem(MetricContext $context): array
    {
        $unknown = $this->finance->unclassifiedExpenses($context)->money();

        if ($unknown === null || $unknown->isZero()) {
            return ['en' => '', 'ar' => ''];
        }

        $amount = Figures::money($unknown->toResponseString(), $context->reportingCurrency);

        return [
            'en' => ' Another '.$amount.' of expenses in these dates is of a kind nobody has said, and is not among them.',
            'ar' => ' وهناك مصروفات أخرى في هذه التواريخ قدرها '.Figures::inline($amount).' لم يذكر أحد صنفها، وهي ليست ضمنها.',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Money owed, and whether it is being collected.
 *
 * A balance is a figure at a moment, so the only honest comparison is the same measurement
 * taken at two moments: what was owed at the end of this period against what was owed at the
 * end of the one before it. Both come from `FinanceMetrics::receivablesAsOf()`, the same
 * reading the finance screen this insight links to puts on the page, so the card and the screen
 * behind it cannot disagree.
 *
 * It is worth saying what this detector used to do, because the mistake is an easy one to make
 * again. It read `outstanding_balance` over the period and then over the period before, and
 * called the difference growth. That metric is the residual of the invoices **dated inside the
 * window** — a cohort, not a balance. The earlier window is therefore a different set of
 * invoices that has had a month longer to be paid, so a business invoicing and collecting
 * exactly as it did last month reported growth every month: on the fixture in
 * `ReceivablesInsightTest` it reported 185.7%, urgently, against a balance that never left
 * 270.000 KWD. A cohort compared with an older cohort measures age, not debt.
 *
 * The second half is the collection rate, which is a cohort measure and is stated as one: of
 * what was invoiced in this period, how much has been settled so far. A balance that grows
 * while collections keep pace is a growing business; a balance that grows while collections do
 * not is the thing worth a sentence.
 */
final class Receivables implements AnswersNobody, Detector
{
    use HasLimits;

    private const USUAL = [
        // A tenth more owed than at the end of the period before.
        'percent' => '10',
        // Beyond this the card leads the page rather than sitting in it.
        'urgent' => '25',
    ];

    private const SCALES = ['percent', 'urgent'];

    public function __construct(
        private readonly Reading $reading,
        private readonly FinanceMetrics $finance,
    ) {}

    public function key(): string
    {
        return 'receivables_growth';
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_RECEIVABLES;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $asAt = $context->range->end;
        $previouslyAsAt = $context->range->previous()->end;

        $now = $this->finance->receivablesAsOf($context, $asAt);

        if (! $now->isAvailable()) {
            return Unavailable::metricUnavailable('receivables', 'الذمم المدينة');
        }

        $before = $this->finance->receivablesAsOf($context, $previouslyAsAt);

        if (! $before->isAvailable()) {
            return Unavailable::tooLittleHistory(2, 1, 'comparable periods', 'فترة قابلة للمقارنة');
        }

        $current = $this->reading->amount($now);
        $earlier = $this->reading->amount($before);
        $change = $this->reading->change($current, $earlier);

        if ($current === null || $earlier === null || $change === null) {
            return [];
        }

        if ($change->isLessThan(BigDecimal::of($this->at('percent')))) {
            // Falling or steady. Nothing to say; the finance screen already shows the figure.
            return [];
        }

        $currency = $context->reportingCurrency;
        $nowInline = Figures::inline(Figures::money($current, $currency));
        $beforeInline = Figures::inline(Figures::money($earlier, $currency));
        $percent = $change->toScale(1, RoundingMode::HalfUp);
        $asAtDate = $asAt->toDateString();
        $previousDate = $previouslyAsAt->toDateString();

        // An ISO date is three hyphen-separated runs of digits, and in Arabic prose the
        // bidirectional algorithm reorders them: 2025-12-29 paints as 29-12-2025, which is a
        // readable date and the wrong one. The English strings below need no isolate — a
        // left-to-right figure inside left-to-right prose is never reordered — so only the
        // Arabic half uses these.
        $asAtInline = Figures::inline($asAtDate);
        $previousInline = Figures::inline($previousDate);

        // A cohort figure, and labelled as one: it is the share of *this period's* invoicing
        // that has been settled, not the share of the balance above that was collected.
        $collection = $this->reading->total('collection_rate', $context, $user);
        $rate = $collection->isAvailable() ? $this->reading->amount($collection) : null;

        $body = [
            'en' => 'Owed on '.$asAtDate.': '.$nowInline.'. On '.$previousDate.': '.$beforeInline.'.',
            'ar' => 'المستحق في '.$asAtInline.': '.$nowInline.'. وفي '.$previousInline.': '.$beforeInline.'.',
        ];

        if ($rate !== null) {
            $settled = $rate->toScale(1, RoundingMode::HalfUp);
            $body['en'] .= ' Of what was invoiced in this period, '.$settled.'% has been settled so far.';
            $body['ar'] .= ' ومن المفوتر في هذه الفترة، سُدِّد '.Figures::inline(Figures::percent($settled)).' حتى الآن.';
        }

        // Stated by the detector that knows them. The first two hold of every finding here; the
        // third only of a finding whose body carries the cohort figure, so it is appended rather
        // than written once and hoped over.
        $limitations = [
            [
                'en' => 'A balance read on two dates. An invoice raised and settled between them '
                    .'leaves no trace in the comparison.',
                'ar' => 'رصيد مقروء في تاريخين. والفاتورة التي صدرت وسُدِّدت بينهما لا أثر لها في '
                    .'المقارنة.',
            ],
            [
                'en' => 'Growth says the balance rose, not who owes it: one large new invoice and a '
                    .'general slowdown in payment read alike here.',
                'ar' => 'النمو يقول إن الرصيد ارتفع لا من المدين به: ففاتورة جديدة كبيرة وتباطؤ عام '
                    .'في السداد يُقرآن سواءً هنا.',
            ],
        ];

        if ($rate !== null) {
            $limitations[] = [
                'en' => 'The settled share is a cohort figure: the share of this period\'s '
                    .'invoicing collected so far, not of the balance above.',
                'ar' => 'نسبة المسدَّد رقم أتراب: حصة ما فُوتر في هذه الفترة وحُصّل حتى الآن، لا حصة '
                    .'الرصيد أعلاه.',
            ];
        }

        // A balance that misses books or was approximated says so, as it does on the finance page.
        if ($now->isEstimated() && ($said = $now->basisIn('en')) !== null) {
            $limitations[] = ['en' => $said, 'ar' => (string) $now->basisIn('ar')];
        }

        return [new Insight(
            kind: $this->key(),
            severity: $change->isGreaterThanOrEqualTo(BigDecimal::of($this->at('urgent'))) ? Insight::URGENT : Insight::NOTABLE,
            title: [
                'en' => 'Receivables grew '.$percent.'%',
                'ar' => 'الذمم المدينة نمت '.Figures::inline(Figures::percent($percent)),
            ],
            body: $body,
            figures: [
                'current' => Figures::money($current, $currency),
                'previous' => Figures::money($earlier, $currency),
                // The two dates the balances were read at, so the pair of figures above can be
                // checked against the finance screen rather than taken on trust.
                'as_at' => $asAtDate,
                'previously_as_at' => $previousDate,
                'change_percent' => Figures::percent($percent),
                'collection_rate' => Figures::percent($rate),
            ],
            where: ['route' => '/finance', 'query' => ['view' => 'receivables']],
            method: [
                'en' => 'The receivable balance as at '.$asAtDate.' against the same balance as at '
                    .$previousDate.': every posted receivable line up to that date, less whatever had '
                    .'been reconciled against it by then. One measurement taken twice, never a sum '
                    .'across dates. Reported at '.$this->at('percent').'% growth or more, urgent at '
                    .$this->at('urgent').'%.',
                'ar' => 'رصيد الذمم المدينة في '.$asAtInline.' مقابل الرصيد نفسه في '.$previousInline
                    .': كل قيد ذمم مرحَّل حتى ذلك التاريخ، ناقص ما سُوِّي مقابله حتى حينه. قياس واحد '
                    .'يُؤخذ مرتين، ولا يُجمع أبداً عبر التواريخ. يُعرض عند نمو '
                    .Figures::inline($this->at('percent').'%').' فأكثر، وعاجل عند '
                    .Figures::inline($this->at('urgent').'%').'.',
            ],
            // Read off the sign of the measured change rather than asserted. The guard above
            // means only a rise is reported today, and if that ever changes the arrow follows.
            direction: $change->isPositive() ? Insight::UP : Insight::DOWN,
            companyIds: $context->companyIds,
            weight: (float) $percent->__toString(),
            action: [
                'en' => 'Open the receivables ageing report and work the oldest balances first, '
                    .'then check whether terms longer than the usual are being granted.',
                'ar' => 'افتح تقرير أعمار الذمم وابدأ بأقدم الأرصدة، ثم انظر هل تُمنح شروط سداد أطول '
                    .'من المعتاد.',
            ],
            report: ['id' => 'receivables_ageing'],
            limitations: $limitations,
        )];
    }
}

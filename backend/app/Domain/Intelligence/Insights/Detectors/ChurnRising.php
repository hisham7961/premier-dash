<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\Subscriptions\SubscriptionMovement;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Subscribers leaving faster than they were.
 *
 * The second of §39's two subscription-health observations, and deliberately not the same question
 * as {@see RecurringRevenueShift}: a book can grow while churn rises, because new subscriptions
 * mask departures. An owner who is told only that recurring revenue went up learns nothing about a
 * retention problem that is being papered over by sales.
 *
 * **Period against the one before it, both measured the same way.** Churn is a rate, and a rate
 * needs a denominator and a comparison: the denominator is the opening book of each period, and the
 * comparison is the period of the same length immediately before. Both are measured through the
 * same bridge against the same observations, so the two rates are commensurable by construction
 * rather than by assumption.
 *
 * **Both periods must be in the record.** The earlier window reaches further back than the one on
 * screen, so it is the first thing the observed history fails to cover. Where it is not covered the
 * detector says so rather than comparing against a window measured from a later start, which would
 * shorten the denominator and manufacture a rise. This is the single most likely way this detector
 * could lie, and it is the one it refuses outright.
 *
 * **Two rates, and the money one leads.** Revenue churn is what left the book; customer churn is
 * how many accounts left. They diverge in the way that matters most — a month in which one large
 * account and no small ones leave has low customer churn and high revenue churn — so both are on
 * the card and the title names whichever rose more.
 */
final class ChurnRising implements AnswersNobody, Detector
{
    use HasLimits;

    private const USUAL = [
        // Percentage points of increase below which this is noise.
        'points' => '1',
        // Percentage points at which it leads the page.
        'urgent' => '5',
    ];

    private const SCALES = ['points', 'urgent'];

    /** A rate measured on fewer opening subscriptions than this is one departure, not a trend. */
    private const MIN_OPENING = 4;

    public function __construct(private readonly SubscriptionMovement $movement) {}

    public function key(): string
    {
        return 'churn_rising';
    }

    public function permission(): ?string
    {
        // §27's `sales.view_subscriptions`, not the broad `sales.view` this detector was written
        // on before that key existed. The card states a figure from the recurring-revenue book,
        // which is what the narrower key is described to the owner as covering, and the report and
        // the metrics behind the same figures moved with it — a key that gates the report and not
        // the card announcing the same number on the home screen gates nothing. It refines
        // `sales.view`, so no role loses the card: every role holding the parent holds this.
        return Permissions::SALES_VIEW_SUBSCRIPTIONS;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $range = $context->range;
        $days = max(1, $range->days());
        $previous = DateRange::of(
            $range->start->subDays($days),
            $range->start->subDay(),
            'custom',
        );

        // The earlier window first: it reaches further back, so it is what the record is likeliest
        // not to cover, and a refusal naming the earlier window is the honest answer.
        $before = $this->movement->bridge($context, $previous);

        /*
         * Coverage has THREE states and this gate used to test one of them.
         *
         * `available` is false only for `not_covered` — no observation inside the window at all.
         * The third state is `partial`, which includes the case that matters here: the window
         * begins before the first observation, so the bridge moves `measured_from` forward and
         * answers over the part of it the record reaches. That is the right behaviour for a
         * LEVEL, and it is fatal for a RATE compared against another window: the earlier window
         * is then shorter than the current one, less churn lands in it, and churn reads as having
         * risen — reaching URGENT at five points. It is the shape of the first weeks after a
         * connection is made, which is precisely when an owner is looking.
         *
         * So the earlier window is refused where it was measured from later than it was asked
         * for, with the same answer the uncovered case gives. The class docblock promises this
         * outright, and the alternative — keeping the card and disclosing the truncation, which
         * `RecurringRevenueShift` does for a level — would still be two unequal windows
         * presented as a comparison.
         *
         * A `partial` window whose gaps are in the MIDDLE is not refused: its measurement starts
         * where it was asked to, the coverage block says how many days were observed, and the
         * rate is over the window it names.
         */
        $truncated = $before['available'] === true
            && (string) $before['measured_from'] > $previous->startDate();

        if ($before['available'] !== true || $truncated) {
            /** @var array<string, mixed> $coverage */
            $coverage = $before['coverage'];

            return Unavailable::noObservedHistory(
                'subscription value',
                'قيمة الاشتراكات',
                $coverage['observed_from'] === null ? null : (string) $coverage['observed_from'],
            );
        }

        $now = $this->movement->bridge($context, $range);

        if ($now['available'] !== true) {
            /** @var array<string, mixed> $coverage */
            $coverage = $now['coverage'];

            return Unavailable::noObservedHistory(
                'subscription value',
                'قيمة الاشتراكات',
                $coverage['observed_from'] === null ? null : (string) $coverage['observed_from'],
            );
        }

        /** @var array{opening:int} $nowCounts */
        $nowCounts = $now['counts'];
        /** @var array{opening:int} $beforeCounts */
        $beforeCounts = $before['counts'];

        // A rate over two or three subscriptions swings by fifty points when one leaves. Said as
        // too little history rather than returned empty, because an owner with four subscriptions
        // should know the check could not run instead of reading its silence as health.
        if ($nowCounts['opening'] < self::MIN_OPENING || $beforeCounts['opening'] < self::MIN_OPENING) {
            return Unavailable::tooLittleHistory(
                self::MIN_OPENING,
                min($nowCounts['opening'], $beforeCounts['opening']),
                'subscriptions billing at the start of each period',
                'اشتراكات تُفوتر في بداية كل مدة',
            );
        }

        $revenueNow = self::rate($now, 'revenue_churn');
        $revenueBefore = self::rate($before, 'revenue_churn');
        $customerNow = self::rate($now, 'customer_churn');
        $customerBefore = self::rate($before, 'customer_churn');

        /*
         * Either window may have withheld its rates, and silence is the wrong answer to that.
         *
         * `SubscriptionMovement::rates()` withholds the four retention rates where more than a
         * tenth of the contracts that closed are renewals it could not match to a successor —
         * the owner's decision of 2026-12-19. This detector's whole input is two of those rates,
         * so there is nothing to compare; returning `[]` would put that on the screen as "churn
         * did not rise", which is exactly the reading this class refuses elsewhere for a window
         * the record does not reach. The bridge's own sentence is repeated verbatim, because it
         * names the count and this detector would only paraphrase it.
         *
         * Reported under `metric_unavailable`: the figure this check needs is genuinely not
         * available for the scope, and the reason beside it says why.
         */
        $thisPeriod = $now['rates_withheld'] === true;

        if ($thisPeriod || $before['rates_withheld'] === true) {
            $withheld = $thisPeriod ? $now : $before;

            return new Unavailable(Unavailable::METRIC_UNAVAILABLE, [
                'en' => 'Churn cannot be measured over '.($thisPeriod ? 'this period' : 'the period before this one')
                    .'. '.(string) $withheld['rates_reason'],
                'ar' => 'لا يمكن قياس الانتهاء خلال '.($thisPeriod ? 'هذه المدة' : 'المدة السابقة لها')
                    .'. '.(string) $withheld['rates_reason_ar'],
            ]);
        }

        if ($revenueNow === null || $revenueBefore === null) {
            return [];
        }

        $revenueRise = $revenueNow->minus($revenueBefore);
        $customerRise = $customerNow !== null && $customerBefore !== null
            ? $customerNow->minus($customerBefore)
            : null;

        $biggest = $customerRise !== null && $customerRise->isGreaterThan($revenueRise)
            ? $customerRise
            : $revenueRise;

        if ($biggest->isLessThan(BigDecimal::of($this->at('points')))) {
            return [];
        }

        return [$this->insight(
            $now,
            $before,
            $revenueNow,
            $revenueBefore,
            $customerNow,
            $customerBefore,
            $biggest,
            $customerRise !== null && $customerRise->isGreaterThan($revenueRise) ? 'customers' : 'revenue',
        )];
    }

    /**
     * @param  array<string, mixed>  $now
     * @param  array<string, mixed>  $before
     */
    private function insight(
        array $now,
        array $before,
        BigDecimal $revenueNow,
        BigDecimal $revenueBefore,
        ?BigDecimal $customerNow,
        ?BigDecimal $customerBefore,
        BigDecimal $rise,
        string $leads,
    ): Insight {
        $currency = (string) $now['currency'];
        $earlierFrom = (string) $before['measured_from'];
        $earlierTo = (string) $before['measured_to'];
        /*
         * `customers_lost` and not `customers_with_a_churned_contract`. The sentence below says
         * "N customers stopped billing", and that is the first of the two: customers billing at
         * the opening and not at the close. The other counts customers holding at least one
         * churned contract, which includes a customer who cancelled one of three and goes on
         * paying for two — stating that number as "stopped billing" was wrong.
         */
        /** @var array{churned:int, customers_lost:int, opening:int} $counts */
        $counts = $now['counts'];
        /*
         * A rise in a rate is measured in percentage POINTS, and `Figures::percent()` appends a
         * per-cent sign. Through it the title read 'Revenue churn rose 25.0% points', which is
         * ambiguous between a 25-point rise and a 25 per cent relative one — churn going 25%→31.25%
         * against 25%→50% — on a card that can lead the page at URGENT. Grouped, not re-rounded
         * at a second place: the scale is taken here because the figure arrives at the engine's
         * own precision and the phrase states one decimal.
         */
        $points = Figures::group((string) $rise->toScale(1, RoundingMode::HalfUp));
        $churned = (string) Figures::money((string) $now['churned'], $currency);

        $pair = static fn (?BigDecimal $a, ?BigDecimal $b): string => $a === null || $b === null
            ? '—'
            : Figures::percent((string) $b, 1).' to '.Figures::percent((string) $a, 1);
        $pairAr = static fn (?BigDecimal $a, ?BigDecimal $b): string => $a === null || $b === null
            ? '—'
            : 'من '.Figures::inline(Figures::percent((string) $b, 1)).' إلى '
                .Figures::inline(Figures::percent((string) $a, 1));

        $body = $leads === 'customers'
            ? 'Customer churn went from '.$pair($customerNow, $customerBefore).' between the two '
                .'periods, and revenue churn from '.$pair($revenueNow, $revenueBefore).'. '
                .$counts['customers_lost'].' customer'
                .($counts['customers_lost'] === 1 ? '' : 's').' stopped billing, on '
                .$counts['churned'].' subscription'.($counts['churned'] === 1 ? '' : 's')
                .' worth '.$churned.' a month.'
            : 'Revenue churn went from '.$pair($revenueNow, $revenueBefore).' between the two '
                .'periods, and customer churn from '.$pair($customerNow, $customerBefore).'. '
                .$counts['churned'].' subscription'.($counts['churned'] === 1 ? '' : 's')
                .' worth '.$churned.' a month stopped billing, across '
                .$counts['customers_lost'].' customer'
                .($counts['customers_lost'] === 1 ? '' : 's').'.';

        $bodyAr = $leads === 'customers'
            ? 'ارتفع انتهاء العملاء '.$pairAr($customerNow, $customerBefore).' بين المدتين، '
                .'وانتهاء الإيراد '.$pairAr($revenueNow, $revenueBefore).'. وتوقّف '
                .Figures::inline((string) $counts['customers_lost']).' عميلاً عن الفوترة، على '
                .Figures::inline((string) $counts['churned']).' اشتراكاً قيمتها '
                .Figures::inline($churned).' شهرياً.'
            : 'ارتفع انتهاء الإيراد '.$pairAr($revenueNow, $revenueBefore).' بين المدتين، '
                .'وانتهاء العملاء '.$pairAr($customerNow, $customerBefore).'. وتوقّف '
                .Figures::inline((string) $counts['churned']).' اشتراكاً قيمتها '
                .Figures::inline($churned).' شهرياً عن الفوترة، لدى '
                .Figures::inline((string) $counts['customers_lost']).' عميلاً.';

        return new Insight(
            kind: $this->key(),
            severity: $rise->isGreaterThanOrEqualTo(BigDecimal::of($this->at('urgent')))
                ? Insight::URGENT
                : Insight::NOTABLE,
            title: [
                'en' => $leads === 'customers'
                    ? 'Customer churn rose '.$points.' points'
                    : 'Revenue churn rose '.$points.' points',
                'ar' => $leads === 'customers'
                    ? 'ارتفع انتهاء العملاء '.Figures::inline($points).' نقطة'
                    : 'ارتفع انتهاء الإيراد '.Figures::inline($points).' نقطة',
            ],
            body: ['en' => $body, 'ar' => $bodyAr],
            figures: [
                'revenue_churn' => (string) $revenueNow,
                'revenue_churn_before' => (string) $revenueBefore,
                'customer_churn' => $customerNow === null ? null : (string) $customerNow,
                'customer_churn_before' => $customerBefore === null ? null : (string) $customerBefore,
                'churn_change_points' => (string) $rise,
                'churned_recurring' => (string) $now['churned'],
                'currency' => $currency,
                'subscriptions_churned' => $counts['churned'],
                'customers_lost' => $counts['customers_lost'],
                'subscriptions_opening' => $counts['opening'],
                'net_revenue_retention' => $now['rates']['net_revenue_retention'] ?? null,
                // Which of the two rates rose more, so the card can be read without the prose.
                'leading_rate' => $leads,
            ],
            where: [
                'route' => '/subscriptions',
                'query' => [],
            ],
            method: [
                'en' => 'Churn over the period against the period of the same length immediately '
                    .'before it, both measured from observations this platform records as it '
                    .'synchronises — Odoo keeps no history of a subscription\'s value, and nothing '
                    .'before the first observation is reconstructed. Revenue churn is the monthly '
                    .'amount on contracts that stopped billing, over the opening book; customer '
                    .'churn is the number of customers that stopped, over the customers billing at '
                    .'the start. A period the record does not reach is refused rather than measured '
                    .'from a later start, which would shorten the denominator and manufacture a '
                    .'rise. A paused contract counts as churn, because it bills nothing. Both '
                    .'periods need at least '.self::MIN_OPENING.' subscriptions billing at their '
                    .'start, because one departure out of three is a swing and not a trend. '
                    .'Reported from a rise of '.$this->at('points').' percentage point and led as '
                    .'urgent from '.$this->at('urgent').'.',
                'ar' => 'الانتهاء خلال المدة مقابل المدة المساوية لها طولاً السابقة لها مباشرة، '
                    .'وكلتاهما مقيستان من ملاحظات تسجّلها هذه المنصة أثناء المزامنة — فأودو لا '
                    .'يحتفظ بتاريخ قيمة الاشتراك، ولا يُعاد بناء شيء قبل أول ملاحظة. وانتهاء '
                    .'الإيراد هو المبلغ الشهري على العقود التي توقّفت عن الفوترة منسوباً إلى دفتر '
                    .'الافتتاح؛ وانتهاء العملاء هو عدد العملاء الذين توقّفوا منسوباً إلى العملاء '
                    .'المفوترين في البداية. والمدة التي لا يبلغها السجلّ تُرفَض بدل قياسها من بداية '
                    .'أحدث، فذلك يقصّر المقام ويصنع ارتفاعاً. والعقد الموقوف يُحتسب انتهاءً، لأنه لا '
                    .'يُفوتر شيئاً. وتحتاج كلتا المدتين إلى '
                    .Figures::inline((string) self::MIN_OPENING).' اشتراكات على الأقل تُفوتر في '
                    .'بدايتها، لأن مغادرة واحد من ثلاثة تذبذبٌ لا اتجاه. ويُعرض من ارتفاع '
                    .Figures::inline($this->at('points')).' نقطة مئوية ويتصدّر عاجلاً من '
                    .Figures::inline($this->at('urgent')).'.',
            ],
            direction: Insight::UP,
            companyIds: [],
            weight: (float) (string) $rise,
            period: [
                'start' => (string) $now['measured_from'],
                'end' => (string) $now['measured_to'],
            ],
            action: [
                'en' => 'Read which accounts stopped billing in each period before concluding '
                    .'anything about why, and check whether any were paused rather than cancelled.',
                'ar' => 'اقرأ أيّ الحسابات توقّفت عن الفوترة في كل مدة قبل استنتاج أيّ شيء عن '
                    .'السبب، وتحقّق هل أُوقف أيٌّ منها بدل أن يُلغى.',
            ],
            report: ['id' => 'sales_orders'],
            limitations: [
                [
                    'en' => 'Measured from observations this platform records as it synchronises, '
                        .'because Odoo keeps no history of a subscription\'s value.',
                    'ar' => 'مقيس من ملاحظات تسجّلها هذه المنصة أثناء المزامنة، لأن أودو لا يحتفظ '
                        .'بتاريخ قيمة الاشتراك.',
                ],
                [
                    'en' => 'A contract Odoo has paused counts as churn, because a paused contract '
                        .'bills nothing. It returns as new if it resumes, so a seasonal pause reads '
                        .'as a departure and a return.',
                    'ar' => 'والعقد الذي أوقفه أودو يُحتسب انتهاءً، لأن العقد الموقوف لا يُفوتر '
                        .'شيئاً. ويعود جديداً إن استؤنف، فالإيقاف الموسمي يُقرأ مغادرةً ثم عودة.',
                ],
                [
                    'en' => 'A contract Odoo has renewed into a successor is netted off against '
                        .'that successor where Odoo records the link between them, so only the '
                        .'difference between the two contracts is reported as change and nothing '
                        .'is counted as churn. Where the link is not recorded — a database whose Odoo does not '
                        .'carry the field, or a successor outside the companies being measured — '
                        .'the whole amount still leaves the book as churn. Where such contracts reach '
                        .'a tenth of those that closed, the four retention rates are withheld '
                        .'altogether and this card is not raised at all.',
                    'ar' => 'والعقد الذي جدّده أودو إلى عقد لاحق يُخصم مقابل خلفه حيث يسجّل أودو '
                        .'الرابط بينهما، فلا يُعرض إلا الفرق بين العقدين تغيّراً ولا يُحتسب شيء '
                        .'انتهاءً. وحيث لا يكون '
                        .'الرابط مسجّلاً — قاعدة لا يحمل أودو فيها الحقل، أو خلف خارج الشركات '
                        .'المقيسة — يغادر المبلغ كاملاً الدفتر انتهاءً. وحيث تبلغ هذه العقود عُشر '
                        .'ما أُقفل تُحجَب معدّلات الاحتفاظ الأربعة كلها ولا تُعرض هذه البطاقة أصلاً.',
                ],
                [
                    'en' => 'A rate measured over the comparison window alone. Two periods are a '
                        .'comparison and not a trend, and the earlier period is the one the record '
                        .'is likeliest not to reach.',
                    'ar' => 'ومعدّل مقيس على نافذة المقارنة وحدها. فمدّتان مقارنةٌ لا اتجاه، '
                        .'والمدة الأسبق هي التي يُرجَّح ألا يبلغها السجلّ.',
                ],
                ...($now['is_complete'] ? [] : [['en' => (string) $now['incomplete'], 'ar' => (string) $now['incomplete_ar']]]),
                /*
                 * The window MEASURED, not the window asked for. The two are the same now that
                 * a truncated earlier window is refused above, and this reads from the bridge
                 * all the same: the figure's own account of what it covered is the only thing
                 * that cannot drift away from it. `period` above has always done so.
                 */
                [
                    'en' => 'The earlier period compared is '.$earlierFrom.' to '.$earlierTo.'.',
                    'ar' => 'والمدة الأسبق المقارَنة هي من '.Figures::inline($earlierFrom)
                        .' إلى '.Figures::inline($earlierTo).'.',
                ],
            ],
        );
    }

    /**
     * One of the bridge's own rates as a decimal, or null where it published none.
     *
     * @param  array<string, mixed>  $bridge
     */
    private static function rate(array $bridge, string $key): ?BigDecimal
    {
        /** @var array<string, ?string> $rates */
        $rates = $bridge['rates'];
        $value = $rates[$key] ?? null;

        return $value === null ? null : BigDecimal::of($value)->toScale(1, RoundingMode::HalfUp);
    }
}

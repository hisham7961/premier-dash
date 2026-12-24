<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\Reorder\DemandRate;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Stock that will take far longer to sell than the business holds stock for.
 *
 * The companion to {@see InventoryShortage} and the opposite end of the same engines, but the
 * figure it needs is not the one next door. `ReorderRecommendation::coverDays` sounds like days of
 * cover and is not: it is the *window an order has to cover*, the supplier wait plus the review
 * interval. How long the shelf actually lasts is `DemandRate::daysToConsume()`, and reading the
 * wrong one would have produced a detector reporting every product in the catalogue as excess.
 *
 * **Against the ceiling the owner set, and only otherwise against a derived one.** §34 lets a
 * maximum coverage be configured per product, brand or company, and where it exists it is the
 * business's own answer to "how much is too much" - nothing here improves on it. Where it does not,
 * the comparison is four times the supply window, which is measured rather than invented: a
 * business whose supplier takes ten days and whose list is read weekly has no use for two years of
 * stock. The card says which of the two it used, because they are different claims.
 *
 * Where neither exists - no ceiling set and no supplier wait ever measured - the supply window is
 * nought, four times nought is nought, and a product with any cover at all clears a ceiling of a
 * single day. So a measured cover is not reported at all in that case: there is nothing to call it
 * excessive against, and inventing a number of days would be this detector deciding how much stock
 * a business it has never measured ought to hold. The other two shapes need no ceiling and stand.
 *
 * **Three shapes of excess, and they are not the same observation.** A shelf nothing has moved off
 * is the strongest and is reported with no day count at all, because there is none - naming one
 * would be a claim about a rate of nought. A product the measured rate does not consume inside ten
 * years is the second. A product with a real cover figure beyond its ceiling is the third, and the
 * only one that can be put in days. Where demand could not be measured at all there is no finding:
 * that is §30's data quality, not this.
 *
 * **No money on the card.** Capital tied up is what makes excess matter, and stock value is behind
 * `inventory.view_valuation` while this detector is behind `inventory.view`. Rather than show a
 * figure to some readers and not others, the card says how long the stock will last and against
 * what, and the linked report shows the money to whoever may see it.
 */
final class ExcessInventory implements AnswersNobody, Detector
{
    use HasLimits;

    /** Cover measured. */
    private const MEASURED = 'measured';

    /** Demand measured, and it is nought: nothing is going out. */
    private const NOTHING_GOING_OUT = 'nothing_going_out';

    /** Demand measured and positive, and it does not consume the shelf inside the horizon. */
    private const BEYOND_HORIZON = 'beyond_horizon';

    /** Multiples of the supply window that count as too much, where no ceiling is configured. */
    private const WINDOWS = 4;

    /** Products read, most units on hand first. */
    private const CANDIDATES = 25;

    /** Cards an owner is shown at once. */
    private const MAX_FINDINGS = 5;

    public function __construct(
        private readonly QueryEngine $engine,
        private readonly Reading $reading,
        private readonly ReorderEngine $reorder,
    ) {}

    public function key(): string
    {
        return 'excess_inventory';
    }

    public function alsoNeeds(Insight $found): array
    {
        return [Permissions::SALES_VIEW];
    }

    public function permission(): ?string
    {
        return Permissions::INVENTORY_VIEW;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $candidates = $this->fullestShelves($context, $user);

        if ($candidates === []) {
            return [];
        }

        $recommendations = $this->reorder->recommend($candidates, $context);
        $today = BusinessTime::today();
        $found = [];

        foreach ($recommendations as $byProduct) {
            foreach ($byProduct as $recommendation) {
                $excess = $this->excess($recommendation, $today);

                if ($excess !== null) {
                    $found[] = $excess;
                }
            }
        }

        if ($found === []) {
            return [];
        }

        usort($found, static fn (array $a, array $b): int => $b['rank'] <=> $a['rank']);

        return array_map(
            fn (array $excess): Insight => $this->insight($excess, $context),
            array_slice($found, 0, self::MAX_FINDINGS),
        );
    }

    /**
     * Whether this product's shelf outlasts what the business holds stock for, and by what.
     *
     * @return array{recommendation: ReorderRecommendation, free: BigDecimal, cover: ?int, basis: string, ceiling: ?int, configured: bool, extrapolated: bool, rank: int}|null
     */
    private function excess(ReorderRecommendation $recommendation, CarbonImmutable $today): ?array
    {
        $demand = $recommendation->demand;

        // Nothing could be measured, so nothing can be said. A product whose history the mirror
        // does not hold is not a product with too much stock; it is a product nobody has read.
        if (! $demand->available) {
            return null;
        }

        $free = $recommendation->position->free();

        if ($free->isLessThanOrEqualTo(0)) {
            return null;
        }

        $configured = $recommendation->policy->maxCoverageDays;
        // Nought where no wait was ever measured, and a ceiling of nought days is not a ceiling.
        $derived = $recommendation->targetDays > 0
            ? self::WINDOWS * $recommendation->targetDays
            : null;
        $ceiling = $configured ?? $derived;
        $quiet = $demand->isQuiet();
        $cover = $quiet ? null : $demand->daysToConsume($free, $today);

        $basis = match (true) {
            $quiet => self::NOTHING_GOING_OUT,
            $cover === null => self::BEYOND_HORIZON,
            default => self::MEASURED,
        };

        // A cover in days is a finding only against something. With no ceiling set and no supply
        // window measured there is nothing to exceed, and the other two shapes do not need one.
        if ($basis === self::MEASURED && ($ceiling === null || $cover <= $ceiling)) {
            return null;
        }

        return [
            'recommendation' => $recommendation,
            'free' => $free,
            'cover' => $cover,
            'basis' => $basis,
            'ceiling' => $ceiling,
            'configured' => $configured !== null,
            // Whether the cover runs past the months the forecast actually projects. §33 projects
            // six monthly buckets and `over()` carries the last bucket's rate forward beyond them,
            // so a cover of two years is three months of forecast and twenty-one of extrapolation.
            // A reader told "608 days" without being told that has been given a precision the
            // evidence does not carry.
            'extrapolated' => match ($basis) {
                self::NOTHING_GOING_OUT => false,
                self::BEYOND_HORIZON => true,
                default => $demand->extendsBeyond((int) $cover, $today),
            },
            // Days of cover, which orders the three shapes against each other as well as it can:
            // a shelf nothing moves off ranks one above the horizon, because ten years at a
            // measured rate is still a rate and nothing at all is not.
            'rank' => match ($basis) {
                self::NOTHING_GOING_OUT => DemandRate::HORIZON_DAYS + 1,
                self::BEYOND_HORIZON => DemandRate::HORIZON_DAYS,
                default => (int) $cover,
            },
        ];
    }

    /**
     * @param  array{recommendation: ReorderRecommendation, free: BigDecimal, cover: ?int, basis: string, ceiling: ?int, configured: bool, extrapolated: bool, rank: int}  $excess
     */
    private function insight(array $excess, MetricContext $context): Insight
    {
        $recommendation = $excess['recommendation'];
        $name = $recommendation->productName;
        $nameAr = Figures::name($name);
        $unit = $recommendation->position->unit;
        $free = (string) $excess['free']->toScale(3, RoundingMode::HalfUp);
        $quantity = $unit === null ? $free : $free.' '.$unit;
        $years = (int) floor(DemandRate::HORIZON_DAYS / 365);

        $limitations = [
            [
                'en' => 'The products with the most units on hand are examined, which is not the '
                    .'same as the most capital tied up: a thousand cheap items outrank a dozen '
                    .'expensive ones here.',
                'ar' => 'تُفحص المنتجات الأكثر وحداتٍ متاحةً، وليس ذلك كالأكثر رأسَ مالٍ محتجزاً: '
                    .'فألف صنف رخيص يسبق هنا اثني عشر صنفاً غالياً.',
            ],
            [
                'en' => 'The cover assumes demand continues at the rate measured, so a seasonal '
                    .'product reads as excess out of season.',
                'ar' => 'والتغطية تفترض استمرار الطلب بالمعدل المقيس، فالمنتج الموسمي يُقرأ '
                    .'مخزوناً زائداً خارج موسمه.',
            ],
            [
                'en' => 'A snapshot of stock as the mirror last read it, and stock held for a '
                    .'contract is not told apart from stock nobody wants.',
                'ar' => 'ولقطة للمخزون كما قرأته المرآة آخر مرة، والمخزون المحجوز لعقد لا يُميَّز '
                    .'من المخزون الذي لا يريده أحد.',
            ],
        ];

        if ($excess['ceiling'] === null) {
            $limitations[] = [
                'en' => 'No maximum coverage is set for this product and no supplier wait has been '
                    .'measured, so there is nothing here to call the quantity excessive against: '
                    .'the finding rests on the demand rate alone.',
                'ar' => 'ولا أقصى تغطية محدَّدة لهذا المنتج ولا مهلة مورّد مقيسة، فليس هنا ما '
                    .'تُقاس عليه زيادة الكمية: والملاحظة قائمة على معدّل الطلب وحده.',
            ];
        } elseif (! $excess['configured']) {
            $limitations[] = [
                'en' => 'No maximum coverage is set for this product, so the ceiling is derived '
                    .'from the supply window rather than stated by the business.',
                'ar' => 'ولا أقصى تغطية محدَّدة لهذا المنتج، فالسقف مشتقٌّ من نافذة التوريد لا '
                    .'مقرَّرٌ من العمل.',
            ];
        }

        if ($excess['extrapolated']) {
            $limitations[] = [
                'en' => 'The cover runs past the months the forecast projects, beyond which the '
                    .'last projected rate is carried forward, so most of this figure is '
                    .'extrapolation rather than forecast.',
                'ar' => 'وتمتدّ التغطية إلى ما بعد الأشهر التي يتوقّعها النموذج، وما بعدها يُحمل '
                    .'عليه آخر معدّل متوقَّع، فأكثر هذا الرقم استقراءٌ لا توقّع.',
            ];
        }

        $against = match (true) {
            $excess['ceiling'] === null => '',
            $excess['configured'] => ', against the '.$excess['ceiling'].'-day ceiling set for it',
            default => ', against '.$excess['ceiling'].' days — '.self::WINDOWS.' times the '
                .$recommendation->targetDays.'-day window an order has to cover',
        };
        $againstAr = match (true) {
            $excess['ceiling'] === null => '',
            $excess['configured'] => '، مقابل سقف '
                .Figures::inline((string) $excess['ceiling']).' يوماً المحدَّد له',
            default => '، مقابل '.Figures::inline((string) $excess['ceiling']).' يوماً، أي '
                .Figures::inline((string) self::WINDOWS).' أضعاف نافذة '
                .Figures::inline((string) $recommendation->targetDays).' يوماً التي يغطّيها الطلب',
        };

        return new Insight(
            kind: $this->key(),
            // Never urgent. Stock already bought cannot be un-bought this morning, and a page
            // that marks it urgent pushes aside the findings an owner can still act on today.
            severity: Insight::NOTABLE,
            title: [
                'en' => match ($excess['basis']) {
                    self::NOTHING_GOING_OUT => 'Nothing has gone out of '.$name,
                    self::BEYOND_HORIZON => $name.' has over '.$years.' years of stock',
                    default => $name.' has '.$excess['cover'].' days of stock',
                },
                'ar' => match ($excess['basis']) {
                    self::NOTHING_GOING_OUT => 'لم يخرج شيء من '.$nameAr,
                    self::BEYOND_HORIZON => 'لدى '.$nameAr.' مخزون يفوق '
                        .Figures::inline((string) $years).' سنوات',
                    default => 'لدى '.$nameAr.' مخزون '
                        .Figures::inline((string) $excess['cover']).' يوماً',
                },
            ],
            body: [
                'en' => $quantity.' free'.$against.'. '
                    .match ($excess['basis']) {
                        self::NOTHING_GOING_OUT => 'Demand was measured over the trailing history '
                            .'and came to nothing. That says nothing has gone out, not that the '
                            .'stock cannot be sold.',
                        self::BEYOND_HORIZON => 'At the measured rate it is not consumed inside '
                            .$years.' years.',
                        default => 'At the measured demand rate.',
                    },
                'ar' => Figures::inline($quantity).' حرّة'.$againstAr.'. '
                    .match ($excess['basis']) {
                        self::NOTHING_GOING_OUT => 'وقد قيس الطلب على التاريخ السابق فكان لا شيء. '
                            .'وهذا يقول إن شيئاً لم يخرج، لا إن المخزون غير قابل للبيع.',
                        self::BEYOND_HORIZON => 'وبالمعدل المقيس لا يُستهلك خلال '
                            .Figures::inline((string) $years).' سنوات.',
                        default => 'بمعدل الطلب المقيس.',
                    },
            ],
            figures: [
                'product' => $name,
                'free' => $free,
                'unit' => $unit,
                'cover_days' => $excess['cover'],
                // Which of the three shapes this is, so a reader comparing findings does not have
                // to read an English sentence to learn whether a day count exists.
                'cover_basis' => $excess['basis'],
                'ceiling_days' => $excess['ceiling'],
                // Whose ceiling: the owner's own setting, or the supply window it was derived from.
                'ceiling_basis' => match (true) {
                    $excess['ceiling'] === null => 'none',
                    $excess['configured'] => 'configured',
                    default => 'supply_window',
                },
                'demand_per_day' => (string) $recommendation->demand->perDay()->toScale(3, RoundingMode::HalfUp),
                // Whether the day count reaches past the forecast's own months.
                'beyond_forecast' => $excess['extrapolated'],
            ],
            where: [
                'route' => '/stock',
                'query' => ['product' => (string) $recommendation->productId],
            ],
            method: [
                'en' => 'Free stock — on hand less what is already promised to customers — divided '
                    .'by the demand rate measured over the trailing history, against the maximum '
                    .'coverage set for the product where there is one and otherwise '.self::WINDOWS
                    .' times the window an order has to cover, which is the measured supplier wait '
                    .'plus the review interval. The '.self::CANDIDATES.' products with the most '
                    .'units on hand are examined. A product whose demand could not be measured at '
                    .'all is not reported: an unread history is not too much stock. Nor is a cover '
                    .'in days reported where no maximum coverage is set and no supplier wait has '
                    .'ever been measured, because then there is nothing to exceed.',
                'ar' => 'المخزون الحر — المتاح ناقص ما وُعد به العملاء — مقسوماً على معدل الطلب '
                    .'المقيس على التاريخ السابق، مقابل أقصى تغطية محدَّدة للمنتج إن وُجدت وإلا '
                    .Figures::inline((string) self::WINDOWS).' أضعاف النافذة التي يغطّيها الطلب، '
                    .'وهي مدة انتظار المورّد المقيسة زائد فترة المراجعة. وتُفحص أكبر '
                    .Figures::inline((string) self::CANDIDATES).' منتجات من حيث الوحدات المتاحة. '
                    .'والمنتج الذي تعذّر قياس طلبه أصلاً لا يُعرض: فالتاريخ غير المقروء ليس '
                    .'مخزوناً زائداً. ولا تُعرض تغطية بالأيام حيث لا أقصى تغطية محدَّدة ولا مهلة '
                    .'مورّد قيست يوماً، إذ لا شيء حينها يُتجاوز.',
            ],
            // Stock is up against what it should be, which is the unfavourable direction for a
            // figure the registry already marks as one where less is better.
            direction: Insight::UP,
            companyIds: [$recommendation->companyId],
            weight: (float) $excess['rank'],
            subject: (string) $recommendation->productId,
            named: [['kind' => 'product', 'id' => $recommendation->productId, 'name' => $name]],
            action: [
                'en' => 'Read the lots and their expiry dates before ordering any more of it, and '
                    .'check nothing is held for a contract: stock put aside for one customer looks '
                    .'exactly like stock nobody wants here.',
                'ar' => 'اقرأ الدفعات وتواريخ انتهائها قبل طلب المزيد منه، وتحقّق من أن لا شيء '
                    .'محجوز لعقد: فالمخزون الموضوع جانباً لعميل واحد يبدو هنا تماماً كالمخزون '
                    .'الذي لا يريده أحد.',
            ],
            report: ['id' => 'inventory_balances'],
            limitations: $limitations,
        );
    }

    /**
     * The products carrying the most units, which is who the question is about.
     *
     * Read through the engine on `stock_quantity`, so the figure and its scoping are the ones the
     * stock screen uses. Deliberately not `inventory_value`, which would rank the question better
     * and sits behind a permission this detector does not require.
     *
     * @return list<int>
     */
    private function fullestShelves(MetricContext $context, ?User $user): array
    {
        $result = $this->engine->run(
            AnalyticsQuery::asked([
                'metrics' => ['stock_quantity'],
                'dimensions' => ['product'],
                'sort' => 'stock_quantity',
                'direction' => 'desc',
                'limit' => self::CANDIDATES,
                'totals' => false,
            ], $user, $context),
            $context,
        );

        $ids = [];

        foreach ($result->rows as $row) {
            /** @var ResultRow $row */
            $productId = $row->keys['product'] ?? null;
            $quantity = $row->metrics['stock_quantity'] ?? null;

            if ($productId === null || ! $quantity instanceof Metric) {
                continue;
            }

            $amount = $this->reading->amount($quantity);

            if ($amount !== null && $amount->isPositive()) {
                $ids[] = (int) $productId;
            }
        }

        return $ids;
    }
}

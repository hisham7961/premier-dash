<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Stock that has run out, or will before anything ordered today could arrive.
 *
 * §39 names inventory shortages. Two engines already answer the question and neither is rebuilt
 * here: {@see InventoryMetrics::lowStock()} says which products are at or below the threshold the
 * owner set for them, and {@see ReorderEngine::recommend()} says what that means - whether the free
 * stock is already gone, when it runs out at the measured demand rate, and the date by which an
 * order had to be placed to beat it.
 *
 * **Only two of the five risks are a shortage.** `out_of_stock` is nothing available now;
 * `critical` is stock that will be gone before a delivery ordered today could land, which is the
 * one an owner can still act on by expediting. `at_risk` means an order is due but the wait is
 * survivable - that is the replenishment list's business, not a finding, and reporting it would put
 * the whole reorder screen on the insights page. `adequate` and `not_assessable` are not shortages
 * at all, and the second of them is a different observation: §30's data quality, not this.
 *
 * **The candidates are the products the owner asked to be warned about.** A low-stock threshold is
 * a local setting - Odoo's reordering rules are a different thing with different semantics and
 * nothing is written back - and a product with no threshold is not examined here. That is a real
 * boundary and the card states it rather than implying a sweep of the catalogue: §34's replenishment
 * screen assesses every product, and `InventoryMetrics::unconfiguredThresholds()` is what lists the
 * products no threshold covers.
 *
 * **One finding per product, because an owner orders per product.** Filing the syringes says
 * nothing about the gloves. The cards are ranked by how soon the stock runs out, which puts a
 * product emptying tomorrow above one emptying in a month, whatever either is worth.
 */
final class InventoryShortage implements AnswersNobody, Detector
{
    use HasLimits;

    /** Risks that are a shortage rather than a reorder. */
    private const REPORTED = [ReorderRecommendation::OUT_OF_STOCK, ReorderRecommendation::CRITICAL];

    /** Low-stock products read from the threshold list, emptiest first. */
    private const CANDIDATES = 25;

    /** Cards an owner is shown at once. */
    private const MAX_FINDINGS = 5;

    /** Beyond this many days out, one depletion date ranks the same as another. */
    private const RANKING_HORIZON = 365;

    public function __construct(
        private readonly InventoryMetrics $inventory,
        private readonly ReorderEngine $reorder,
    ) {}

    public function key(): string
    {
        return 'inventory_shortage';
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
        $low = $this->inventory->lowStock($context, self::CANDIDATES);

        if ($low === []) {
            return [];
        }

        $names = [];

        foreach ($low as $row) {
            $names[$row['product_id']] = $row;
        }

        $recommendations = $this->reorder->recommend(array_keys($names), $context);
        $today = BusinessTime::today();
        $found = [];

        foreach ($recommendations as $byProduct) {
            foreach ($byProduct as $recommendation) {
                if (! in_array($recommendation->risk, self::REPORTED, true)) {
                    continue;
                }

                $found[] = [
                    'recommendation' => $recommendation,
                    'threshold' => $this->quantity($names[$recommendation->productId]['threshold'] ?? null),
                    'days' => $this->daysUntilEmpty($recommendation, $today),
                ];
            }
        }

        if ($found === []) {
            return [];
        }

        usort($found, static fn (array $a, array $b): int => $a['days'] <=> $b['days']);

        return array_map(
            fn (array $shortage): Insight => $this->insight($shortage, $context, $today),
            array_slice($found, 0, self::MAX_FINDINGS),
        );
    }

    /**
     * @param  array{recommendation: ReorderRecommendation, threshold: ?string, days: int}  $shortage
     */
    private function insight(array $shortage, MetricContext $context, CarbonImmutable $today): Insight
    {
        $recommendation = $shortage['recommendation'];
        $empty = $recommendation->risk === ReorderRecommendation::OUT_OF_STOCK;
        $name = $recommendation->productName;
        $nameAr = Figures::name($name);
        $onHand = (string) $this->quantity((string) $recommendation->position->onHand);
        $unit = $recommendation->position->unit;
        $quantity = $unit === null ? $onHand : $onHand.' '.$unit;
        $late = $recommendation->recommendedOrderDate !== null
            && CarbonImmutable::parse($recommendation->recommendedOrderDate, BusinessTime::zone())
                ->lessThan($today);

        return new Insight(
            kind: $this->key(),
            // Both are urgent and the distinction is not severity but what can be done: one is
            // losing sales now, the other cannot be prevented by ordering today and has to be
            // expedited. Calling the second one notable would understate an unavoidable stockout.
            severity: Insight::URGENT,
            title: [
                'en' => $empty
                    ? $name.' has no stock available'
                    : $name.' runs out in '.$shortage['days'].' days',
                'ar' => $empty
                    ? 'لا مخزون متاحاً من '.$nameAr
                    : 'ينفد '.$nameAr.' خلال '.Figures::inline((string) $shortage['days']).' يوماً',
            ],
            body: [
                'en' => $quantity.' on hand'
                    .($shortage['threshold'] === null ? '' : ', against a threshold of '.$shortage['threshold'])
                    .'. '
                    .($empty
                        ? 'Nothing is free to sell or deliver from it.'
                        : 'At the measured demand rate it will be gone before anything ordered '
                            .'today could arrive.')
                    .($recommendation->recommendedOrderDate === null
                        ? ''
                        : ' An order had to be placed by '.$recommendation->recommendedOrderDate.'.'),
                'ar' => Figures::inline($quantity).' متاحة'
                    .($shortage['threshold'] === null
                        ? ''
                        : '، مقابل حدٍّ قدره '.Figures::inline($shortage['threshold']))
                    .'. '
                    .($empty
                        ? 'ولا شيء منه حرٌّ للبيع أو التسليم.'
                        : 'وبمعدل الطلب المقيس سينفد قبل أن يصل أي طلب يُقدَّم اليوم.')
                    .($recommendation->recommendedOrderDate === null
                        ? ''
                        : ' وكان يلزم تقديم الطلب بحلول '
                            .Figures::inline($recommendation->recommendedOrderDate).'.'),
            ],
            figures: [
                'product' => $name,
                'risk' => $recommendation->risk,
                'on_hand' => $onHand,
                'unit' => $unit,
                'threshold' => $shortage['threshold'],
                'depletion_date' => $recommendation->depletionDate,
                'recommended_order_date' => $recommendation->recommendedOrderDate,
                // Already past, so the order is late rather than due. Said as a fact rather than
                // left for the reader to work out from two dates.
                'order_date_passed' => $late,
            ],
            where: [
                'route' => '/stock',
                'query' => ['product' => (string) $recommendation->productId],
            ],
            method: [
                'en' => 'Products at or below the low-stock threshold set for them, assessed as '
                    .'the replenishment list does: free stock against the demand rate measured over '
                    .'the trailing history, and the supplier wait. Reported only where the free '
                    .'stock is already nothing, or where it runs out before a delivery ordered '
                    .'today could arrive. A product that needs ordering but survives the wait is '
                    .'the replenishment list\'s business and is not reported here. A product with '
                    .'no threshold set is not examined: the replenishment screen assesses every '
                    .'product, and the data quality centre lists the ones no threshold covers.',
                'ar' => 'المنتجات عند حدّ المخزون المنخفض المحدَّد لها أو دونه، مقيَّمة كما في قائمة '
                    .'التجديد: المخزون الحر مقابل معدل الطلب المقيس على التاريخ السابق، ومدة '
                    .'انتظار المورّد. ولا يُعرض إلا حيث صار المخزون الحر لا شيء، أو حيث ينفد قبل '
                    .'أن يصل طلب يُقدَّم اليوم. والمنتج الذي يحتاج طلباً ويصمد خلال الانتظار شأن '
                    .'قائمة التجديد ولا يُعرض هنا. والمنتج الذي لا حدّ محدَّداً له لا يُفحص: فشاشة '
                    .'التجديد تقيّم كل منتج، ومركز جودة البيانات يسرد ما لا يغطّيه حدّ.',
            ],
            direction: Insight::DOWN,
            companyIds: [$recommendation->companyId],
            // How soon it empties, inverted so that sooner ranks higher. A ranking weight and
            // nothing else: the quantities and the dates on the card are the figures.
            weight: (float) max(0, self::RANKING_HORIZON - $shortage['days']),
            subject: (string) $recommendation->productId,
            named: [['kind' => 'product', 'id' => $recommendation->productId, 'name' => $name]],
            action: $empty
                ? [
                    'en' => 'Check what is already on its way before ordering again: stock in '
                        .'transit is not free stock here, and a receipt booked late looks exactly '
                        .'like an empty shelf.',
                    'ar' => 'تحقّق مما هو في الطريق قبل الطلب مجدداً: فالمخزون العابر ليس مخزوناً '
                        .'حراً هنا، والاستلام المرحَّل متأخراً يبدو تماماً كالرفّ الفارغ.',
                ]
                : [
                    'en' => 'Ask the supplier to expedite rather than reorder: ordering today does '
                        .'not beat the date this empties, and the wait used here is the one '
                        .'measured on past receipts.',
                    'ar' => 'اطلب من المورّد التعجيل بدل إعادة الطلب: فالطلب اليوم لا يسبق تاريخ '
                        .'النفاد، ومدة الانتظار المستعملة هنا هي المقيسة على الاستلامات السابقة.',
                ],
            report: ['id' => 'inventory_balances'],
            limitations: [
                [
                    'en' => 'Only products with a low-stock threshold are examined, and the '
                        .'threshold is a local setting rather than one of Odoo\'s reordering rules.',
                    'ar' => 'لا تُفحص إلا المنتجات التي لها حدّ مخزون منخفض، والحدّ إعداد محلي لا '
                        .'قاعدة من قواعد إعادة الطلب في أودو.',
                ],
                [
                    'en' => 'A snapshot of stock as the mirror last read it: a receipt or a '
                        .'delivery not yet synced is not in the figure.',
                    'ar' => 'ولقطة للمخزون كما قرأته المرآة آخر مرة: فالاستلام أو التسليم الذي لم '
                        .'يُزامَن بعدُ ليس في الرقم.',
                ],
                [
                    'en' => 'The depletion date assumes demand continues at the rate measured, and '
                        .'says nothing about seasonality.',
                    'ar' => 'وتاريخ النفاد يفترض استمرار الطلب بالمعدل المقيس، ولا يقول شيئاً عن '
                        .'الموسمية.',
                ],
                [
                    'en' => 'The supplier wait is measured from past receipts where there are '
                        .'enough of them, and the card names no order anyone has to place.',
                    'ar' => 'ومدة انتظار المورّد مقيسة على الاستلامات السابقة حيث تكفي، والبطاقة لا '
                        .'تسمّي طلباً يلزم أحداً تقديمه.',
                ],
            ],
        );
    }

    /**
     * A quantity as a card shows it.
     *
     * The threshold column is numeric to six places, and "against a threshold of 20.000000" is a
     * database type showing through onto a page a person reads. Three places, like the on-hand
     * figure beside it, so the two can be compared at a glance.
     */
    private function quantity(?string $value): ?string
    {
        return $value === null
            ? null
            : (string) BigDecimal::of($value)->toScale(3, RoundingMode::HalfUp);
    }

    /**
     * Days until the free stock is gone, as the ranking reads it.
     *
     * Nothing available is nothing left to run out of, so it sorts first rather than being given
     * a date it does not have.
     */
    private function daysUntilEmpty(ReorderRecommendation $recommendation, CarbonImmutable $today): int
    {
        if ($recommendation->risk === ReorderRecommendation::OUT_OF_STOCK) {
            return 0;
        }

        if ($recommendation->depletionDate === null) {
            return self::RANKING_HORIZON;
        }

        // Both ends at the start of their day, so the answer is whole days and not a fraction
        // of one: Carbon 3 answers `diffInDays` as a float, and a depletion "in 4.6 days" would
        // round into the card as either four or five depending on the hour it was computed at.
        return max(0, (int) $today->startOfDay()->diffInDays(
            CarbonImmutable::parse($recommendation->depletionDate, BusinessTime::zone())->startOfDay(),
            absolute: false,
        ));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * What to buy, when, how much, and the arithmetic that said so.
 *
 * V3 §34 lists what has to be on the screen — *"current stock; expected demand; estimated depletion
 * date; reorder point; incoming stock; suggested reorder quantity; recommended order date;
 * estimated purchase cost where reliable; risk level; calculation explanation"* — and the last item
 * is the one that governs the rest. A reorder quantity is a number somebody has to act on with
 * their own money, so every figure here travels with what it was derived from, and where a term
 * could not be measured the recommendation says which term and why rather than quietly using nought.
 *
 * ## The policy in one paragraph
 *
 * This is a reorder point and an order-up-to level: the classic (s, S). The **reorder point** is the
 * demand expected over the wait plus the days until the list is read again, plus a safety stock —
 * cross it and it is time to buy. The **order-up-to level** is the demand expected over the target
 * coverage, plus the same safety stock, and the suggested quantity is the difference between it and
 * the position. The two answer different questions and are not the same number: the point says
 * *when*, the level says *how much*.
 *
 * ## Never an order
 *
 * §34 and §58 both forbid writing to Odoo, and §34 adds that a recommendation must not be marked as
 * ordered without evidence. Nothing here places anything. This is a figure and a sentence.
 */
final class ReorderRecommendation implements JsonSerializable
{
    public const OUT_OF_STOCK = 'out_of_stock';

    public const CRITICAL = 'critical';

    public const AT_RISK = 'at_risk';

    public const ADEQUATE = 'adequate';

    public const NOT_ASSESSABLE = 'not_assessable';

    /**
     * Worst first, which is the order a reorder list is read in.
     *
     * A refusal sits last rather than first. It is not a safe product — nobody knows whether it is
     * — but putting what could not be assessed above what is demonstrably empty would bury the
     * products an owner can still do something about this morning.
     */
    public const RISKS = [
        self::OUT_OF_STOCK,
        self::CRITICAL,
        self::AT_RISK,
        self::ADEQUATE,
        self::NOT_ASSESSABLE,
    ];

    /** The safety stock rests on measured error, on a flat cover of days, on nothing by choice — or could not be measured. */
    public const SAFETY_UNMEASURABLE = 'unmeasurable';

    /**
     * @param  list<array{en: string, ar: string}>  $warnings
     */
    private function __construct(
        public readonly int $productId,
        public readonly int $companyId,
        public readonly string $productName,
        public readonly string $risk,
        public readonly InventoryPosition $position,
        public readonly LeadTime $leadTime,
        public readonly ReorderPolicy $policy,
        public readonly DemandRate $demand,
        public readonly int $coverDays = 0,
        public readonly int $targetDays = 0,
        public readonly ?BigDecimal $demandOverCover = null,
        public readonly ?BigDecimal $safetyStock = null,
        public readonly string $safetyBasis = self::SAFETY_UNMEASURABLE,
        public readonly ?BigDecimal $reorderPoint = null,
        public readonly ?BigDecimal $orderUpTo = null,
        public readonly ?BigDecimal $suggestedQuantity = null,
        public readonly ?BigDecimal $rawQuantity = null,
        public readonly ?string $depletionDate = null,
        public readonly ?string $recommendedOrderDate = null,
        public readonly array $warnings = [],
        public readonly ?string $reason = null,
        public readonly ?string $reasonAr = null,
        public readonly ?BigDecimal $estimatedCost = null,
        public readonly ?string $costCurrency = null,
        public readonly ?string $costBasisDate = null,
    ) {}

    /**
     * @param  list<array{en: string, ar: string}>  $warnings
     */
    public static function of(
        int $productId,
        int $companyId,
        string $productName,
        string $risk,
        InventoryPosition $position,
        LeadTime $leadTime,
        ReorderPolicy $policy,
        DemandRate $demand,
        int $coverDays,
        int $targetDays,
        BigDecimal $demandOverCover,
        ?BigDecimal $safetyStock,
        string $safetyBasis,
        BigDecimal $reorderPoint,
        BigDecimal $orderUpTo,
        BigDecimal $suggestedQuantity,
        BigDecimal $rawQuantity,
        ?string $depletionDate,
        ?string $recommendedOrderDate,
        array $warnings,
    ): self {
        return new self(
            productId: $productId,
            companyId: $companyId,
            productName: $productName,
            risk: $risk,
            position: $position,
            leadTime: $leadTime,
            policy: $policy,
            demand: $demand,
            coverDays: $coverDays,
            targetDays: $targetDays,
            demandOverCover: $demandOverCover,
            safetyStock: $safetyStock,
            safetyBasis: $safetyBasis,
            reorderPoint: $reorderPoint,
            orderUpTo: $orderUpTo,
            suggestedQuantity: $suggestedQuantity,
            rawQuantity: $rawQuantity,
            depletionDate: $depletionDate,
            recommendedOrderDate: $recommendedOrderDate,
            warnings: $warnings,
        );
    }

    /**
     * A product whose recommendation could not be calculated, and the term that was missing.
     *
     * Not a quantity of nought: nought is a recommendation to buy nothing, and this is the absence
     * of a recommendation. A list that renders the two the same way tells a reader that a product
     * nobody can size an order for is a product that needs no order.
     *
     * @param  list<array{en: string, ar: string}>  $warnings
     */
    public static function notAssessable(
        int $productId,
        int $companyId,
        string $productName,
        InventoryPosition $position,
        LeadTime $leadTime,
        ReorderPolicy $policy,
        DemandRate $demand,
        string $reason,
        string $reasonAr,
        array $warnings = [],
    ): self {
        return new self(
            productId: $productId,
            companyId: $companyId,
            productName: $productName,
            risk: self::NOT_ASSESSABLE,
            position: $position,
            leadTime: $leadTime,
            policy: $policy,
            demand: $demand,
            warnings: $warnings,
            reason: $reason,
            reasonAr: $reasonAr,
        );
    }

    /** With an estimated purchase cost attached, where one could be read from the purchase history. */
    public function costing(BigDecimal $cost, string $currency, ?string $basisDate): self
    {
        return $this->carrying($this->warnings, $cost, $currency, $basisDate);
    }

    /** With one more thing the reader has to know about it. */
    public function withWarning(string $en, string $ar): self
    {
        return $this->carrying([...$this->warnings, ['en' => $en, 'ar' => $ar]], $this->estimatedCost, $this->costCurrency, $this->costBasisDate);
    }

    /** @param  list<array{en: string, ar: string}>  $warnings */
    private function carrying(array $warnings, ?BigDecimal $cost, ?string $currency, ?string $basisDate): self
    {
        return new self(
            productId: $this->productId,
            companyId: $this->companyId,
            productName: $this->productName,
            risk: $this->risk,
            position: $this->position,
            leadTime: $this->leadTime,
            policy: $this->policy,
            demand: $this->demand,
            coverDays: $this->coverDays,
            targetDays: $this->targetDays,
            demandOverCover: $this->demandOverCover,
            safetyStock: $this->safetyStock,
            safetyBasis: $this->safetyBasis,
            reorderPoint: $this->reorderPoint,
            orderUpTo: $this->orderUpTo,
            suggestedQuantity: $this->suggestedQuantity,
            rawQuantity: $this->rawQuantity,
            depletionDate: $this->depletionDate,
            recommendedOrderDate: $this->recommendedOrderDate,
            warnings: $warnings,
            reason: $this->reason,
            reasonAr: $this->reasonAr,
            estimatedCost: $cost,
            costCurrency: $currency,
            costBasisDate: $basisDate,
        );
    }

    /** Is there a quantity to act on? */
    /**
     * Totals per currency, never one total.
     *
     * Each cost is the price that product's own supplier last charged, in the currency that order
     * was agreed in. Adding dinars to dollars needs a rate, a rate belongs to a date, and §35's rule
     * is that a historical figure is not converted at today's rate. So a list of recommendations has
     * as many totals as it has currencies, and the reader does the comparing.
     *
     * @param  iterable<ReorderRecommendation>  $recommendations
     * @return array<string, string>
     */
    public static function totalByCurrency(iterable $recommendations): array
    {
        $totals = [];

        foreach ($recommendations as $recommendation) {
            if ($recommendation->estimatedCost === null || $recommendation->costCurrency === null) {
                continue;
            }

            $totals[$recommendation->costCurrency] = ($totals[$recommendation->costCurrency]
                ?? BigDecimal::zero())->plus($recommendation->estimatedCost);
        }

        return array_map(static fn (BigDecimal $total): string => (string) $total, $totals);
    }

    public function actionable(): bool
    {
        return $this->suggestedQuantity !== null && $this->suggestedQuantity->isPositive();
    }

    /**
     * The sentence §34 asks to be shown with the figures.
     *
     * @return array{0: string, 1: string}
     */
    public function explain(): array
    {
        if ($this->risk === self::NOT_ASSESSABLE) {
            return [
                'No order can be sized for this product: '.(string) $this->reason,
                'لا يمكن تحديد حجم طلب لهذا المنتج: '.(string) $this->reasonAr,
            ];
        }

        $rate = (string) $this->demand->perDay()->toScale(3, RoundingMode::HalfUp);
        $wait = (string) $this->leadTime->days?->toScale(1, RoundingMode::HalfUp);
        $cover = (string) $this->demandOverCover?->toScale(3, RoundingMode::HalfUp);
        $safety = $this->safetyStock === null
            ? null
            : (string) $this->safetyStock->toScale(3, RoundingMode::HalfUp);
        $point = (string) $this->reorderPoint?->toScale(3, RoundingMode::HalfUp);
        $positionNow = (string) $this->position->position()->toScale(3, RoundingMode::HalfUp);

        $english = 'Demand is projected at '.$rate.' a day'
            .($this->demand->method === null ? '' : ' by '.$this->demand->method)
            .'. The wait is '.$wait.' days'
            .($this->policy->reviewDays > 0 ? ' and the list is read every '.$this->policy->reviewDays.' days' : '')
            .', so '.$this->coverDays.' days have to be covered: '.$cover.' units. '
            .match ($this->safetyBasis) {
                ReorderPolicy::SAFETY_MEASURED => 'A safety stock of '.$safety.' units covers the measured '
                    .'spread of this forecast\'s own error'
                    .($this->leadTime->hasSpread() ? ' and of this supplier\'s wait' : '')
                    .' at a '.ServiceLevel::percentage($this->policy->serviceLevel).' service level. ',
                ReorderPolicy::SAFETY_COVERAGE_DAYS => 'A safety stock of '.$safety.' units is '
                    .$this->policy->safetyStockDays.' days of demand, as configured. ',
                ReorderPolicy::SAFETY_NONE => 'No safety stock is held, by configuration. ',
                default => 'No safety stock could be measured, so the point below covers the expected '
                    .'demand and nothing beyond it. ',
            }
        .'That puts the reorder point at '.$point.' against a position of '.$positionNow.'. '
        .($this->actionable()
            ? 'Ordering up to '.(string) $this->orderUpTo?->toScale(3, RoundingMode::HalfUp)
                .' units — '.$this->targetDays.' days of cover — leaves '
                .(string) $this->suggestedQuantity?->toScale(3, RoundingMode::HalfUp).' to buy'
                .($this->rawQuantity !== null && $this->suggestedQuantity !== null
                    && ! $this->rawQuantity->isEqualTo($this->suggestedQuantity)
                        ? ', rounded up from '.(string) $this->rawQuantity->toScale(3, RoundingMode::HalfUp)
                            .' by the packaging configured'
                        : '')
                .'.'
            : 'The position is above the point, so nothing needs ordering today.');

        $arabic = 'الطلب متوقَّع بمعدّل '.$rate.' يومياً'
            .($this->demand->method === null ? '' : ' بطريقة '.$this->demand->method)
            .'. والانتظار '.$wait.' يوماً'
            .($this->policy->reviewDays > 0 ? ' وتُراجَع القائمة كل '.$this->policy->reviewDays.' يوم' : '')
            .'، فالمطلوب تغطية '.$this->coverDays.' يوماً: '.$cover.' وحدة. '
            .match ($this->safetyBasis) {
                ReorderPolicy::SAFETY_MEASURED => 'ومخزون أمان قدره '.$safety.' وحدة يغطي التشتّت '
                    .'المقاس لخطأ هذا التوقّع'
                    .($this->leadTime->hasSpread() ? ' ولانتظار هذا المورِّد' : '')
                    .' عند مستوى خدمة '.ServiceLevel::percentage($this->policy->serviceLevel).'. ',
                ReorderPolicy::SAFETY_COVERAGE_DAYS => 'ومخزون أمان قدره '.$safety.' وحدة يعادل '
                    .$this->policy->safetyStockDays.' يوماً من الطلب، حسب الضبط. ',
                ReorderPolicy::SAFETY_NONE => 'ولا يُحتفَظ بمخزون أمان، حسب الضبط. ',
                default => 'وتعذّر قياس مخزون أمان، فالنقطة أدناه تغطي الطلب المتوقَّع فقط. ',
            }
        .'وبذلك تكون نقطة إعادة الطلب '.$point.' مقابل مركز قدره '.$positionNow.'. '
        .($this->actionable()
            ? 'والرفع إلى '.(string) $this->orderUpTo?->toScale(3, RoundingMode::HalfUp)
                .' وحدة — تغطية '.$this->targetDays.' يوماً — يترك '
                .(string) $this->suggestedQuantity?->toScale(3, RoundingMode::HalfUp).' للشراء.'
            : 'والمركز أعلى من النقطة، فلا حاجة لطلب اليوم.');

        return [$english, $arabic];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        [$explanation, $explanationAr] = $this->explain();

        return [
            'product_id' => $this->productId,
            'company_id' => $this->companyId,
            'product' => $this->productName,
            'risk' => $this->risk,
            'actionable' => $this->actionable(),
            'unit' => $this->position->unit,

            // What was ordered of something without a shelf is known, and how much of it there is, is not.
            'on_hand' => $this->position->isReadable() ? $this->scaled($this->position->onHand) : null,
            'free' => $this->position->isReadable() ? $this->scaled($this->position->free()) : null,
            'incoming' => $this->position->convertible ? $this->scaled($this->position->incoming) : null,
            'next_incoming_date' => $this->position->nextIncomingDate,
            'inventory_position' => $this->position->isReadable() ? $this->scaled($this->position->position()) : null,

            'demand_per_day' => $this->demand->available
                ? $this->scaled($this->demand->perDay())
                : null,
            'cover_days' => $this->coverDays,
            'target_days' => $this->targetDays,
            'expected_demand_over_cover' => $this->scaled($this->demandOverCover),
            'safety_stock' => $this->scaled($this->safetyStock),
            'safety_basis' => $this->safetyBasis,
            'reorder_point' => $this->scaled($this->reorderPoint),
            'order_up_to' => $this->scaled($this->orderUpTo),
            'suggested_quantity' => $this->scaled($this->suggestedQuantity),
            'quantity_before_packaging' => $this->scaled($this->rawQuantity),
            'depletion_date' => $this->depletionDate,
            'recommended_order_date' => $this->recommendedOrderDate,

            'estimated_cost' => $this->scaled($this->estimatedCost),
            'cost_currency' => $this->costCurrency,
            'cost_basis_date' => $this->costBasisDate,

            'lead_time' => $this->leadTime,
            'demand' => $this->demand,
            'policy' => $this->policy,

            'reason' => $this->reason,
            'reason_ar' => $this->reasonAr,
            'warnings' => array_map(
                static fn (array $warning): array => ['en' => $warning['en'], 'ar' => $warning['ar']],
                $this->warnings,
            ),
            'explanation' => $explanation,
            'explanation_ar' => $explanationAr,
        ];
    }

    private function scaled(?BigDecimal $value): ?string
    {
        return $value?->toScale(3, RoundingMode::HalfUp)->__toString();
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The arithmetic of V3 §34, and nothing else.
 *
 * No database, no scope, no permissions: four measured inputs in, one recommendation out. It is
 * separate from `ReorderEngine` because this is the part worth being able to test exhaustively —
 * every refusal, every warning and every boundary — without seeding a company to do it.
 *
 * ## The formulae
 *
 * ```
 * cover            = ceil(lead time) + review frequency                 [days]
 * expected demand  = Σ over the cover window of the forecast's daily rate
 * safety stock     = z × √( σ_demand² + (daily rate × σ_wait)² )
 * reorder point    = expected demand + safety stock
 * order-up-to      = Σ over the target window + safety stock
 * suggested        = order-up-to − position, rounded up to the packaging
 * ```
 *
 * `σ_demand` is the forecast's own published error scaled to the cover window; `σ_wait` is the
 * measured spread of this supplier's deliveries. Both are measurements rather than assumptions,
 * which is the whole reason the safety stock is allowed to exist: §58 forbids fabricating
 * forecasts, and a cushion derived from a coefficient somebody liked the look of is a fabricated
 * forecast of how wrong the forecast will be.
 *
 * The one assumption that cannot be measured away is that demand over the wait is normally
 * distributed around the forecast, which is what makes a service level into a z. Every
 * recommendation built this way says so.
 *
 * ## The wait is rounded up
 *
 * A wait of 8.4 days is nine days of cover. Rounding down would plan for an arrival that the
 * measurement says is as likely to be late as not, and the error is one-sided: a day short of
 * cover is a day of stock-out, a day over is a day of stock.
 *
 * ## What refuses
 *
 * A position in units that do not convert, a wait that could not be measured or entered, and a
 * demand the forecast declined to project. Each refuses the whole recommendation rather than
 * standing in a nought, because the alternative is a quantity of nought beside a product that
 * nobody can size an order for — which reads as "needs nothing".
 */
final class ReorderCalculator
{
    public function decide(
        string $productName,
        InventoryPosition $position,
        LeadTime $leadTime,
        ReorderPolicy $policy,
        DemandRate $demand,
        CarbonImmutable $today,
        bool $historySuppressed = false,
    ): ReorderRecommendation {
        $refusal = $this->refusal($position, $leadTime, $demand);

        if ($refusal !== null) {
            return ReorderRecommendation::notAssessable(
                $position->productId, $position->companyId, $productName,
                $position, $leadTime, $policy, $demand,
                $refusal['en'], $refusal['ar'],
                $this->warnings($position, $leadTime, $policy, $demand, 0, 0, null, $historySuppressed, $today),
            );
        }

        $coverDays = $this->coverDays($leadTime, $policy);
        $expected = $demand->over($coverDays, $today);

        [$safety, $basis] = $this->safetyStock($policy, $leadTime, $demand, $coverDays);

        $reorderPoint = $expected->plus($safety ?? BigDecimal::zero());
        $targetDays = $this->targetDays($coverDays, $policy);
        $orderUpTo = $demand->over($targetDays, $today)->plus($safety ?? BigDecimal::zero());

        $current = $position->position();
        $needsOrder = $current->isLessThan($reorderPoint);
        $raw = $needsOrder ? $this->atLeastZero($orderUpTo->minus($current)) : BigDecimal::zero();
        $suggested = $needsOrder ? $policy->packaged($raw) : BigDecimal::zero();

        $free = $position->free();
        $depletionIn = $demand->daysToConsume($free, $today);

        return ReorderRecommendation::of(
            productId: $position->productId,
            companyId: $position->companyId,
            productName: $productName,
            risk: $this->risk($free, $depletionIn, $leadTime, $needsOrder),
            position: $position,
            leadTime: $leadTime,
            policy: $policy,
            demand: $demand,
            coverDays: $coverDays,
            targetDays: $targetDays,
            demandOverCover: $expected,
            safetyStock: $safety,
            safetyBasis: $basis,
            reorderPoint: $reorderPoint,
            orderUpTo: $orderUpTo,
            suggestedQuantity: $suggested,
            rawQuantity: $raw,
            depletionDate: $depletionIn === null ? null : $today->addDays($depletionIn)->toDateString(),
            recommendedOrderDate: $this->orderDate($current, $reorderPoint, $demand, $today, $needsOrder),
            warnings: $this->warnings(
                $position, $leadTime, $policy, $demand, $coverDays, $targetDays, $basis,
                $historySuppressed, $today,
            ),
        );
    }

    /**
     * @return array{en: string, ar: string}|null
     */
    private function refusal(InventoryPosition $position, LeadTime $leadTime, DemandRate $demand): ?array
    {
        if (! $position->isReadable()) {
            return ['en' => (string) $position->reason, 'ar' => (string) $position->reasonAr];
        }

        if (! $leadTime->measured || $leadTime->days === null) {
            return ['en' => (string) $leadTime->reason, 'ar' => (string) $leadTime->reasonAr];
        }

        if (! $demand->available) {
            return ['en' => (string) $demand->reason, 'ar' => (string) $demand->reasonAr];
        }

        // A negative rate is not a slow rate. Nothing can be ordered against it and no cover can be
        // computed from it, so it is refused by name rather than carried into the arithmetic.
        if ($demand->isNegative()) {
            return [
                'en' => 'The measured history falls fast enough that the projected rate is below nought, which is not a rate anything can be ordered against.',
                'ar' => 'التاريخ المقاس ينخفض بما يكفي ليصبح المعدل المتوقَّع أقل من الصفر، وهذا ليس معدلاً يمكن الطلب على أساسه.',
            ];
        }

        return null;
    }

    /** The wait, rounded up to whole days, plus the days until the list is read again. */
    private function coverDays(LeadTime $leadTime, ReorderPolicy $policy): int
    {
        $wait = $leadTime->days?->toScale(0, RoundingMode::Ceiling)->toInt() ?? 0;

        return max(1, $wait + $policy->reviewDays);
    }

    /**
     * The window the order-up-to level covers: the wait, or the configured floor if it is longer,
     * and never past the configured ceiling.
     */
    private function targetDays(int $coverDays, ReorderPolicy $policy): int
    {
        $target = max($coverDays, $policy->minCoverageDays ?? 0);

        if ($policy->maxCoverageDays !== null) {
            $target = min($target, max(1, $policy->maxCoverageDays));
        }

        return $target;
    }

    /**
     * @return array{0: ?BigDecimal, 1: string}
     */
    private function safetyStock(
        ReorderPolicy $policy,
        LeadTime $leadTime,
        DemandRate $demand,
        int $coverDays,
    ): array {
        if ($policy->safetyStockMethod === ReorderPolicy::SAFETY_NONE) {
            return [BigDecimal::zero(), ReorderPolicy::SAFETY_NONE];
        }

        if ($policy->safetyStockMethod === ReorderPolicy::SAFETY_COVERAGE_DAYS) {
            return [
                $demand->perDay()->multipliedBy($policy->safetyStockDays ?? 0)->toScale(6, RoundingMode::HalfUp),
                ReorderPolicy::SAFETY_COVERAGE_DAYS,
            ];
        }

        $factor = $policy->safetyFactor();
        $spread = $demand->spreadOver($coverDays);

        if ($factor === null || $spread === null) {
            return [null, ReorderRecommendation::SAFETY_UNMEASURABLE];
        }

        // The wait's own spread, where it was measured. Where it was not, the term is left out and
        // a warning says the safety stock covers demand variability alone — rather than standing in
        // a nought that would read as a supplier who always delivers on the same day.
        $waitTerm = $leadTime->hasSpread() && $leadTime->deviation !== null
            ? $demand->perDay()->multipliedBy($leadTime->deviation)
            : BigDecimal::zero();

        $variance = $spread->multipliedBy($spread)->plus($waitTerm->multipliedBy($waitTerm));

        return [
            $factor->multipliedBy($variance->toScale(12, RoundingMode::HalfUp)->sqrt(6, RoundingMode::HalfUp))
                ->toScale(6, RoundingMode::HalfUp),
            ReorderPolicy::SAFETY_MEASURED,
        ];
    }

    private function risk(
        BigDecimal $free,
        ?int $depletionIn,
        LeadTime $leadTime,
        bool $needsOrder,
    ): string {
        if ($free->isLessThanOrEqualTo(0)) {
            return ReorderRecommendation::OUT_OF_STOCK;
        }

        $wait = $leadTime->days?->toScale(0, RoundingMode::Ceiling)->toInt() ?? 0;

        // It will be gone before anything ordered today could arrive.
        if ($depletionIn !== null && $depletionIn <= $wait) {
            return ReorderRecommendation::CRITICAL;
        }

        return $needsOrder ? ReorderRecommendation::AT_RISK : ReorderRecommendation::ADEQUATE;
    }

    /**
     * The day to place the order: today where the point is already crossed, otherwise the day the
     * position is projected to reach it.
     */
    private function orderDate(
        BigDecimal $current,
        BigDecimal $reorderPoint,
        DemandRate $demand,
        CarbonImmutable $today,
        bool $needsOrder,
    ): ?string {
        if ($needsOrder) {
            return $today->toDateString();
        }

        $days = $demand->daysToConsume($current->minus($reorderPoint), $today);

        return $days === null ? null : $today->addDays($days)->toDateString();
    }

    /**
     * Everything about this answer that a reader should not have to infer.
     *
     * §34: *"Provide uncertainty warnings where lead times or demand are insufficiently measured."*
     *
     * @return list<array{en: string, ar: string}>
     */
    private function warnings(
        InventoryPosition $position,
        LeadTime $leadTime,
        ReorderPolicy $policy,
        DemandRate $demand,
        int $coverDays,
        int $targetDays,
        ?string $safetyBasis,
        bool $historySuppressed,
        CarbonImmutable $today,
    ): array {
        $out = [];

        if ($historySuppressed) {
            $out[] = [
                'en' => 'This product was out of stock for part of the history the forecast was '
                    .'measured on, so the demand behind every figure here is a floor rather than a '
                    .'measurement: what could be sold is at most what was wanted.',
                'ar' => 'كان هذا المنتج غير متوفّر في جزء من التاريخ الذي قيس عليه التوقّع، فالطلب '
                    .'خلف كل رقم هنا حدٌّ أدنى لا قياس: فما أمكن بيعه لا يتجاوز ما كان مطلوباً.',
            ];
        }

        if ($leadTime->source === LeadTime::CONFIGURED) {
            $out[] = [
                'en' => 'The wait is the figure entered for this product rather than one measured '
                    .'from its deliveries, so the cover below rests on what the supplier was '
                    .'expected to do.',
                'ar' => 'الانتظار هو الرقم المُدخَل لهذا المنتج لا رقم مقاس من تسليماته، فالتغطية '
                    .'أدناه تقوم على ما كان متوقَّعاً من المورِّد.',
            ];
        }

        if ($leadTime->source === LeadTime::MEASURED_SUPPLIER) {
            $out[] = [
                'en' => 'The wait is measured across this supplier\'s orders of everything rather '
                    .'than of this product, which this product has been bought too few times to '
                    .'answer on its own.',
                'ar' => 'الانتظار مقاس على طلبات هذا المورِّد لكل شيء لا لهذا المنتج، فقد اشتُري هذا '
                    .'المنتج مرات أقل من أن يجيب عن نفسه.',
            ];
        }

        if ($safetyBasis === ReorderPolicy::SAFETY_MEASURED && ! $leadTime->hasSpread()) {
            $out[] = [
                'en' => 'The safety stock covers the spread of the forecast\'s error alone. This '
                    .'supplier has delivered too few times for the spread of the wait itself to be '
                    .'measured, so a supplier who is sometimes late is not covered by it.',
                'ar' => 'يغطّي مخزون الأمان تشتّت خطأ التوقّع وحده. فقد سلّم هذا المورِّد مرات أقل من '
                    .'أن يُقاس تشتّت الانتظار نفسه، فالمورِّد الذي يتأخّر أحياناً غير مغطّى به.',
            ];
        }

        if ($safetyBasis === ReorderRecommendation::SAFETY_UNMEASURABLE) {
            $out[] = [
                'en' => 'No safety stock could be measured: this forecast published no error figure, '
                    .'which takes more held-out windows than this history allows. The reorder point '
                    .'covers the demand expected over the wait and nothing beyond it, so it is a '
                    .'floor rather than a target.',
                'ar' => 'تعذّر قياس مخزون أمان: لم ينشر هذا التوقّع رقم خطأ، وذلك يحتاج نوافذ محجوزة '
                    .'أكثر مما يسمح به هذا التاريخ. فنقطة إعادة الطلب تغطّي الطلب المتوقَّع خلال '
                    .'الانتظار لا أكثر، فهي حدٌّ أدنى لا هدف.',
            ];
        }

        if ($safetyBasis === ReorderPolicy::SAFETY_MEASURED) {
            $out[] = [
                'en' => 'A service level becomes a safety factor on the assumption that demand over '
                    .'the wait is normally distributed around the forecast, and that the error of '
                    .'one bucket says nothing about the next. Neither is checked here.',
                'ar' => 'يتحوّل مستوى الخدمة إلى معامل أمان بافتراض أن الطلب خلال الانتظار موزّع '
                    .'توزيعاً طبيعياً حول التوقّع، وأن خطأ فترة لا يقول شيئاً عن التي تليها. ولا '
                    .'يُتحقَّق من أيٍّ منهما هنا.',
            ];
        }

        if ($demand->available && $coverDays > 0 && $demand->extendsBeyond(max($coverDays, $targetDays), $today)) {
            $out[] = [
                'en' => 'The window being covered runs past the last bucket the forecast projected. '
                    .'Those days are read at the last projected bucket\'s rate, which is an '
                    .'extension of the forecast rather than part of it.',
                'ar' => 'تمتدّ النافذة المغطّاة إلى ما بعد آخر فترة توقّعها التوقّع. وتُقرأ تلك الأيام '
                    .'بمعدّل آخر فترة متوقَّعة، وهو امتداد للتوقّع لا جزء منه.',
            ];
        }

        if ($policy->maxCoverageDays !== null && $policy->maxCoverageDays < $coverDays) {
            $out[] = [
                'en' => 'The configured maximum coverage of '.$policy->maxCoverageDays.' days is '
                    .'shorter than the '.$coverDays.' days this order has to cover, so the quantity '
                    .'below is capped below the demand expected before it can be replaced.',
                'ar' => 'الحد الأقصى المضبوط للتغطية وهو '.$policy->maxCoverageDays.' يوماً أقصر من '
                    .$coverDays.' يوماً يجب أن يغطّيها هذا الطلب، فالكمية أدناه مقيَّدة دون الطلب '
                    .'المتوقَّع قبل إمكان تجديدها.',
            ];
        }

        if ($position->reservedBeyondDemand()->isPositive()) {
            $out[] = [
                'en' => 'More stock is reserved than any open order accounts for, by '
                    .(string) $position->reservedBeyondDemand()->toScale(3, RoundingMode::HalfUp)
                    .' units. Something this mirror cannot see is holding it, so the position here '
                    .'is optimistic by that much.',
                'ar' => 'المحجوز من المخزون يفوق ما تفسّره الطلبات المفتوحة بمقدار '
                    .(string) $position->reservedBeyondDemand()->toScale(3, RoundingMode::HalfUp)
                    .' وحدة. فشيء لا تراه هذه النسخة يحتجزه، والمركز هنا متفائل بهذا القدر.',
            ];
        }

        return $out;
    }

    private function atLeastZero(BigDecimal $value): BigDecimal
    {
        return $value->isLessThan(0) ? BigDecimal::zero() : $value;
    }
}

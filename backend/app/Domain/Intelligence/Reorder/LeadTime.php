<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * How long this company waits between ordering a product and having all of it.
 *
 * V3 §34 lists *"supplier lead time"* and *"lead time variability where available"* among the
 * engine's inputs, and asks for *"uncertainty warnings where lead times or demand are
 * insufficiently measured."* Everything downstream — the reorder point, the depletion date, the
 * recommended quantity — is a lead time multiplied by a demand rate, so a lead time this platform
 * guessed would make every figure after it a guess wearing an exact decimal.
 *
 * So it is measured where the purchase history supports a measurement, configured where the owner
 * has said what it is, and refused where neither holds. Three states, never a default.
 *
 * ## What is measured
 *
 * The days from a purchase order's own date to the day the **last** of its receipts completed. The
 * last and not the first, because a reorder asks for a quantity and needs all of it: a supplier
 * who ships a tenth of the order in two days and the rest in forty has a lead time of forty for
 * this purpose, and reading the two would put the reorder point at a fifth of where it belongs.
 *
 * Whole days, in business time. A lead time to the hour is precision this question does not have —
 * `date_done` is when somebody in the warehouse pressed the button.
 */
final class LeadTime implements JsonSerializable
{
    public const MEASURED_PRODUCT = 'measured_for_this_product';

    public const MEASURED_SUPPLIER = 'measured_across_this_supplier';

    public const CONFIGURED = 'configured';

    /** Below this many observations a spread is not published, only the figure and a warning. */
    public const SPREAD_NEEDS = 3;

    private function __construct(
        public readonly bool $measured,
        public readonly ?BigDecimal $days = null,
        public readonly ?BigDecimal $median = null,
        public readonly ?BigDecimal $deviation = null,
        public readonly ?int $shortest = null,
        public readonly ?int $longest = null,
        public readonly int $observations = 0,
        public readonly ?string $source = null,
        public readonly ?int $supplierOdooId = null,
        public readonly ?string $supplierName = null,
        public readonly int $ignoredOutOfOrder = 0,
        /**
         * Orders left out because the quantity has not all arrived yet. Counted and published
         * rather than dropped quietly: a figure measured over one order out of four must not read
         * as the whole purchase history.
         */
        public readonly int $ignoredPartlyReceived = 0,
        /**
         * The supplier's local `partners.id`, which is the identity a setting keys on: an Odoo
         * partner id is unique within one connection and not across them. Nullable because the
         * mirror's own column is.
         */
        public readonly ?int $supplierId = null,
        public readonly ?string $reason = null,
        public readonly ?string $reasonAr = null,
    ) {}

    /**
     * @param  list<int>  $days  one whole-day figure per completed purchase order, any order
     */
    public static function from(
        array $days,
        string $source,
        ?int $supplierOdooId,
        ?string $supplierName,
        int $ignoredOutOfOrder = 0,
        ?int $supplierId = null,
        int $ignoredPartlyReceived = 0,
    ): self {
        sort($days);
        $count = count($days);
        $mean = BigDecimal::of(array_sum($days))->dividedBy($count, 4, RoundingMode::HalfUp);

        return new self(
            measured: true,
            days: $mean,
            median: self::median($days),
            // A spread from two observations is one subtraction wearing a statistic's name, and
            // the safety stock built on it would be as confident as one built on twenty.
            deviation: $count >= self::SPREAD_NEEDS ? self::deviation($days, $mean) : null,
            shortest: $days[0],
            longest: $days[$count - 1],
            observations: $count,
            source: $source,
            supplierOdooId: $supplierOdooId,
            supplierName: $supplierName,
            ignoredOutOfOrder: $ignoredOutOfOrder,
            ignoredPartlyReceived: $ignoredPartlyReceived,
            supplierId: $supplierId,
        );
    }

    public static function configured(
        BigDecimal $days,
        ?int $supplierOdooId,
        ?string $supplierName,
        ?int $supplierId = null,
    ): self {
        return new self(
            measured: true,
            days: $days,
            observations: 0,
            source: self::CONFIGURED,
            supplierOdooId: $supplierOdooId,
            supplierName: $supplierName,
            supplierId: $supplierId,
        );
    }

    public static function unknown(
        string $reason,
        string $reasonAr,
        int $ignoredOutOfOrder = 0,
        int $ignoredPartlyReceived = 0,
    ): self {
        return new self(
            measured: false,
            ignoredOutOfOrder: $ignoredOutOfOrder,
            ignoredPartlyReceived: $ignoredPartlyReceived,
            reason: $reason,
            reasonAr: $reasonAr,
        );
    }

    /** Whether the spread is known well enough to build a safety stock on. */
    public function hasSpread(): bool
    {
        return $this->deviation !== null;
    }

    public function jsonSerialize(): array
    {
        if (! $this->measured) {
            return [
                'measured' => false,
                'reason' => $this->reason,
                'reason_ar' => $this->reasonAr,
                'observations' => 0,
                'ignored_out_of_order' => $this->ignoredOutOfOrder,
                'ignored_partly_received' => $this->ignoredPartlyReceived,
            ];
        }

        return [
            'measured' => true,
            'days' => (string) $this->days?->toScale(2, RoundingMode::HalfUp),
            'median_days' => $this->median !== null
                ? (string) $this->median->toScale(2, RoundingMode::HalfUp)
                : null,
            'deviation_days' => $this->deviation !== null
                ? (string) $this->deviation->toScale(2, RoundingMode::HalfUp)
                : null,
            'shortest_days' => $this->shortest,
            'longest_days' => $this->longest,
            'observations' => $this->observations,
            'ignored_out_of_order' => $this->ignoredOutOfOrder,
            'ignored_partly_received' => $this->ignoredPartlyReceived,
            'source' => $this->source,
            'supplier_id' => $this->supplierId,
            'supplier_odoo_id' => $this->supplierOdooId,
            'supplier' => $this->supplierName,
            ...$this->sentence(),
        ];
    }

    /** @return array{basis: string, basis_ar: string} */
    private function sentence(): array
    {
        if ($this->source === self::CONFIGURED) {
            return [
                'basis' => 'This lead time was entered, not measured. Nothing in the purchase '
                    .'history contradicts it and nothing confirms it.',
                'basis_ar' => 'هذه المهلة مُدخَلة لا مقاسة. لا شيء في تاريخ المشتريات يناقضها '
                    .'ولا شيء يؤكّدها.',
            ];
        }

        $what = $this->source === self::MEASURED_PRODUCT
            ? 'this product'
            : 'this supplier\'s orders, this product among them';
        $whatAr = $this->source === self::MEASURED_PRODUCT
            ? 'هذا المنتج'
            : 'طلبات هذا المورِّد، ومنها هذا المنتج';

        $en = 'Measured over '.$this->observations.' completed purchase '
            .($this->observations === 1 ? 'order' : 'orders').' for '.$what
            .', from the order date to the day the last of its receipts completed.';
        $ar = 'مقاسة على '.$this->observations.' طلب شراء مكتمل لـ '.$whatAr
            .'، من تاريخ الطلب إلى يوم اكتمال آخر استلاماته.';

        if ($this->observations < self::SPREAD_NEEDS) {
            /*
             * The uncertainty warning §34 asks for, and it is not a hedge: one or two orders give
             * a figure and say nothing about whether the next one will look like them. A safety
             * stock exists to absorb exactly the variation this cannot see.
             */
            $en .= ' That is too few to say how much it varies, so no spread is published and a '
                .'safety stock cannot be built on the lead time\'s own uncertainty.';
            $ar .= ' وهذا أقل من أن يُقال معه كم تتفاوت، فلا يُنشر تشتّت ولا يمكن بناء مخزون '
                .'أمان على عدم يقين المهلة نفسها.';
        } elseif ($this->longest !== null && $this->shortest !== null && $this->longest >= $this->shortest * 2) {
            $en .= ' The longest of them took '.$this->longest.' days and the shortest '
                .$this->shortest.', so the average is a poor single answer.';
            $ar .= ' واستغرق أطولها '.$this->longest.' يوماً وأقصرها '.$this->shortest
                .'، فالمتوسط جواب مفرد ضعيف.';
        }

        if ($this->ignoredPartlyReceived > 0) {
            $en .= ' '.$this->ignoredPartlyReceived.' '
                .($this->ignoredPartlyReceived === 1 ? 'order was' : 'orders were')
                .' left out because the goods have not yet arrived in full, so that wait has not '
                .'finished and counting it would measure the calendar rather than the supplier.';
            $ar .= ' واستُبعد '.$this->ignoredPartlyReceived.' طلب لأن بضاعته لم تصل بالكامل '
                .'بعد، فذلك الانتظار لم ينتهِ وعدُّه يقيس التقويم لا المورِّد.';
        }

        if ($this->ignoredOutOfOrder > 0) {
            $en .= ' '.$this->ignoredOutOfOrder.' '
                .($this->ignoredOutOfOrder === 1 ? 'order was' : 'orders were')
                .' left out for being received before being ordered, which is a date this mirror '
                .'cannot read rather than a lead time of less than nothing.';
            $ar .= ' واستُبعد '.$this->ignoredOutOfOrder.' طلب لوروده مستلَماً قبل طلبه، وهو '
                .'تاريخ يتعذّر على هذه المرآة قراءته لا مهلة أقل من لا شيء.';
        }

        return ['basis' => $en, 'basis_ar' => $ar];
    }

    /** @param list<int> $sorted */
    private static function median(array $sorted): BigDecimal
    {
        $count = count($sorted);
        $middle = intdiv($count, 2);

        if ($count % 2 === 1) {
            return BigDecimal::of($sorted[$middle]);
        }

        return BigDecimal::of($sorted[$middle - 1] + $sorted[$middle])
            ->dividedBy(2, 4, RoundingMode::HalfUp);
    }

    /**
     * Population standard deviation, not the sample one.
     *
     * These are not a sample of some larger population of orders: they are every order the mirror
     * holds for this product, and the spread wanted is the spread of what happened. Bessel's
     * correction would widen it on the assumption that more orders exist to be drawn, which is a
     * claim about the business rather than about the data.
     *
     * @param  list<int>  $days
     */
    private static function deviation(array $days, BigDecimal $mean): BigDecimal
    {
        $sum = BigDecimal::zero();

        foreach ($days as $day) {
            $difference = BigDecimal::of($day)->minus($mean);
            $sum = $sum->plus($difference->multipliedBy($difference));
        }

        $variance = $sum->dividedBy(count($days), 8, RoundingMode::HalfUp);

        // `BigDecimal::sqrt()` and not PHP's, so no float is involved at any point. The float
        // form worked and would have needed an entry on `FinancialEngineTest`'s list of floats
        // that are not money — which an exact root does not, and the rule is better served by
        // one fewer exception than by a well-worded one.
        return $variance->sqrt(6, RoundingMode::HalfUp)->toScale(4, RoundingMode::HalfUp);
    }
}

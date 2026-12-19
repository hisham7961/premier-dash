<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * The settings a replenishment recommendation is made under, and where each one came from.
 *
 * V3 §34 asks for a configurable service level, safety stock method, coverage bounds, review
 * frequency, lead time, order multiples and purchase budget — and, separately, for a *"calculation
 * explanation"* with every figure shown. The two together mean a resolved policy cannot be a bare
 * list of numbers: a reader looking at a reorder point of 480 is owed the answer to "who decided
 * that?", and for half the inputs the honest answer is "nobody, this is the default".
 *
 * So every field carries its source — which rule set it, at which level, or that it defaulted. A
 * field resolves independently of its neighbours: the most specific rule that *says anything* about
 * a field wins that field, and a rule silent on it is skipped. Resolving the whole policy from a
 * single winning rule would mean that setting an order multiple on one product silently dropped
 * that product out of its company's service level, which is a trap rather than a setting.
 *
 * ## What this is not
 *
 * Not a recommendation and not a reorder point. This is only the policy; the arithmetic that uses
 * it lives elsewhere and needs a measured demand and a measured lead time besides. A policy
 * resolves for every product, including ones nothing can be recommended for.
 */
final class ReorderPolicy implements JsonSerializable
{
    /** z times the measured spread of demand and of the wait. Needs both to be measured. */
    public const SAFETY_MEASURED = 'measured';

    /** A flat number of days of demand, named by the rule. Needs no spread, so it always answers. */
    public const SAFETY_COVERAGE_DAYS = 'coverage_days';

    /** None, by choice. Different from "none, because nothing could be measured". */
    public const SAFETY_NONE = 'none';

    /** @var list<string> */
    public const SAFETY_METHODS = [self::SAFETY_MEASURED, self::SAFETY_COVERAGE_DAYS, self::SAFETY_NONE];

    /**
     * Reviewed every day unless a rule says otherwise.
     *
     * Nought is "continuous review": the reorder list is read often enough that crossing the point
     * is noticed the day it happens. It is the assumption that adds least — a review frequency of
     * seven raises every reorder point by a week of demand, which is a real change to how much
     * stock the business holds and should be a decision somebody made rather than one found here.
     */
    public const REVIEW_DAYS_DEFAULT = 0;

    /** Every field a rule can set, which is every field whose source is reported. */
    public const FIELDS = [
        'service_level',
        'safety_stock_method',
        'safety_stock_days',
        'min_coverage_days',
        'max_coverage_days',
        'review_days',
        'lead_time_days',
        'minimum_order_qty',
        'order_multiple',
    ];

    /**
     * The widths a field can have been set at, most specific first.
     *
     * A width is the subject the rule names, not the company it names: a rule written for one
     * product in every company the owner holds is still a product rule, and reports as 'product'
     * with its own id. 'all companies' is the width of a rule that names no subject at all.
     */
    public const LEVELS = ['product', 'supplier', 'brand', 'company', 'all companies', 'default'];

    /**
     * @param  array<string, array{level: string, rule_id: int|null}>  $sources  field name to where it came from
     */
    private function __construct(
        public readonly int $productId,
        public readonly int $companyId,
        public readonly string $serviceLevel,
        public readonly string $safetyStockMethod,
        public readonly ?int $safetyStockDays,
        public readonly ?int $minCoverageDays,
        public readonly ?int $maxCoverageDays,
        public readonly int $reviewDays,
        public readonly ?BigDecimal $leadTimeDays,
        public readonly BigDecimal $minimumOrderQty,
        /**
         * Null where no packaging is configured, which is not the same as a multiple of one.
         *
         * A multiple of one rounds 18.285 units up to 19, which is right for a product counted in
         * pieces and an invention for one weighed in kilograms — and nothing in this mirror says
         * which of the two a product is. So an unconfigured multiple rounds nothing, and the
         * reader sees the figure the arithmetic produced.
         */
        public readonly ?BigDecimal $orderMultiple,
        public readonly array $sources,
    ) {}

    /**
     * @param  array<string, array{level: string, rule_id: int|null}>  $sources
     */
    public static function of(
        int $productId,
        int $companyId,
        string $serviceLevel,
        string $safetyStockMethod,
        ?int $safetyStockDays,
        ?int $minCoverageDays,
        ?int $maxCoverageDays,
        int $reviewDays,
        ?BigDecimal $leadTimeDays,
        BigDecimal $minimumOrderQty,
        ?BigDecimal $orderMultiple,
        array $sources,
    ): self {
        return new self(
            $productId, $companyId, $serviceLevel, $safetyStockMethod, $safetyStockDays,
            $minCoverageDays, $maxCoverageDays, $reviewDays, $leadTimeDays, $minimumOrderQty,
            $orderMultiple, $sources,
        );
    }

    /**
     * The policy nobody configured: the documented defaults, every field sourced as such.
     */
    public static function defaults(int $productId, int $companyId): self
    {
        return new self(
            productId: $productId,
            companyId: $companyId,
            serviceLevel: ServiceLevel::DEFAULT,
            safetyStockMethod: self::SAFETY_MEASURED,
            safetyStockDays: null,
            minCoverageDays: null,
            maxCoverageDays: null,
            reviewDays: self::REVIEW_DAYS_DEFAULT,
            leadTimeDays: null,
            minimumOrderQty: BigDecimal::zero(),
            orderMultiple: null,
            sources: array_fill_keys(self::FIELDS, ['level' => 'default', 'rule_id' => null]),
        );
    }

    /**
     * A copy of this policy with every field the rule sets that nothing more specific has already
     * set, and the rule recorded as that field's source.
     *
     * Only fields still sourced as 'default' are filled, which is what makes the walk down the
     * chain one-pass: a field claimed by a narrower rule is never revisited. Only fields in
     * `$settable` are read at all, so a supplier rule cannot set a service level even if a row
     * somehow carries one.
     *
     * @param  list<string>  $settable
     */
    public function filledFrom(object $rule, string $level, array $settable): self
    {
        $values = [
            'service_level' => $this->serviceLevel,
            'safety_stock_method' => $this->safetyStockMethod,
            'safety_stock_days' => $this->safetyStockDays,
            'min_coverage_days' => $this->minCoverageDays,
            'max_coverage_days' => $this->maxCoverageDays,
            'review_days' => $this->reviewDays,
            'lead_time_days' => $this->leadTimeDays,
            'minimum_order_qty' => $this->minimumOrderQty,
            'order_multiple' => $this->orderMultiple,
        ];
        $sources = $this->sources;

        foreach ($settable as $field) {
            if (($sources[$field]['level'] ?? 'default') !== 'default') {
                continue;
            }

            $raw = $rule->{$field} ?? null;

            if ($raw === null) {
                continue;
            }

            // A method outside the three this platform implements is read as saying nothing. It
            // can only arrive from a row written around the validation, and acting on it would
            // mean a recommendation calculated by a method with no implementation behind it.
            if ($field === 'safety_stock_method' && ! in_array((string) $raw, self::SAFETY_METHODS, true)) {
                continue;
            }

            $values[$field] = match ($field) {
                'service_level', 'safety_stock_method' => (string) $raw,
                'safety_stock_days', 'min_coverage_days', 'max_coverage_days', 'review_days' => (int) $raw,
                default => BigDecimal::of((string) $raw),
            };
            $sources[$field] = ['level' => $level, 'rule_id' => (int) $rule->id];
        }

        return new self(
            productId: $this->productId,
            companyId: $this->companyId,
            serviceLevel: $values['service_level'],
            safetyStockMethod: $values['safety_stock_method'],
            safetyStockDays: $values['safety_stock_days'],
            minCoverageDays: $values['min_coverage_days'],
            maxCoverageDays: $values['max_coverage_days'],
            reviewDays: $values['review_days'],
            leadTimeDays: $values['lead_time_days'],
            minimumOrderQty: $values['minimum_order_qty'],
            orderMultiple: $values['order_multiple'],
            sources: $sources,
        );
    }

    /**
     * Where one field came from: 'product', 'supplier', 'brand', 'company', 'all companies' or
     * 'default'.
     */
    public function levelOf(string $field): string
    {
        return $this->sources[$field]['level'] ?? 'default';
    }

    /**
     * Was anything at all configured for this product, or is every figure a default?
     */
    public function isEntirelyDefault(): bool
    {
        foreach ($this->sources as $source) {
            if ($source['level'] !== 'default') {
                return false;
            }
        }

        return true;
    }

    /**
     * The safety factor this service level implies, or null where the table does not hold it.
     */
    public function safetyFactor(): ?BigDecimal
    {
        return ServiceLevel::factor($this->serviceLevel);
    }

    /**
     * A reorder point has to cover the wait and the days until the list is read again.
     */
    public function coverDays(BigDecimal $leadTimeDays): BigDecimal
    {
        return $leadTimeDays->plus($this->reviewDays);
    }

    /**
     * The smallest whole number of packs that is at least the shortfall and at least the minimum.
     *
     * Up and never down: rounding down would recommend less than the shortfall and leave the
     * product short by the remainder.
     *
     * **The packaging and the minimum are composed, not applied in sequence** — the owner's
     * decision of 2026-12-19, on the board's recommendation, settling
     * `INV-suggested-quantity-is-not-a-multiple-of-the-packaging`. The minimum is raised to the
     * packaging like any other quantity, so a multiple of 10 with a minimum of 25 answers 30:
     * `ceil(25 / 10) × 10`. Taking the two in sequence — the ceiling first and the minimum
     * afterwards — answered 25, a quantity a supplier shipping in tens cannot ship, and
     * `ReorderPolicyTest` asserted that answer deliberately for as long as it was the owner's
     * open question. It is now settled the other way, and both tests moved with it.
     *
     * Nothing else about the figure changes. It is still advisory (V3 §34: the engine never
     * raises a purchase order), it is still never below the minimum, and a product with no
     * multiple configured is still rounded to nothing at all — see `$orderMultiple`, where a
     * multiple of one would be an invention about a product weighed rather than counted.
     *
     * Taking the maximum first and the ceiling after is the same answer as taking the ceiling of
     * each and the maximum after, because a ceiling is monotonic; the first is written because it
     * is the sentence the decision is phrased in.
     *
     * What this docblock used to say, before the decision, was that "applying the minimum first
     * would let the multiple round it back below the minimum". That cannot happen: the rounding
     * is a CEILING, which never reduces a quantity, so the stated hazard never existed and it was
     * the old order of operations that produced the remainder rather than prevented one. That
     * correction was made before this decision was taken and is what left the decision with
     * nothing on the other side of it.
     */
    public function packaged(BigDecimal $quantity): BigDecimal
    {
        if ($quantity->isLessThanOrEqualTo(0)) {
            return BigDecimal::zero();
        }

        $wanted = $quantity->isLessThan($this->minimumOrderQty) ? $this->minimumOrderQty : $quantity;

        return $this->orderMultiple !== null && $this->orderMultiple->isPositive()
            ? $wanted->dividedBy($this->orderMultiple, 0, RoundingMode::Ceiling)
                ->multipliedBy($this->orderMultiple)
            : $wanted;
    }

    /**
     * The sentence shown beside a figure, naming what was decided and what was assumed.
     *
     * @return array{0: string, 1: string} English, Arabic
     */
    public function explain(): array
    {
        $chosen = [];
        $assumed = [];

        foreach (self::FIELDS as $field) {
            $value = $this->readable($field);

            if ($value === null) {
                continue;
            }

            $level = $this->levelOf($field);

            if ($level === 'default') {
                $assumed[] = self::name($field).' '.$value;

                continue;
            }

            $chosen[] = self::name($field).' '.$value.' (set for this '.$level.')';
        }

        $english = $chosen === []
            ? 'Nothing has been configured for this product, so every setting below is this '
                .'platform\'s documented default rather than a decision anybody made: '
                .implode('; ', $assumed).'.'
            : 'Configured: '.implode('; ', $chosen).'.'
                .($assumed === [] ? '' : ' Defaulted, not chosen: '.implode('; ', $assumed).'.');

        $arabic = $chosen === []
            ? 'لم يُضبَط أي إعداد لهذا المنتج، فكل ما يلي هو الإعداد الافتراضي الموثَّق للمنصّة '
                .'وليس قراراً اتخذه أحد: '.implode('؛ ', $assumed).'.'
            : 'مضبوط: '.implode('؛ ', $chosen).'.'
                .($assumed === [] ? '' : ' افتراضي لم يُختَر: '.implode('؛ ', $assumed).'.');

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
            'service_level' => $this->serviceLevel,
            'service_level_label' => ServiceLevel::percentage($this->serviceLevel),
            'safety_stock_method' => $this->safetyStockMethod,
            'safety_stock_days' => $this->safetyStockDays,
            'min_coverage_days' => $this->minCoverageDays,
            'max_coverage_days' => $this->maxCoverageDays,
            'review_days' => $this->reviewDays,
            'lead_time_days' => $this->leadTimeDays?->toScale(2, RoundingMode::HalfUp)->__toString(),
            'minimum_order_qty' => $this->minimumOrderQty->toScale(3, RoundingMode::HalfUp)->__toString(),
            'order_multiple' => $this->orderMultiple?->toScale(3, RoundingMode::HalfUp)->__toString(),
            'entirely_default' => $this->isEntirelyDefault(),
            'sources' => $this->sources,
            'explanation' => $explanation,
            'explanation_ar' => $explanationAr,
        ];
    }

    /**
     * A field's value as it reads in a sentence, or null where it says nothing.
     */
    private function readable(string $field): ?string
    {
        return match ($field) {
            'service_level' => ServiceLevel::percentage($this->serviceLevel),
            'safety_stock_method' => $this->safetyStockMethod,
            'safety_stock_days' => $this->safetyStockDays === null ? null : $this->safetyStockDays.' days',
            'min_coverage_days' => $this->minCoverageDays === null ? null : $this->minCoverageDays.' days',
            'max_coverage_days' => $this->maxCoverageDays === null ? null : $this->maxCoverageDays.' days',
            'review_days' => $this->reviewDays === 0 ? 'continuous' : 'every '.$this->reviewDays.' days',
            'lead_time_days' => $this->leadTimeDays === null
                ? null
                : $this->leadTimeDays->strippedOfTrailingZeros()->__toString().' days',
            'minimum_order_qty' => $this->minimumOrderQty->isZero()
                ? null
                : $this->minimumOrderQty->strippedOfTrailingZeros()->__toString(),
            'order_multiple' => $this->orderMultiple?->strippedOfTrailingZeros()->__toString(),
            default => null,
        };
    }

    private static function name(string $field): string
    {
        return match ($field) {
            'service_level' => 'service level',
            'safety_stock_method' => 'safety stock method',
            'safety_stock_days' => 'safety stock cover',
            'min_coverage_days' => 'minimum coverage',
            'max_coverage_days' => 'maximum coverage',
            'review_days' => 'review',
            'lead_time_days' => 'entered lead time',
            'minimum_order_qty' => 'minimum order',
            'order_multiple' => 'order multiple',
            default => $field,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Abc;

use App\Domain\Intelligence\InvalidAnalyticsQuery;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * Where one class ends and the next begins, as cumulative shares of the contribution.
 *
 * §32 suggests 80 / 15 / 5 and requires the thresholds be editable, so they are a value object
 * the caller may replace rather than three constants: a pharmacy whose top four lines are 95%
 * of turnover and a wholesaler with a flat catalogue do not have the same first class, and a
 * fixed 80 would make one of the two screens useless.
 *
 * They are stored as the **cumulative ceilings** A and B rather than as three widths, because a
 * ceiling is what the walk compares against and a width is not: C needs no threshold of its own,
 * it is everything the first two did not reach. Only A and B are therefore settable, and the
 * third share is reported for the reader rather than configured by them.
 */
final class AbcThresholds implements JsonSerializable
{
    /** §32's own suggestion: the first 80% of contribution, the next 15%, the remainder. */
    public const DEFAULT_A = '80';

    public const DEFAULT_B = '15';

    /** Working precision for the cumulative arithmetic, well past any share's own scale. */
    public const SCALE = 12;

    private function __construct(
        /** The share class A covers. */
        public readonly BigDecimal $a,
        /** The share class B covers, after A. */
        public readonly BigDecimal $b,
    ) {}

    public static function default(): self
    {
        return new self(BigDecimal::of(self::DEFAULT_A), BigDecimal::of(self::DEFAULT_B));
    }

    /**
     * @param  string|null  $a  Class A's share as a percentage, or null for §32's suggestion.
     * @param  string|null  $b  Class B's share as a percentage, or null for §32's suggestion.
     *
     * @throws InvalidAnalyticsQuery
     */
    public static function of(?string $a, ?string $b): self
    {
        $first = BigDecimal::of($a ?? self::DEFAULT_A);
        $second = BigDecimal::of($b ?? self::DEFAULT_B);

        if ($first->isLessThanOrEqualTo(0)) {
            throw new InvalidAnalyticsQuery('threshold_a', 'Class A has to cover some share of the contribution. A threshold of nought or less leaves it empty whatever the data says.', arabic: 'يجب أن تغطي الفئة أ نصيباً أكبر من صفر، وإلا بقيت فارغة أياً كانت الأرقام.');
        }

        if ($second->isNegative()) {
            throw new InvalidAnalyticsQuery('threshold_b', 'Class B cannot cover a negative share.', arabic: 'لا يجوز أن يكون نصيب الفئة ب أقل من صفر.');
        }

        if ($first->plus($second)->isGreaterThan(100)) {
            throw new InvalidAnalyticsQuery('threshold_b', 'Class A and class B together cannot cover more than the whole contribution. '.$first.'% and '.$second.'% come to '.$first->plus($second).'%.', arabic: 'لا يجوز أن يتجاوز نصيب الفئتين أ وب معاً الكل. '.$first.'% مع '.$second.'% يساوي '.$first->plus($second).'%.');
        }

        return new self($first, $second);
    }

    /** The cumulative share at which class A ends. */
    public function ceilingA(): BigDecimal
    {
        return $this->a;
    }

    /** The cumulative share at which class B ends. */
    public function ceilingB(): BigDecimal
    {
        return $this->a->plus($this->b);
    }

    /** What is left for class C — reported, never configured. */
    public function shareC(): BigDecimal
    {
        return BigDecimal::of(100)->minus($this->ceilingB());
    }

    /**
     * Which class a cumulative share that has *not yet* taken this entity in belongs to.
     *
     * The boundary convention is the whole of §32's "explain boundary handling", and it is this:
     * **the entity that carries the cumulative across a boundary is on the near side of it.** A
     * reader asked for the first 80% of contribution, and class A does not reach 80% unless the
     * entity that takes it there is inside it — excluding that one would leave A at whatever it
     * happened to stand at beforehand, which on a short catalogue can be a long way short.
     *
     * So the comparison is against the cumulative *before* this entity, never after it.
     */
    public function classOf(BigDecimal $cumulativeBefore): string
    {
        return match (true) {
            $cumulativeBefore->isLessThan($this->ceilingA()) => AbcClass::A,
            $cumulativeBefore->isLessThan($this->ceilingB()) => AbcClass::B,
            default => AbcClass::C,
        };
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $scale = static fn (BigDecimal $value): string => (string) $value->toScale(2, RoundingMode::HalfUp);

        return [
            'a' => $scale($this->a),
            'b' => $scale($this->b),
            'c' => $scale($this->shareC()),
            'ceiling_a' => $scale($this->ceilingA()),
            'ceiling_b' => $scale($this->ceilingB()),
            'boundary' => 'An entity belongs to the class the cumulative share stood in before it was added, so the entity that carries the cumulative past a threshold is inside the class below it — class A reaches its threshold rather than stopping short of it.',
            'boundary_ar' => 'ينتمي الكيان إلى الفئة التي كانت الحصة التراكمية فيها قبل إضافته، فالكيان الذي يتجاوز بالحصة حدَّ الفئة يقع داخل الفئة الأدنى منه — فتبلغ الفئة أ حدَّها بدل أن تقف دونه.',
        ];
    }
}

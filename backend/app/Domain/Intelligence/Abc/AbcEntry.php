<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Abc;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\ResultRow;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * One entity in the ranking: what it is, what it contributed, and where that put it.
 *
 * The share and the cumulative are null for everything outside A, B and C, rather than nought.
 * A dormant product's share of the contribution is not zero percent in the way a tiny product's
 * is — it has no position on the curve at all, and a nought printed in that column would be
 * read as one.
 */
final class AbcEntry implements JsonSerializable
{
    /**
     * @param  array<string, scalar|null>  $keys
     * @param  array<string, string|null>  $labels
     */
    public function __construct(
        public readonly array $keys,
        public readonly array $labels,
        public readonly Metric $metric,
        public readonly string $class,
        public readonly ?BigDecimal $share = null,
        public readonly ?BigDecimal $cumulative = null,
        public readonly ?int $rank = null,
        /** True where this entity's class came from the run of equal contributions it sits in. */
        public readonly bool $tied = false,
    ) {}

    /** The identity of this entity, used to pair it with the same entity in another period. */
    public function fingerprint(): string
    {
        return ResultRow::makeFingerprint($this->keys, null);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $percent = static fn (?BigDecimal $value): ?string => $value?->toScale(4, RoundingMode::HalfUp)->__toString();

        return [
            'keys' => $this->keys,
            'labels' => $this->labels,
            'contribution' => $this->metric,
            'class' => $this->class,
            'class_label' => AbcClass::label($this->class)['en'],
            'class_label_ar' => AbcClass::label($this->class)['ar'],
            'share' => $percent($this->share),
            'cumulative_share' => $percent($this->cumulative),
            'rank' => $this->rank,
            'tied' => $this->tied,
        ];
    }
}

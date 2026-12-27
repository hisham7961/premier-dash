<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What a source said of one subscription at one moment.
 *
 * A trial is not paid for. A failed card and an end that is only announced are not the end: both still count as paid
 * for, as in the figure `subscriber_revenue_monthly`, whose months these are too (a week is counted 52 times a year).
 */
final readonly class Terms
{
    public const PAYING = ['active', 'overdue', 'ending'];

    private const int SCALE = 12;

    public function __construct(
        public CarbonImmutable $from, public string $state, public ?string $price = null, public ?string $currency = null, public ?string $every = null, public int $everyCount = 1,
        public ?string $reduction = null, public ?CarbonImmutable $reductionEnds = null, public int|string|null $plan = null, public int|string|null $project = null, public ?CarbonImmutable $endedAt = null,
    ) {}

    public function isPaying(): bool
    {
        return in_array($this->state, self::PAYING, true);
    }

    /** What a month of it is worth at this moment, without a reduction that has run out by then. Null where no price was told. */
    public function monthly(CarbonImmutable $at): ?BigDecimal
    {
        $perYear = ['day' => 365, 'week' => 52, 'month' => 12, 'year' => 1][$this->every] ?? null;

        if ($this->price === null || $this->currency === null || $perYear === null || $this->everyCount < 1) {
            return null;
        }

        return $this->due($at)?->multipliedBy($perYear)->dividedBy(12 * $this->everyCount, self::SCALE, RoundingMode::HalfUp);
    }

    /** What one whole period of it costs at a moment. A reduction above the price makes it free, and nobody is paid for subscribing. */
    public function due(CarbonImmutable $at): ?BigDecimal
    {
        return $this->price === null ? null : BigDecimal::max(BigDecimal::zero(), BigDecimal::of($this->price)->minus($this->isReduced($at) ? $this->reduction : 0));
    }

    public function isReduced(CarbonImmutable $at): bool
    {
        return $this->reduction !== null && ($this->reductionEnds === null || $this->reductionEnds > $at);
    }

    public function during(CarbonImmutable $from, string $state): self
    {
        return new self($from, $state, $this->price, $this->currency, $this->every, $this->everyCount, $this->reduction, $this->reductionEnds, $this->plan, $this->project, $this->endedAt);
    }
}

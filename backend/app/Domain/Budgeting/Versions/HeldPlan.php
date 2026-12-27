<?php

declare(strict_types=1);

namespace App\Domain\Budgeting\Versions;

use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/** A budget as it held on a day: approved in a version, or set by hand on the page of budgets. */
final readonly class HeldPlan
{
    /**
     * @param  list<HeldPeriod>  $periods
     * @param  array<string, string>  $rates
     * @param  bool  $isBeside  another plan for the same thing and days counts. It is shown and never added.
     */
    public function __construct(
        public string $key, public PlanSubject $subject, public string $label, public ?string $labelAr, public string $periodType, public string $startsOn, public string $endsOn, public string $currency,
        public int $alertAt, public bool $mindsThePace, public ?string $countedBy, public array $rates, public array $periods, public ?int $version = null, public ?int $number = null, public ?string $decidedOn = null, public bool $isBeside = false,
    ) {}

    public function isApproved(): bool
    {
        return $this->version !== null && $this->decidedOn !== null;
    }

    public function basis(): string
    {
        return PlanBasis::of($this->subject->measure) ?? PlanBasis::RECOGNISED;
    }

    public function withTax(): ?bool
    {
        return PlanBasis::withTax($this->subject->measure);
    }

    public function direction(): string
    {
        return BudgetMeasure::direction($this->subject->measure);
    }

    /** @return list<HeldPeriod> */
    public function within(string $from, string $to): array
    {
        return array_values(array_filter($this->periods, static fn (HeldPeriod $one): bool => $one->start <= $to && $one->end >= $from));
    }

    /** @param  ?list<HeldPeriod>  $periods */
    public function total(?array $periods = null): Money
    {
        return Money::of(array_reduce($periods ?? $this->periods, static fn (BigDecimal $sum, HeldPeriod $one): BigDecimal => $sum->plus($one->amount), BigDecimal::zero()), $this->currency);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\EntityClock;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Which budgets of a company passed a limit in the period that runs today. Only what somebody approved is a limit: a draft, a
 * request and a budget from the page of budgets that nobody approved are none.
 */
final readonly class Limits
{
    /** So much faster than the days before the pace is worth a word, in per cent of what the days would have. */
    private const string AHEAD_BY = '10';

    /** A quarter of the period has to be over: a rent paid on the first day is no pace. */
    private const int A_PART_OF = 4;

    public function __construct(private PlanReading $plans, private EntityClock $clock) {}

    /**
     * @param  callable(string): bool  $holds
     * @return list<PassedLimit> the most telling one of each budget
     */
    public function passed(LegalEntity $company, callable $holds): array
    {
        $today = $this->clock->today($company)->toDateString();
        $lines = $this->plans->of([(int) $company->id => $company], $today, $today, $holds, isWanted: static fn (HeldPlan $one): bool => $one->isApproved() && ! $one->isBeside && $one->direction() === BudgetMeasure::DIRECTION_SPEND)['lines'];

        return array_values(array_filter(array_map(static fn (PlanLine $one): ?PassedLimit => ($kind = self::of($one)) === null ? null : new PassedLimit($kind, $one), $lines)));
    }

    public static function of(PlanLine $line): ?string
    {
        $planned = $line->planned->money();
        $actual = $line->actual->money();

        if ($planned === null || $actual === null || ! $planned->isPositive()) {
            return null;
        }

        $per = static fn (Money $part): BigDecimal => $part->amount->multipliedBy(100)->dividedBy($planned->amount, 4, RoundingMode::HalfUp);
        $bound = $line->committed->money();
        $days = $line->shape;
        $byDays = BigDecimal::of($days['days_elapsed'])->multipliedBy(100)->dividedBy($days['days_total'], 4, RoundingMode::HalfUp);

        return match (true) {
            $per($actual)->isGreaterThanOrEqualTo(100) => PassedLimit::FULL,
            $bound !== null && $bound->isPositive() && $per($actual->plus($bound))->isGreaterThanOrEqualTo(100) => PassedLimit::BOUND,
            $per($actual)->isGreaterThanOrEqualTo($line->plan->alertAt) => PassedLimit::NEAR,
            $line->plan->mindsThePace && $days['days_total'] <= $days['days_elapsed'] * self::A_PART_OF && $per($actual)->isGreaterThan($byDays->multipliedBy(BigDecimal::of(100)->plus(self::AHEAD_BY))->dividedBy(100, 4, RoundingMode::HalfUp)) => PassedLimit::PACE,
            default => null,
        };
    }
}

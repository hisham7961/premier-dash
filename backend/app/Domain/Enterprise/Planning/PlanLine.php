<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\Compared;
use App\Domain\Budgeting\Versions\HeldPeriod;
use App\Domain\Budgeting\Versions\HeldPlan;

/** One budget beside what happened, over the periods of it that were asked for. */
final readonly class PlanLine
{
    /**
     * @param  list<HeldPeriod>  $periods
     * @param  array<string, Metric>  $actuals  by the first day of the period
     * @param  array<string, mixed>  $compared  as {@see Compared::of()} tells it
     * @param  array<string, mixed>  $shape  how much of the days has passed
     * @param  Metric  $committed  what is bound already and falls due up to the last day
     * @param  Metric  $free  the budget less what happened and less what is bound. Not told of what is to be earned.
     * @param  list<Commitment>  $bound  what the committed amount is made of
     * @param  int  $unplaced  how many commitments might belong here and nobody says so
     */
    public function __construct(
        public HeldPlan $plan, public int $company, public array $periods, public Metric $planned, public Metric $actual, public array $actuals, public array $compared, public array $shape, public Metric $committed, public Metric $free, public array $bound = [], public int $unplaced = 0,
    ) {}

    public function from(): string
    {
        return $this->periods[0]->start;
    }

    public function until(): string
    {
        return $this->periods[count($this->periods) - 1]->end;
    }

    public function isSpent(): bool
    {
        return $this->plan->direction() === BudgetMeasure::DIRECTION_SPEND;
    }

    /** How much of the budget is reached, in per cent. */
    public function share(): Metric
    {
        return $this->compared[$this->isSpent() ? 'consumption_percent' : 'achievement_percent'];
    }
}

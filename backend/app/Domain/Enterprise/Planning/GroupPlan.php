<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Analytics\Support\Metric;

/** The budgets of several companies for one figure over the same days, added in one currency. Each stays the budget of its company. */
final readonly class GroupPlan
{
    /**
     * @param  list<PlanLine>  $lines
     * @param  list<array{from: string, to: string, rate: string, on: string}>  $rates  what each other currency was taken at, for the plan and for what happened alike
     * @param  Metric  $between  what these companies have with each other in this sum
     */
    public function __construct(public string $measure, public array $lines, public Metric $planned, public Metric $actual, public Metric $committed, public array $rates, public Metric $between) {}

    public function from(): string
    {
        return $this->lines[0]->from();
    }

    public function until(): string
    {
        return $this->lines[0]->until();
    }
}

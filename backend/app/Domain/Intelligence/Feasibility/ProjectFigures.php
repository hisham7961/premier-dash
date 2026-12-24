<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use JsonSerializable;

/** What a plan comes to: the plan as it stands, the cases somebody described, and what it depends on. */
final class ProjectFigures implements JsonSerializable
{
    /**
     * @param  array<string, ProjectCase>  $cases
     * @param  list<array<string, mixed>>  $sensitivity
     * @param  list<array<string, mixed>>  $rates
     */
    public function __construct(
        public readonly ProjectPlan $plan,
        public readonly array $cases,
        public readonly array $sensitivity,
        public readonly array $rates,
        public readonly string $engineVersion,
    ) {}

    public function base(): ProjectCase
    {
        return $this->cases[PlanCase::BASE];
    }

    /** Null where nobody described it. */
    public function best(): ?ProjectCase
    {
        return $this->cases[PlanCase::BEST] ?? null;
    }

    public function worst(): ?ProjectCase
    {
        return $this->cases[PlanCase::WORST] ?? null;
    }

    /**
     * Whether the best case brings no more than the plan, or the worst no less: then somebody has to look at
     * them again before a paper calls them best and worst. Null where that cannot be told.
     */
    public function casesAreInOrder(): ?bool
    {
        $line = array_filter([$this->worst(), $this->base(), $this->best()]);
        $before = null;

        foreach ($line as $case) {
            $net = $case->netCash->money();

            if ($net === null || count($line) < 2) {
                return null;
            }

            if ($before !== null && $net->compareTo($before) < 0) {
                return false;
            }

            $before = $net;
        }

        return true;
    }

    /**
     * The months some lines of sales and costs do not speak of, to be told wherever a figure of the plan is.
     *
     * @return list<array{line: string, name: string, kind: string, months: list<array{0: int, 1: int}>, said: string, said_ar: string}>
     */
    public function countsAsNought(): array
    {
        return PlanWords::countedAsNought($this->plan);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'currency' => $this->plan->currency,
            'starts_on' => $this->plan->startsOn,
            'months' => $this->plan->months,
            'discount_rate' => $this->plan->discountRate,
            'rests_on' => AmountBasis::countedIn($this->plan->lines),
            'counts_as_nought' => $this->countsAsNought(),
            'rates' => $this->rates,
            'cases' => [
                PlanCase::BEST => $this->best(), PlanCase::BASE => $this->base(), PlanCase::WORST => $this->worst(),
            ],
            'cases_in_order' => $this->casesAreInOrder(),
            'sensitivity' => $this->sensitivity,
            'engine_version' => $this->engineVersion,
            'plan_digest' => $this->plan->digest(),
        ];
    }
}

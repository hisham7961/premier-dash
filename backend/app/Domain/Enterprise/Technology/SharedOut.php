<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Economics\Allocation;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Money\Money;
use App\Models\EnterpriseCostRule;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;

/**
 * What costs several projects share, and what each of them bears of it by a way two people agreed on. What no rule is
 * about, or cannot be divided by it, stays with nobody and is said to.
 */
final readonly class SharedOut
{
    public function __construct(private Costs $costs, private SubscribedFigures $subscribed) {}

    /**
     * @return array{projects: array<int, Metric>, left: Metric, said: list<array{rule: EnterpriseCostRule, amount: Money, why: ?string, why_ar: ?string}>}|null null where nobody tells of costs
     */
    public function among(LegalEntity $company, DateRange $days, string $currency): ?array
    {
        $all = $this->costs->of($company, $days, $currency);

        if ($all === null) {
            return null;
        }

        $shared = array_values(array_filter($all, static fn (CostPart $one): bool => $one->project === null));
        $left = $this->costs->sum($company, $days, $shared, $currency);

        if ($left->money() === null || $shared === []) {
            return ['projects' => [], 'left' => $left, 'said' => []];
        }

        [$projects, $said, $undivided] = [[], [], []];

        foreach (CostRules::driversIn((int) $company->id, $days) as [$part, $rules]) {
            $isAll = $part->key() === $days->key();
            $rest = $isAll ? $shared : array_filter($this->costs->of($company, $part, $currency) ?? [], static fn (CostPart $one): bool => $one->project === null);
            $undivided = [...$undivided, ...$this->divide($company, $part, $currency, $rules, $rest, $projects, $said)];
        }

        return ['projects' => array_map(static fn (Money $one): Metric => Metric::ok($one)->asSureAs($left), $projects), 'left' => $this->costs->sum($company, $days, $undivided, $currency), 'said' => $said];
    }

    /**
     * @param  list<EnterpriseCostRule>  $rules  those that hold on every one of these days
     * @param  array<CostPart>  $shared
     * @param  array<int, Money>  $projects  what each bears so far
     * @param  list<array{rule: EnterpriseCostRule, amount: Money, why: ?string, why_ar: ?string}>  $said
     * @return array<CostPart> what none of the rules divides
     */
    private function divide(LegalEntity $company, DateRange $days, string $currency, array $rules, array $shared, array &$projects, array &$said): array
    {
        foreach ($rules as $rule) {
            [$its, $shared] = [array_filter($shared, static fn (CostPart $one): bool => self::isOf($rule, $one)), array_filter($shared, static fn (CostPart $one): bool => ! self::isOf($rule, $one))];
            $pool = CostFigures::sum($its, $currency)->money();

            if ($its === [] || $pool === null) {
                continue;
            }

            $shares = Allocation::of($pool, $this->weights($company, $days, $currency, $rule), $rule->divided_by.' v'.$rule->version);
            $said[] = ['rule' => $rule, 'amount' => $pool, 'why' => $shares->why, 'why_ar' => $shares->whyAr];

            if (! $shares->isAllocated()) {
                $shared = [...$shared, ...$its];

                continue;
            }

            foreach ($shares->each as $project => $amount) {
                $projects[$project] = isset($projects[$project]) ? $projects[$project]->plus($amount) : $amount;
            }
        }

        return $shared;
    }

    /** @return array<int, BigDecimal|string|int|null> how much of what costs are divided by each project has */
    private function weights(LegalEntity $company, DateRange $days, string $currency, EnterpriseCostRule $rule): array
    {
        if ($rule->divided_by === 'named') {
            $projects = Projects::of((int) $company->id);
            $weights = [];

            foreach ($rule->shares ?? [] as $project => $weight) {
                // Two that were joined since bear what both of them were to bear.
                $project = $projects->now((int) $project);
                $weights[$project] = isset($weights[$project]) ? BigDecimal::of($weights[$project])->plus($weight) : $weight;
            }

            return $weights;
        }

        $weights = [];

        if ($rule->divided_by === 'use') {
            foreach (Told::rows(ToldSources::USAGE_DAYS, (int) $company->id, $days)?->where('f.measure', $rule->measure)->selectRaw('f.connect_source_id as source, f.project_key, sum(f.value) as value')->groupBy('f.connect_source_id', 'f.project_key')->get() ?? [] as $one) {
                $project = Projects::of((int) $company->id)->meant((int) $one->source, $one->project_key);
                $project !== null && $weights[$project] = BigDecimal::of($weights[$project] ?? 0)->plus($one->value);
            }

            return $weights;
        }

        foreach (array_keys(Projects::of((int) $company->id)->names) as $project) {
            $told = $this->subscribed->figures($company, $days, $currency, $project);
            $has = $told['subscriptions']->decimal();

            // A project without a single subscription bears nothing. One with some and no known amount leaves the whole undivided.
            if ($has !== null && ! BigDecimal::of((string) $has)->isZero()) {
                $weights[$project] = $rule->divided_by === 'subscribers' ? $told['subscribers']->decimal() : $told['monthly']->money()?->toDecimalString();
            }
        }

        return $weights;
    }

    private static function isOf(EnterpriseCostRule $rule, CostPart $one): bool
    {
        return ($rule->service === null || $rule->service === $one->service) && ($rule->category === null || $rule->category === $one->category);
    }
}

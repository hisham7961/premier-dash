<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Feasibility\CapitalNeed;
use App\Domain\Intelligence\Feasibility\InvalidProjectPlan;
use App\Domain\Intelligence\Feasibility\PlanCase;
use App\Domain\Intelligence\Feasibility\ProjectCase;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Intelligence\Feasibility\ProjectsTogether;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What would become of each company if these options went this way: which case of each, and how much later.
 *
 * Each company by itself and under its own name. Plans of one company in one currency are laid over one calendar;
 * over two companies nothing is added, and what they would need from outside is laid in {@see CapitalBeside}.
 */
final readonly class Scenario
{
    public const LATEST = 60;

    public function __construct(private ProjectEngine $engine, private Performance $performance) {}

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @param  list<array{option_id: int, case: string, later_months: int}>  $choices
     * @return list<array<string, mixed>>
     */
    public function of(Collection $companies, array $choices, User $reader): array
    {
        $options = StrategyCapitalOption::query()->whereIn('legal_entity_id', $companies->modelKeys())->whereKey(array_column($choices, 'option_id'))->orderBy('id')->get()->keyBy('id');
        $chosen = array_column($choices, null, 'option_id');
        $today = $this->performance->lastDayOver($companies);
        $now = array_column($this->performance->cashOn($companies, $reader, DateRange::of($today, $today)), null, 'company_id');

        return $companies->map(function (LegalEntity $company) use ($options, $chosen, $now): array {
            $its = $options->where('legal_entity_id', $company->id);
            $rows = $its->map(fn (StrategyCapitalOption $one): array => $this->row($one, $chosen[$one->id]))->values()->all();
            $counted = array_values(array_filter($rows, static fn (array $row): bool => $row['case'] !== null));

            return [
                'company_id' => (int) $company->id, 'cash_now' => $now[(int) $company->id],
                'options' => array_map(static fn (array $row): array => array_diff_key($row, ['plan' => 1]), $rows),
                'together' => array_values(collect($counted)->groupBy(static fn (array $row): string => $row['plan']->currency)
                    ->map(static fn (Collection $of): array => ProjectsTogether::of($of->map(static fn (array $row): array => ['plan' => $row['plan'], 'case' => $row['case']])->values()->all()))->all()),
                // What of the chosen ones is not in it, so that nobody takes the rest for all of it.
                'left_out' => count($rows) - count($counted),
            ];
        })->values()->all();
    }

    /**
     * @param  array{option_id: int, case: string, later_months: int}  $choice
     * @return array<string, mixed>
     */
    private function row(StrategyCapitalOption $option, array $choice): array
    {
        $row = ['option' => $option, 'chosen' => $choice['case'], 'later_months' => $choice['later_months'], 'case' => null, 'need' => null, 'plan' => null, 'why_none' => null];

        if ($option->plan === null) {
            return [...$row, 'need' => OptionInFigures::of($option)->need, 'why_none' => Said::of('strategy_group.capital.no_plan')];
        }

        try {
            $first = ProjectPlan::of($option->plan);
            $plan = $choice['later_months'] === 0 ? $first : ProjectPlan::of([
                ...$option->plan, 'starts_on' => CarbonImmutable::parse($first->startsOn)->addMonthsNoOverflow($choice['later_months'])->format('Y-m'),
            ]);
        } catch (InvalidProjectPlan $refused) {
            // @redaction-exempt: our own sentence about one field of a plan. It quotes no record and no fault.
            return [...$row, 'why_none' => Said::of('strategy_group.capital.unknown_because', ['why' => ['en' => $refused->getMessage(), 'ar' => $refused->arabic]])];
        }

        $figures = $this->engine->work($plan, CompanyAuthority::companiesBehind((int) $option->legal_entity_id)[0] ?? null);
        $case = self::caseOf($choice['case'], [PlanCase::BASE => $figures->base(), PlanCase::BEST => $figures->best(), PlanCase::WORST => $figures->worst()]);

        return $case === null
            ? [...$row, 'why_none' => Said::of('strategy_group.scenario.no_such_case')]
            : [...$row, 'case' => $case, 'need' => CapitalNeed::of($case), 'plan' => $plan];
    }

    /** @param  array<string, ProjectCase|null>  $cases */
    private static function caseOf(string $name, array $cases): ?ProjectCase
    {
        return $cases[$name] ?? null;
    }
}

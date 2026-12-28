<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Intelligence\Economics\Allocation;
use App\Domain\Intelligence\Technology\ModelledMonth;
use App\Domain\Money\Money;
use App\Models\EnterpriseCostRule;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** One whole month of a subscription business: what each subscriber pays and costs, by project and by plan. */
final readonly class PlansOfAMonth
{
    public function __construct(private SubscribedFigures $subscribed, private Costs $costs, private SharedOut $shared, private DayRates $exchange) {}

    /** The last month that is over at the end of these days. A month that runs has most of its bills still to come. */
    public static function month(DateRange $days): DateRange
    {
        $end = CarbonImmutable::parse(min($days->endDate(), now()->subDay()->toDateString()));
        $month = $end->equalTo($end->endOfMonth()->startOfDay()) ? $end : $end->startOfMonth()->subDay();

        return DateRange::of($month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString());
    }

    /**
     * The month as a model. A cost counts for each subscriber where it grows with use, and as coming anyway where not.
     *
     * @return array{model: ModelledMonth, subscribers: Metric, price: Metric, cost: Metric, anyway: Metric, told: array<string, Metric>}
     */
    public function model(LegalEntity $company, DateRange $month, string $currency, ?int $project): array
    {
        $told = $this->subscribed->figures($company, $month, $currency, $project);
        ['grows' => $grows, 'anyway' => $anyway] = $this->costsOf($company, $month, $currency, $project);
        $cost = self::each($grows, $told['subscribers']);

        return ['model' => ModelledMonth::of($told['subscribers'], $told['per_subscriber'], $cost, $anyway, $told['monthly']), 'subscribers' => $told['subscribers'], 'price' => $told['per_subscriber'], 'cost' => $cost, 'anyway' => $anyway, 'told' => $told];
    }

    /**
     * What grows with use, and what comes anyway: for a project with what it bears of the costs that several share.
     *
     * @return array{grows: Metric, anyway: Metric}
     */
    private function costsOf(LegalEntity $company, DateRange $days, string $currency, ?int $project): array
    {
        $all = $this->costs->of($company, $days, $currency);
        $of = fn (string $grows): Metric => $this->costs->sum($company, $days, $all === null ? null : array_filter($all, static fn (CostPart $one): bool => ($project === null || $one->project === $project) && $one->grows === $grows), $currency);
        $anyway = $of('fixed');

        if ($project !== null && $anyway->isAvailable()) {
            $borne = $this->shared->among($company, $days, $currency)['projects'][$project] ?? null;
            $anyway = $borne?->money() === null ? $anyway : Metric::ok($anyway->money()->plus($borne->money()))->asSureAs($anyway, $borne);
        }

        return ['grows' => $of('variable'), 'anyway' => $anyway];
    }

    /**
     * Every plan of every project: who pays for it, what it brings, and what it bears of the costs of its project.
     *
     * @return list<array{key: string, project: ?int, name: ?string, subscribers: int, monthly: Metric, grows: Metric, anyway: Metric}>
     */
    public function plans(LegalEntity $company, DateRange $month, string $currency, ?int $project): array
    {
        $all = Subscriptions::of((int) $company->id);
        $end = $this->subscribed->close($company, $month->endDate());
        $rates = $all === [] ? [] : $this->exchange->rates($company, Subscriptions::currencies($all), $currency, $month->endDate());
        $found = [];

        foreach ($all as $one) {
            $at = $one->at($end);

            if ($at === null || ! $at->isPaying() || ($project !== null && $at->project !== $project)) {
                continue;
            }

            $key = ($at->project ?? 0).'|'.($at->plan === null ? '' : strtok($one->key, ':').':'.$at->plan);
            $found[$key] ??= ['project' => $at->project, 'plan' => $at->plan === null ? null : strtok($one->key, ':').':'.$at->plan, 'people' => [], 'worth' => BigDecimal::zero(), 'unknown' => 0];
            $found[$key]['people'][$one->customer ?? $one->key] = true;
            $worth = $at->monthly($end);
            $rate = $at->currency === null ? null : ($rates[$at->currency] ?? null);
            $worth === null || $rate === null ? $found[$key]['unknown']++ : $found[$key]['worth'] = $found[$key]['worth']->plus($worth->multipliedBy($rate));
        }

        $names = Read::of('plans', [(int) $company->id])->toBase()->select([])->selectRaw("connect_source_id || ':' || key as id, name")->pluck('name', 'id')->all();
        $parts = array_map(static fn (array $part): array => [$part[0], array_find($part[1], static fn (EnterpriseCostRule $one): bool => $one->service === null && $one->category === null && in_array($one->divided_by, ['subscribers', 'revenue'], true))], CostRules::driversIn((int) $company->id, $month));
        $rows = [];

        foreach (array_unique(array_column($found, 'project')) as $of) {
            $its = array_filter($found, static fn (array $one): bool => $one['project'] === $of);
            $bears = $this->borneByPlans($company, $month, $currency, $of, $its, $parts);

            foreach ($its as $key => $one) {
                $rows[] = ['key' => $key, 'project' => $of, 'name' => $one['plan'] === null ? null : ($names[$one['plan']] ?? substr($one['plan'], strpos($one['plan'], ':') + 1)), 'subscribers' => count($one['people']),
                    'monthly' => $one['unknown'] > 0 ? Metric::missing(Unavailable::RECURRING_AMOUNT_NOT_RECORDED, ...self::said('without_a_price', ['n' => $one['unknown']])) : Metric::ok(Money::of($one['worth'], $currency)), 'grows' => $bears['grows'][$key], 'anyway' => $bears['anyway'][$key]];
            }
        }

        usort($rows, static fn (array $a, array $b): int => $b['subscribers'] <=> $a['subscribers'] ?: $a['key'] <=> $b['key']);

        return $rows;
    }

    /**
     * What each plan bears of the costs of its project. One plan bears all of them. Several divide what came on each day by
     * the way that was agreed on for shared costs and held on that day, and what came on a day without one is with none.
     *
     * @param  array<string, array{people: array<string, true>, worth: BigDecimal}>  $plans
     * @param  non-empty-list<array{0: DateRange, 1: ?EnterpriseCostRule}>  $parts
     * @return array{grows: array<string, Metric>, anyway: array<string, Metric>}
     */
    private function borneByPlans(LegalEntity $company, DateRange $month, string $currency, ?int $project, array $plans, array $parts): array
    {
        if ($project === null) {
            $none = array_fill_keys(array_keys($plans), Metric::missing(Unavailable::NOBODY_RECORDED_IT, ...self::said('no_project')));

            return ['grows' => $none, 'anyway' => $none];
        }

        if (count($plans) === 1) {
            return array_map(static fn (Metric $whole): array => [array_key_first($plans) => $whole], $this->costsOf($company, $month, $currency, $project));
        }

        $borne = ['grows' => [], 'anyway' => []];

        foreach ($parts as [$days, $rule]) {
            $weights = $rule === null ? [] : array_map(static fn (array $one): BigDecimal|int => $rule->divided_by === 'revenue' ? $one['worth'] : count($one['people']), $plans);

            foreach ($this->costsOf($company, $days, $currency, $project) as $what => $whole) {
                $shares = $whole->money() === null || $rule === null ? null : Allocation::of($whole->money(), $weights, $rule->divided_by.' v'.$rule->version);

                foreach (array_keys($plans) as $key) {
                    $borne[$what][$key][] = match (true) {
                        $whole->money() === null => $whole,
                        $shares?->isAllocated() ?? false => $shares->of($key)->asSureAs($whole),
                        // Nothing came on these days, so there is nothing to divide.
                        $whole->money()->isZero() && count($parts) > 1 => $whole,
                        default => Metric::missing(Unavailable::NOBODY_RECORDED_IT, ...self::said('no_driver')),
                    };
                }
            }
        }

        $sum = static fn (array $its): Metric => array_find($its, static fn (Metric $one): bool => $one->money() === null)
            ?? Metric::ok(array_reduce(array_slice($its, 1), static fn (Money $all, Metric $one): Money => $all->plus($one->money()), $its[0]->money()))->asSureAs(...$its);

        return array_map(static fn (array $of): array => array_map($sum, $of), $borne);
    }

    private static function each(Metric $whole, Metric $people): Metric
    {
        $n = $people->decimal();

        return match (true) {
            $whole->money() === null => $whole,
            $n === null || BigDecimal::of((string) $n)->isZero() => Metric::unavailable(Unavailable::NO_ACTIVITY),
            default => Metric::ok($whole->money()->dividedBy((string) $n, RoundingMode::HalfUp))->asSureAs($whole, $people),
        };
    }

    /**
     * @param  array<string, int|string>  $with
     * @return array{0: string, 1: string}
     */
    private static function said(string $what, array $with = []): array
    {
        return [(string) __('enterprise_tech.untold.'.$what, $with, 'en'), (string) __('enterprise_tech.untold.'.$what, $with, 'ar')];
    }
}

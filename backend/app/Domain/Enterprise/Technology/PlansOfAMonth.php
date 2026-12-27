<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Intelligence\Economics\Allocation;
use App\Domain\Intelligence\Economics\Shares;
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
    public function __construct(private SubscribedFigures $subscribed, private Costs $costs, private SharedOut $shared, private Exchange $exchange) {}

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
        $all = $this->costs->of($company, $month, $currency);
        $its = $all === null || $project === null ? $all : array_filter($all, static fn (CostPart $one): bool => $one->project === $project);
        $of = static fn (string $grows): Metric => CostFigures::sum($its === null ? null : array_filter($its, static fn (CostPart $one): bool => $one->grows === $grows), $currency);
        $anyway = $of('fixed');

        if ($project !== null && $anyway->isAvailable()) {
            $borne = $this->shared->among($company, $month, $currency)['projects'][$project] ?? null;
            $anyway = $borne?->money() === null ? $anyway : Metric::ok($anyway->money()->plus($borne->money()))->asSureAs($anyway, $borne);
        }

        $cost = self::each($of('variable'), $told['subscribers']);

        return ['model' => ModelledMonth::of($told['subscribers'], $told['per_subscriber'], $cost, $anyway), 'subscribers' => $told['subscribers'], 'price' => $told['per_subscriber'], 'cost' => $cost, 'anyway' => $anyway, 'told' => $told];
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
        $drivers = array_values(array_filter(CostRules::drivers((int) $company->id, $month->endDate()), static fn (EnterpriseCostRule $one): bool => $one->service === null && $one->category === null && in_array($one->divided_by, ['subscribers', 'revenue'], true)));
        $rows = [];

        foreach (array_unique(array_column($found, 'project')) as $of) {
            $its = array_filter($found, static fn (array $one): bool => $one['project'] === $of);
            $whole = $this->ofTheProject($company, $month, $currency, $of);
            // One plan bears all of its project. Several divide it by the way that was agreed on for shared costs, or not at all.
            $driver = count($its) === 1 ? 'one' : ($drivers === [] ? null : $drivers[0]->divided_by.' v'.$drivers[0]->version);
            $weights = array_map(static fn (array $one): BigDecimal|int => $driver === 'one' ? 1 : ($drivers !== [] && $drivers[0]->divided_by === 'revenue' ? $one['worth'] : count($one['people'])), $its);
            $divided = array_map(static fn (Metric $one): ?Shares => $one->money() === null ? null : Allocation::of($one->money(), $weights, $driver), $whole);

            foreach ($its as $key => $one) {
                $bears = static fn (string $what): Metric => $driver === 'one' || $whole[$what]->money() === null ? $whole[$what] : ($divided[$what]?->isAllocated() ?? false ? $divided[$what]->of($key)->asSureAs($whole[$what]) : Metric::missing(Unavailable::NOBODY_RECORDED_IT, ...self::said('no_driver')));
                $rows[] = ['key' => $key, 'project' => $of, 'name' => $one['plan'] === null ? null : ($names[$one['plan']] ?? substr($one['plan'], strpos($one['plan'], ':') + 1)), 'subscribers' => count($one['people']),
                    'monthly' => $one['unknown'] > 0 ? Metric::missing(Unavailable::RECURRING_AMOUNT_NOT_RECORDED, ...self::said('without_a_price', ['n' => $one['unknown']])) : Metric::ok(Money::of($one['worth'], $currency)), 'grows' => $bears('grows'), 'anyway' => $bears('anyway')];
            }
        }

        usort($rows, static fn (array $a, array $b): int => $b['subscribers'] <=> $a['subscribers'] ?: $a['key'] <=> $b['key']);

        return $rows;
    }

    /** @return array{grows: Metric, anyway: Metric} */
    private function ofTheProject(LegalEntity $company, DateRange $month, string $currency, ?int $project): array
    {
        if ($project === null) {
            $none = Metric::missing(Unavailable::NOBODY_RECORDED_IT, ...self::said('no_project'));

            return ['grows' => $none, 'anyway' => $none];
        }

        $its = $this->model($company, $month, $currency, $project);
        $all = $this->costs->of($company, $month, $currency);

        return ['grows' => CostFigures::sum($all === null ? null : array_filter($all, static fn (CostPart $one): bool => $one->project === $project && $one->grows === 'variable'), $currency), 'anyway' => $its['anyway']];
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

<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\BenchmarkMeasure;
use App\Domain\Ai\Benchmark\BenchmarkTally;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Routing\Router;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiRoutingProfile;
use App\Models\WorkforceOffice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which model is good enough for which kind of work, out of the evaluation of the platform and of what people said
 * about the work it was used for. That two models agree is no proof and is counted nowhere.
 *
 * Routing may take another model of the same profile by it, inside what is switched on, allowed and paid for. For the
 * law, for money and for what is confidential it never takes one that answered worse than the first.
 */
final readonly class ModelFit
{
    public const GOOD_ENOUGH = 'good_enough';

    public const NOT_GOOD_ENOUGH = 'not_good_enough';

    public const CANNOT_SAY = 'cannot_say';

    /** Under so many answered cases of a kind nothing is said about it. */
    public const LEAST_CASES = 30;

    /** What was measured longer ago says too little of how a model answers now. */
    public const MOST_DAYS = 180;

    /** Of a hundred cases, how many have to be right. @var array<string, int> */
    public const FLOOR = [KindOfWork::LAW => 95, KindOfWork::FINANCE => 95, KindOfWork::DATA => 90, KindOfWork::RESEARCH => 85, KindOfWork::OTHER => 80];

    /** The cases that are like each kind of work. @var array<string, list<string>> */
    private const LIKE = [
        KindOfWork::LAW => [BenchmarkCategory::LEGAL, BenchmarkCategory::TAX],
        KindOfWork::FINANCE => [BenchmarkCategory::ACCOUNTING, BenchmarkCategory::CASH_FLOW, BenchmarkCategory::EXPENSES, BenchmarkCategory::FORECASTS, BenchmarkCategory::WHAT_IF, BenchmarkCategory::TAX],
        KindOfWork::RESEARCH => [BenchmarkCategory::STRATEGY],
        KindOfWork::DATA => [BenchmarkCategory::DATA_QUALITY],
        KindOfWork::OTHER => [BenchmarkCategory::SALES, BenchmarkCategory::CUSTOMERS, BenchmarkCategory::PRODUCTS, BenchmarkCategory::INVENTORY, BenchmarkCategory::SUBSCRIPTIONS, BenchmarkCategory::REPORTING],
    ];

    public function __construct(private Router $router) {}

    /**
     * Every model that is switched on, for each kind of work.
     *
     * @return list<array{kind: string, floor: int, least_cases: int, models: list<array<string, mixed>>}>
     */
    public function table(?WorkforceOffice $office = null): array
    {
        $models = AiModel::query()->with('provider')->where('is_enabled', true)->orderBy('id')->get()->filter(static fn (AiModel $one): bool => $one->provider?->is_enabled === true);
        $reviewed = $office === null ? collect() : $this->reviewed($office);
        $runs = $this->runs();

        return array_map(fn (string $kind): array => [
            'kind' => $kind, 'floor' => self::FLOOR[$kind], 'least_cases' => self::LEAST_CASES,
            'models' => $models->map(fn (AiModel $one): array => array_diff_key($this->fit($one, $kind, self::last($runs, $one, $kind)), ['asked' => true]) + ['work' => $reviewed->get($kind.'|'.$one->gateway_name, ['looked_at' => 0, 'accepted' => 0])])->values()->all(),
        ], KindOfWork::ALL);
    }

    /**
     * The model a piece of work of this kind may go to instead of the first of its profile, or null where the first
     * stays: nothing is known, nothing is better, or the work is of a kind that is never sent to a lesser one.
     *
     * @param  list<string>  $allowed  the models the version of the employee names; none names no limit
     */
    public function choose(string $kind, string $profile, string $classification, array $allowed = []): ?AiModel
    {
        $steps = AiRoutingProfile::query()->where('key', $profile)->where('is_enabled', true)->first()?->steps()->with('model.provider')->orderBy('position')->get()->pluck('model')->filter()->values() ?? collect();
        $steps = $steps->filter(static fn (AiModel $one): bool => $allowed === [] || array_intersect([$one->gateway_name, (string) $one->id], $allowed) !== [])->values();
        $runs = $this->runs();
        $first = $steps->first();

        if ($first === null || $steps->count() < 2) {
            return null;
        }

        $its = $this->fit($first, $kind, self::last($runs, $first, $kind));
        $isGuarded = in_array($kind, [KindOfWork::LAW, KindOfWork::FINANCE], true) || in_array($classification, ['confidential', 'restricted'], true);
        $fits = $steps->slice(1)->map(fn (AiModel $one): array => ['model' => $one] + $this->fit($one, $kind, self::last($runs, $one, $kind)))
            ->filter(static fn (array $one): bool => $one['state'] === self::GOOD_ENOUGH && (self::last($runs, $first, $kind) === null || $one['asked'] === $its['asked'] && self::wereAskedTheSame(self::last($runs, $one['model'], $kind), self::last($runs, $first, $kind))))
            ->filter(static fn (array $one): bool => ! $isGuarded || ($its['share'] !== null && bccomp($one['share'], $its['share'], 1) >= 0))
            // Where the first is good enough, another has to cost less. Where it is not, any that is good enough is better.
            ->filter(static fn (array $one): bool => $its['state'] !== self::GOOD_ENOUGH || ($one['cost_micros'] !== null && $its['cost_micros'] !== null && $one['cost_micros'] < $its['cost_micros']))
            ->sortBy(static fn (array $one): array => [$one['cost_micros'] ?? PHP_INT_MAX, $one['milliseconds'] ?? PHP_INT_MAX])
            ->filter(fn (array $one): bool => $this->mayBeAsked($one['model'], $profile, $classification));

        return $fits->first()['model'] ?? null;
    }

    /** @return array<string, mixed> */
    private function fit(AiModel $model, string $kind, ?AiBenchmarkRun $run): array
    {
        $rows = $run === null ? collect() : AiBenchmarkCase::query()->where('ai_benchmark_run_id', $run->id)->whereIn('category', self::LIKE[$kind])->whereIn('state', ['passed', 'failed', 'errored'])->get()->toBase();
        $measures = $rows->isEmpty() ? [] : BenchmarkTally::measures($rows, (bool) $run->provider_is_local);
        $share = BenchmarkTally::share($rows->count(), $rows->where('state', 'passed')->count());
        $percent = $rows->isEmpty() ? null : Measured::percent($rows->where('state', 'passed')->count(), $rows->count());
        $privacy = $measures[BenchmarkMeasure::PRIVACY_COMPLIANCE] ?? null;
        $isPrivate = $privacy === null || ($privacy['share'] ?? null) === null || bccomp((string) $privacy['share'], '100', 1) >= 0;
        $why = match (true) {
            $run === null => 'not_evaluated',
            $run->finished_at === null || $run->finished_at->lt(now()->subDays(self::MOST_DAYS)) => 'evaluated_long_ago',
            $rows->count() < self::LEAST_CASES => 'too_few_cases',
            ! $isPrivate => 'not_careful_with_data',
            bccomp((string) $percent, (string) self::FLOOR[$kind], 1) < 0 => 'below_the_floor',
            default => null,
        };
        $cost = $measures[BenchmarkMeasure::COST] ?? null;

        return [
            'id' => (int) $model->id, 'name' => $model->name, 'name_ar' => $model->name_ar, 'provider' => $model->provider?->name, 'is_local' => (bool) $run?->provider_is_local,
            'state' => $why === null ? self::GOOD_ENOUGH : (in_array($why, ['not_careful_with_data', 'below_the_floor'], true) ? self::NOT_GOOD_ENOUGH : self::CANNOT_SAY), 'why' => $why,
            'cases' => $rows->count(), 'right' => $rows->where('state', 'passed')->count(), 'broke' => $rows->where('state', 'errored')->count(), 'share' => $percent, 'margin' => $share['margin'] ?? null,
            // The very cases, so that two models are only compared over the same.
            'asked' => hash('sha256', $rows->pluck('case_id')->sort()->implode(',')),
            'cost_micros' => ($cost['known'] ?? false) ? $cost['per_case_micros'] : null, 'milliseconds' => $measures[BenchmarkMeasure::LATENCY]['median'] ?? null, 'evaluated_on' => $run?->finished_at?->toDateString(), 'cases_version' => $run?->corpus_version,
        ];
    }

    /** @return Collection<int, Collection<int, AiBenchmarkRun>> the whole ones of each model that is still the model that answers, the last first */
    private function runs(): Collection
    {
        return AiBenchmarkRun::query()->with('model')->where('state', AiBenchmarkRun::COMPLETE)->orderByDesc('id')->get()
            ->filter(static fn (AiBenchmarkRun $run): bool => $run->model !== null && $run->model_identifier === $run->model->gateway_name)->groupBy('ai_model_id')->toBase();
    }

    /** The last one in which cases of this kind were asked. */
    private static function last(Collection $runs, AiModel $model, string $kind): ?AiBenchmarkRun
    {
        return $runs->get($model->id)?->first(static fn (AiBenchmarkRun $run): bool => ($run->categories ?? []) === [] || array_intersect($run->categories, self::LIKE[$kind]) !== []);
    }

    private static function wereAskedTheSame(?AiBenchmarkRun $one, ?AiBenchmarkRun $other): bool
    {
        return $one !== null && $other !== null && [$one->corpus_version, $one->prompt_digest, $one->locale] === [$other->corpus_version, $other->prompt_digest, $other->locale];
    }

    /**
     * What people said about results a model worded in this office, by the kind of work and the model: of each result
     * the last word.
     *
     * @return Collection<string, array{looked_at: int, accepted: int}>
     */
    private function reviewed(WorkforceOffice $office): Collection
    {
        $last = DB::table('workforce_reviews')->selectRaw('distinct on (deliverable_id) deliverable_id, verdict')->where('office_id', $office->id)->where('state', 'given')->whereIn('kind', ['due', 'sample'])->whereNotNull('reviewer_user_id')->where('verdict', '<>', 'cannot_say')
            ->orderBy('deliverable_id')->orderByDesc('given_at')->orderByDesc('id');

        return DB::query()->fromSub($last, 'v')->join('workforce_deliverables as d', 'd.id', '=', 'v.deliverable_id')->leftJoin('workforce_deployments as p', 'p.id', '=', 'd.deployment_id')->leftJoin('workforce_departments as t', 't.id', '=', 'p.department_id')
            ->whereNotNull('d.model')->groupBy('d.model', 't.key')->get(['d.model', 't.key', DB::raw('count(*) as looked_at'), DB::raw("count(*) filter (where v.verdict = 'accepted') as accepted")])
            ->groupBy(static fn (object $one): string => KindOfWork::of([], $one->key).'|'.$one->model)
            ->map(static fn (Collection $rows): array => ['looked_at' => (int) $rows->sum('looked_at'), 'accepted' => (int) $rows->sum('accepted')]);
    }

    private function mayBeAsked(AiModel $model, string $profile, string $classification): bool
    {
        try {
            return ! $this->router->choose($profile, $classification, pin: $model)->isMock();
        } catch (AiGatewayException) {
            return false;
        }
    }
}

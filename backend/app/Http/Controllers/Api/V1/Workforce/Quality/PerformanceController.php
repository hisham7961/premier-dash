<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Quality;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\Advice;
use App\Domain\Workforce\Quality\CostOfResults;
use App\Domain\Workforce\Quality\KindOfWork;
use App\Domain\Workforce\Quality\Measured;
use App\Domain\Workforce\Quality\MeasureRecords;
use App\Domain\Workforce\Quality\Measures;
use App\Domain\Workforce\Quality\ModelFit;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Quality\PerformanceRequest;
use App\Http\Support\WorkforceReviewView as View;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceMeasure;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** How the work of the employees of an office turns out, what could be changed, and which model fits which work. */
final class PerformanceController extends Controller
{
    private const DAYS = 90;

    /** Months that are over and shown in a row. */
    private const MONTHS = 12;

    public function __construct(private readonly Measures $measures, private readonly OfficeClock $clock) {}

    /** Everybody of the office with a few measures and what is on their table. They are not ranked. */
    public function index(PerformanceRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$from, $until] = $this->days($request, $office);
        $staff = WorkforceDeployment::query()->with(['employee', 'department', 'version'])->where('office_id', $office->id)->whereNotNull('version_id')
            ->when($request->validated('department'), static fn ($of, mixed $department) => $of->where('department_id', (int) $department))->orderBy('department_id')->orderBy('id')->get();
        $all = $this->measures->records($office, $staff->pluck('id')->map(static fn (mixed $one): int => (int) $one)->all(), $from, $until)->openToTheReader();
        $load = self::load($office, null);
        $costs = $this->costs($request->user(), $office, $from, $until);

        return response()->json(['data' => ['from' => $from, 'until' => $until, 'staff' => $staff->map(fn (WorkforceDeployment $one): array => [
            'who' => Who::employee($one), 'version' => $one->version?->number, 'measures' => array_map(self::said(...), $this->measures->of($one, $office, $all)), 'left_out' => $all->leftOut[(int) $one->id] ?? 0, 'load' => self::loadOf($load, (int) $one->id), 'cost' => $costs?->of((int) $one->id),
        ])->all(), 'may' => $costs === null ? [] : ['view_costs']]]);
    }

    /** One employee: the measures of the days asked for, each version of its own, the months that are over, and side by side with another where that is asked. */
    public function show(PerformanceRequest $request, WorkforceOffice $office, int $deployment): JsonResponse
    {
        $one = self::found($office, $deployment);
        $with = $request->filled('with') ? self::found($office, (int) substr((string) $request->validated('with'), 1)) : $one;
        [$version, $other] = [$this->version($one, $request->validated('version')), $this->version($with, $request->validated('with_version'))];
        [$from, $until] = $this->days($request, $office);
        $all = $this->measures->records($office, array_values(array_unique([(int) $one->id, (int) $with->id])), $from, $until)->openToTheReader();
        $its = $all->only((int) $one->id, $version);
        $versions = WorkforceDeploymentVersion::query()->where('deployment_id', $one->id)->orderByDesc('number')->limit(20)->get();
        $costs = $this->costs($request->user(), $office, $from, $until);
        [$months, $shut] = $this->months($one, $request->validated('version') === null ? null : $version, $office);

        return response()->json(['data' => [
            'who' => Who::employee($one), 'from' => $from, 'until' => $until, 'version' => $versions->firstWhere('id', $version)?->number, 'measures' => array_map(self::said(...), $this->measures->of($one, $office, $all, $version)),
            'results' => $its->checks->pluck('order_id')->unique()->count(), 'left_out' => $its->leftOut[(int) $one->id] ?? 0, 'median_seconds' => self::median($its), 'load' => self::loadOf(self::load($office, (int) $one->id), (int) $one->id), 'cost' => $costs?->of((int) $one->id, $version),
            'versions' => $versions->map(static fn (WorkforceDeploymentVersion $v): array => ['id' => (int) $v->id, 'number' => $v->number, 'state' => $v->state, 'results' => $all->only((int) $one->id, (int) $v->id)->checks->pluck('order_id')->unique()->count()])->all(),
            'models' => $its->runs->whereNotNull('model')->countBy('model')->map(static fn (int $n, string $model): array => ['model' => $model, 'results' => $n])->values()->all(),
            'months' => $months, 'months_left_out' => $shut,
            'findings' => View::lines(WorkforceReview::query()->seenBy($request->user())->with(View::WITH)->where('worker_id', $one->id)->where('state', WorkforceReview::GIVEN)->whereRaw("findings <> '[]'::jsonb")->orderByDesc('given_at')->limit(10)->get()),
            // Whom it can be laid beside: whoever has the same role here.
            'others' => $one->employee?->template_key === null ? [] : WorkforceDeployment::query()->with(['employee', 'department'])->where('office_id', $office->id)->whereKeyNot($one->id)->whereNotNull('version_id')->whereHas('employee', static fn ($of) => $of->where('template_key', $one->employee->template_key))->orderBy('id')->limit(50)->get()->map(static fn (WorkforceDeployment $of): array => Who::employee($of))->all(),
            'beside' => $request->filled('with') || $request->filled('with_version') ? $this->beside($one, $version, $with, $other, $office, $all) : null, 'may' => $costs === null ? [] : ['view_costs'],
        ]]);
    }

    public function advice(Request $request, WorkforceOffice $office, Advice $advice): JsonResponse
    {
        $found = $advice->for($office);
        $staff = WorkforceDeployment::query()->with(['employee', 'department'])->whereKey(array_filter(array_merge(array_column($found, 'deployment'), array_column($found, 'with'))))->get()->keyBy('id');

        return response()->json(['data' => array_map(static fn (array $one): array => [
            'kind' => View::word('advice', $one['kind']), 'who' => Who::employee($staff->get($one['deployment'])), 'with' => Who::employee($staff->get($one['with'])), 'leads_to' => $one['leads_to'],
            'because' => array_map(static function (array $why): array {
                $said = static fn (string $locale): string => View::say('advice_because.'.$why['key'], $locale, ['count' => (string) $why['count'], 'of' => (string) $why['of'], 'days' => (string) Advice::DAYS, 'work' => (string) $why['work'], 'issue' => $why['issue'] === null ? '' : View::say('issues.'.$why['issue'], $locale)]);

                return $why + ['en' => $said('en'), 'ar' => $said('ar')];
            }, $one['because']),
        ], $found), 'meta' => ['days' => Advice::DAYS, 'may' => OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_STAFF, $office) ? ['change_staff'] : []]]);
    }

    /** Roles that several offices have for themselves and hardly use. Nothing is said of an office whose staff the reader may not change. */
    public function sharing(Request $request, Advice $advice, OfficeContext $context): JsonResponse
    {
        $offices = $context->upkeep(static fn (): array => WorkforceOffice::query()->with(['members', 'legalEntity'])->whereKey(OfficesInReach::of($request->user()))->get()
            ->filter(static fn (WorkforceOffice $one): bool => OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_STAFF, $one))->modelKeys());

        return response()->json(['data' => $context->upkeep(static fn (): array => array_map(static function (array $one): array {
            $with = ['count' => (string) $one['orders'], 'of' => (string) count(array_unique(array_column($one['staff'], 'office_id'))), 'days' => (string) Advice::DAYS];

            return ['kind' => View::word('advice', 'share'), 'role' => $one['role'], 'orders' => $one['orders'], 'en' => View::say('advice_because.offices_with_little_work', 'en', $with), 'ar' => View::say('advice_because.offices_with_little_work', 'ar', $with),
                'staff' => array_map(static fn (WorkforceDeployment $of): array => ['office_id' => (int) $of->office_id, 'who' => Who::employee($of)], $one['staff'])];
        }, $advice->sharing($offices))), 'meta' => ['days' => Advice::DAYS]]);
    }

    public function models(Request $request, WorkforceOffice $office, ModelFit $fit): JsonResponse
    {
        $mayCosts = OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_VIEW_COSTS, $office);

        return response()->json(['data' => array_map(static fn (array $of): array => ['kind' => View::word('work_kinds', $of['kind'])] + ['models' => array_map(static fn (array $one): array => ['state' => View::word('fit_states', $one['state']), 'why' => $one['why'] === null ? null : View::word('fit_why', $one['why'])]
            + ($mayCosts ? $one : array_diff_key($one, ['cost_micros' => true])), $of['models'])] + $of, $fit->table($office)),
            'meta' => ['most_days' => ModelFit::MOST_DAYS, 'never_cheaper' => [KindOfWork::LAW, KindOfWork::FINANCE], 'may' => $mayCosts ? ['view_costs'] : []]]);
    }

    /** @return array{0: string, 1: string} */
    private function days(PerformanceRequest $request, WorkforceOffice $office): array
    {
        $today = $this->clock->today($office);

        return [$request->validated('from') ?? $today->subDays((int) ($request->validated('days') ?? self::DAYS) - 1)->toDateString(), $request->validated('until') ?? $today->toDateString()];
    }

    private function version(WorkforceDeployment $of, mixed $asked): ?int
    {
        return $asked === null ? null : (int) WorkforceDeploymentVersion::query()->where('deployment_id', $of->id)->findOrFail((int) $asked)->id;
    }

    /** @return array<string, mixed> */
    private function beside(WorkforceDeployment $one, ?int $version, WorkforceDeployment $other, ?int $its, WorkforceOffice $office, MeasureRecords $all): array
    {
        $said = $this->measures->beside($one, $version, $other, $its, $office, $all);

        return ['who' => Who::employee($other), 'version_id' => $its, 'comparable' => $said['comparable'], 'why' => $said['why'] === null ? null : View::word('compare_why', $said['why']), 'works' => $said['works'], 'this' => array_map(self::said(...), $said['this']), 'other' => array_map(self::said(...), $said['other'])];
    }

    /**
     * The months that are over, as they were kept. They were counted of everything, so a month with work its reader may
     * not open is not shown to them, and they are told which.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<string>} and the first days of the months left out
     */
    private function months(WorkforceDeployment $one, ?int $version, WorkforceOffice $office): array
    {
        $kept = WorkforceMeasure::query()->with('version:id,number')->where('deployment_id', $one->id)->when($version, static fn ($of) => $of->where('version_id', $version))
            ->where('from_on', '>=', now()->subMonths(self::MONTHS)->startOfMonth()->toDateString())->orderBy('from_on')->orderBy('version_id')->orderBy('id')->get();
        $days = $kept->mapWithKeys(static fn (WorkforceMeasure $of): array => [$of->from_on->toDateString() => $of->until_on->toDateString()]);
        // One question for all of them first: mostly there is nothing its reader may not open.
        $isShut = fn (string $from, string $until): bool => $this->measures->records($office, [(int) $one->id], $from, $until)->openToTheReader()->leftOut !== [];
        $shut = $days->isEmpty() || ! $isShut((string) $days->keys()->first(), (string) $days->last()) ? [] : $days->filter(static fn (string $until, string $from): bool => $isShut($from, $until))->keys()->all();

        return [$kept->reject(static fn (WorkforceMeasure $of): bool => in_array($of->from_on->toDateString(), $shut, true))
            ->groupBy(static fn (WorkforceMeasure $of): string => $of->from_on->toDateString().'|'.$of->version_id)
            ->map(static fn (Collection $of): array => ['from' => $of->first()->from_on->toDateString(), 'until' => $of->first()->until_on->toDateString(), 'version' => $of->first()->version?->number, 'method_version' => $of->first()->method_version,
                'measures' => $of->map(static fn (WorkforceMeasure $kept): array => self::said(new Measured($kept->measure, $kept->state, $kept->numerator, $kept->denominator, $kept->sample, $kept->of_all, $kept->least_sample, $kept->why, $kept->target, $kept->extra)))->values()->all()])->values()->all(), $shut];
    }

    /** @return array<string, mixed> */
    private static function said(Measured $one): array
    {
        $said = $one->toArray();

        return ['name' => View::say('measures.'.$one->key.'.name', 'en'), 'name_ar' => View::say('measures.'.$one->key.'.name', 'ar'), 'how' => View::say('measures.'.$one->key.'.how', 'en'), 'how_ar' => View::say('measures.'.$one->key.'.how', 'ar'),
            'state' => View::word('measure_states', $one->state), 'why' => $said['why'] === null ? null : View::word('measure_why', $said['why']), 'extra' => (object) $one->extra] + $said;
    }

    /** What lies on their tables now. It says how busy they are and nothing about how good. */
    private static function load(WorkforceOffice $office, ?int $deployment): Collection
    {
        return WorkforceOrder::query()->whateverItNeeds()->where('office_id', $office->id)->whereNotNull('deployment_id')->when($deployment, static fn ($of) => $of->where('deployment_id', $deployment))->whereNotIn('stage', [Stage::Completed, Stage::Closed, Stage::Cancelled])->toBase()
            ->selectRaw("deployment_id, count(*) as open, count(*) filter (where due_at < ?) as late, count(*) filter (where stage = 'in_review') as in_review, count(*) filter (where stage in ('blocked', 'failed')) as stuck", [now()->utc()->toDateTimeString()])->groupBy('deployment_id')->get()->keyBy('deployment_id');
    }

    /** @return array{open: int, late: int, in_review: int, stuck: int} */
    private static function loadOf(Collection $load, int $deployment): array
    {
        $its = $load->get($deployment);

        return ['open' => (int) ($its->open ?? 0), 'late' => (int) ($its->late ?? 0), 'in_review' => (int) ($its->in_review ?? 0), 'stuck' => (int) ($its->stuck ?? 0)];
    }

    private function costs(User $reader, WorkforceOffice $office, string $from, string $until): ?CostOfResults
    {
        return OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_VIEW_COSTS, $office) ? CostOfResults::in($office, ...$this->measures->moments($office, $from, $until)) : null;
    }

    private static function median(MeasureRecords $of): ?int
    {
        $all = $of->runs->where('outcome', '<>', 'failed')->pluck('seconds')->filter(static fn (mixed $one): bool => $one !== null)->map(static fn (mixed $one): int => (int) $one)->sort()->values();

        return $all->isEmpty() ? null : $all[intdiv($all->count() - 1, 2)];
    }

    private static function found(WorkforceOffice $office, int $deployment): WorkforceDeployment
    {
        return WorkforceDeployment::query()->with(['employee', 'department', 'version'])->where('office_id', $office->id)->findOrFail($deployment);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Ops;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Gateway\Breaker;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Workforce\Governance\SwitchDesk;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Recovery\StuckWork;
use App\Domain\Workforce\Recovery\WhatIsDone;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Tower\EndOfDay;
use App\Domain\Workforce\Tower\HealthOfRunning;
use App\Domain\Workforce\Tower\OfficesBesideEachOther;
use App\Domain\Workforce\Tower\Tower;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Ops\ListOpsRequest;
use App\Http\Requests\Workforce\Ops\ReadDayRequest;
use App\Http\Resources\Workforce\GovAnswer;
use App\Http\Resources\Workforce\OpsAnswer;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Http\Support\Refusal;
use App\Http\Support\Words;
use App\Http\Support\WorkforceOrderView;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHeard;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

/** What goes on in an office at this moment, what a day came to, and how the running of it stands. */
final class TowerController extends Controller
{
    public function __construct(private readonly Tower $tower, private readonly OpsAnswer $answer, private readonly OfficeHours $hours) {}

    public function show(Request $request, WorkforceOffice $office, SwitchDesk $switches, SourcesStand $sources, HealthOfRunning $health): JsonResponse
    {
        $zone = $this->hours->of($office)['zone'];
        $books = array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $office->companyIds()))));
        $reads = array_filter(array_map(static fn (SourceStanding $one): ?CarbonImmutable => $one->lastRead, $books === [] ? [] : $sources->of(FactSource::ofTheMirror(), $books)));

        return response()->json(['data' => [
            'counts' => Tower::numbers($this->tower->counts($office, $request->user())),
            // While nobody looks, nothing is found stuck or missed: that comes before every count.
            'clock' => $health->clock(),
            // Of these nobody counts yet, and that is said: it is not nought.
            'not_counted' => array_map(static fn (string $group): array => ['group' => $group, 'why' => OpsAnswer::why('its_piece_is_not_there')], $this->tower->notCountedYet()),
            'cost_today' => $this->tower->costToday($office, $request->user()),
            'next' => WorkforceSchedule::query()->where('office_id', $office->id)->with(['deployment.employee', 'deployment.department'])->inForce()->paused(false)->where('next_at', '>=', Tower::longSince()->utc())->orderBy('next_at')->limit(5)->get()
                ->map(static fn (WorkforceSchedule $one): array => ['schedule' => (int) $one->id, 'names' => $one->names, 'who' => $one->deployment === null ? null : Who::employee($one->deployment), 'at' => $one->next_at->toIso8601String(), 'there' => OfficeHours::there($one->next_at, $zone)])->all(),
            'books_read' => ['oldest' => $reads === [] ? null : min($reads)->toIso8601String(), 'why' => $reads === [] ? OpsAnswer::why('no_books_are_read') : null],
            'models' => Breaker::state(), 'switches' => $switches->of($office, $request->user()),
        ], 'meta' => ['as_of' => now()->toIso8601String(), 'zone' => $zone, 'clock' => Words::zone($zone)]]);
    }

    /** The offices this reader may open beside each other, each as its own tower tells it. Nothing is added up over two of them. */
    public function beside(Request $request, OfficesBesideEachOther $offices, HealthOfRunning $health): JsonResponse
    {
        $page = $offices->page($request->user(), Paginator::resolveCurrentPage());
        $told = array_map(static fn (array $one): array => ['why' => OpsAnswer::why($one['why']), 'cost_why' => OpsAnswer::why($one['cost_why']), 'clock' => Words::zone($one['zone'])] + $one, $page->items());

        return response()->json([
            'data' => ['clock' => $health->clock(), 'offices' => $told],
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'as_of' => now()->toIso8601String()],
        ]);
    }

    /** The rows a number was counted from, by the same query. */
    public function count(ListOpsRequest $request, WorkforceOffice $office, string $count, StaffAnswer $staff, GovAnswer $gov): JsonResponse
    {
        $reader = $request->user();
        $one = $this->tower->counts($office, $reader, [$count])[$count] ?? null;

        if ($one === null) {
            return Refusal::notFound(OpsAnswer::WORDS, 'no_such_count');
        }

        [$size, $page] = [(int) ($request->validated('per_page') ?? 25), (int) ($request->validated('page') ?? 1)];
        $total = $one['list']?->count() ?? (clone $one['query'])->count();
        $rows = $one['list']?->forPage($page, $size)->values() ?? new Collection($one['query']->orderBy($one['query']->getModel()->getQualifiedKeyName())->forPage($page, $size)->get()->all());

        return response()->json([
            'data' => match ($one['group']) {
                Tower::WORK => $this->work($office, $rows, $reader),
                Tower::EMPLOYEES => (new Rows($rows->all()))->loadMissing(StaffAnswer::ROW)->toBase()->map(static fn (WorkforceDeployment $who): array => $staff->row($who, $office, $reader))->all(),
                Tower::SCHEDULES => $this->answer->schedules($rows, $office, $reader),
                Tower::APPROVALS => $gov->requests($rows, $office, $reader),
                default => $one['by']?->lines($rows, $reader) ?? [],
            },
            'meta' => ['count' => $count, 'kind' => $one['group'], 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $size)), 'as_of' => now()->toIso8601String()],
        ]);
    }

    public function day(ReadDayRequest $request, WorkforceOffice $office, EndOfDay $days): JsonResponse
    {
        $today = CarbonImmutable::now($this->hours->of($office)['zone'])->startOfDay();
        $on = $request->validated('on') === null ? $today : CarbonImmutable::parse($request->validated('on'), $today->timezone);

        // What is open now is not what was open then, so a day long over is not told as if it were known.
        return $on->greaterThan($today) || $on->lessThan($today->subDays(31))
            ? Refusal::because([$on->greaterThan($today) ? 'this_day_has_not_come' : 'this_day_is_too_long_ago'], OpsAnswer::WORDS)
            : response()->json(['data' => $days->of($office, $request->user(), $on) + ['clock' => Words::zone($today->getTimezone()->getName())]]);
    }

    public function heard(ListOpsRequest $request, WorkforceOffice $office): JsonResponse
    {
        $zone = $this->hours->of($office)['zone'];
        $page = WorkforceHeard::query()->where('office_id', $office->id)->when($request->validated('state'), static fn ($some, string $state) => $some->where('state', $state))->orderByDesc('heard_at')->orderByDesc('id')->paginate((int) ($request->validated('per_page') ?? 25));

        return response()->json([
            'data' => $this->answer->heard($page->items(), $office, $request->user(), $zone),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'zone' => $zone, 'triggers' => array_map(static fn (string $key): array => ['key' => $key, 'names' => TriggerCatalogue::names($key)], TriggerCatalogue::all())],
        ]);
    }

    public function health(Request $request, WorkforceOffice $office, HealthOfRunning $health): JsonResponse
    {
        return response()->json(['data' => $health->of($office, $request->user()) + ['what_is_done' => WhatIsDone::told()]]);
    }

    public function healthOfThePlatform(HealthOfRunning $health, OfficeContext $offices): JsonResponse
    {
        return response()->json(['data' => $offices->upkeep(static fn (): array => $health->ofThePlatform()) + ['what_is_done' => WhatIsDone::told()]]);
    }

    /** @return list<array<string, mixed>> */
    private function work(WorkforceOffice $office, Collection $rows, User $reader): array
    {
        $rows = (new Rows($rows->all()))->loadMissing([...OrderList::WITH, 'task' => static fn ($task) => $task->withoutGlobalScopes()->with('assignee:id,name')]);
        $others = $reader->hasPermission(Permissions::WORKFORCE_ASSIGN) ? StuckWork::others($office, $rows) : [];

        return array_map(static fn (array $line): array => $line + ['others' => array_map(Who::employee(...), $others[(int) $line['id']] ?? [])], array_values(WorkforceOrderView::lines($rows, $reader)));
    }
}

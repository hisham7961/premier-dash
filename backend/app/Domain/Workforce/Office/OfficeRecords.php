<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderWork;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Staff\WorksToday;
use App\Domain\Workforce\Talk\GoingOn;
use App\Models\Scopes\OfficeNeedsScope;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use App\Models\WorkforceProject;
use App\Models\WorkforceReview;
use App\Models\WorkforceRun;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Everything the picture of one or several offices is worked out from, read once each however many work there:
 * who belongs to them, their work that is not over, the runs that are alive, what is held and which looks wait.
 *
 * All work is read, whatever its reader may know, or somebody busy with it would be shown as idle. What of it may be
 * told stands in `open` and nowhere else, and whoever draws asks {@see isOpen()} before a word or a number.
 */
final class OfficeRecords
{
    /** The least of an order and of its task that is needed to say how it stands. */
    private const ORDER = ['id', 'office_id', 'task_id', 'parent_id', 'deployment_id', 'kind', 'stage', 'stage_reason', 'stage_at', 'came_from', 'came_from_id', 'project_id', 'priority', 'due_at'];

    /** @param  array<int, object>  $open  work whose words the reader may know, by its number */
    /** @var array<string, array<int, array<int, WorkforceHold>>>|null */
    private ?array $over = null;

    private function __construct(
        /** @var Collection<int, WorkforceOffice> */
        public readonly Collection $offices,
        /** @var Collection<int, WorkforceDeployment> at work or paused, by number */
        public readonly Collection $employees,
        /** @var Collection<int, WorkforcePerson> colleagues of today, by number */
        public readonly Collection $people,
        /** @var Collection<int, WorkforceOrder> not over, or handed in just now */
        private readonly Collection $orders,
        /** @var array<int, WorkforceRun> alive, by the number of the order; with the kind, skill and title of its step */
        private readonly array $runs,
        private readonly array $open,
        /** @var Collection<int, WorkforceHold> */
        private readonly Collection $holds,
        /** @var array<int, int|null> what each department belongs to */
        private readonly array $above,
        /** @var array<int, array{0: int|null, 1: string|null, 2: int|null}> work above the work that is open: what it is a part of and what it came from */
        private readonly array $chain,
        /** @var array<int, string> why an employee does not work today */
        private readonly array $notToday,
        /** @var array<int, bool> employees for whom a look waits, and whether the reader may know of one of these */
        private readonly array $looks,
        /** @var array<int, int> looks that wait in an office, as far as the reader may know of them */
        public readonly array $looksWaiting,
        /** @var array<int, true> employees who work for another office of the reader now */
        private readonly array $elsewhere,
        /** @var array<int, list<array{meeting: int, room: string|null, kind: string, since: string, people: list<int>, employees: list<int>}>> the meetings that run now, by office */
        public readonly array $meetings,
    ) {}

    /**
     * Standing in the offices that are read.
     *
     * @param  list<WorkforceOffice>  $offices
     */
    public static function of(array $offices, User $reader, ?int $deployment = null): self
    {
        $offices = collect($offices)->keyBy('id');
        $ids = $offices->keys()->all();
        $employees = WorkforceDeployment::query()->whereIn('office_id', $ids)->when($deployment !== null, static fn (Builder $one): Builder => $one->whereKey($deployment))
            ->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED, WorkforceDeployment::SUSPENDED])->with(['employee', 'department', 'responsible'])->orderBy('id')->get()->keyBy('id');
        $people = $deployment !== null ? new Collection : WorkforcePerson::query()->whereIn('office_id', $ids)->with(['department', 'user' => static fn ($user) => $user->with(OfficesInReach::BY_PERSON)])->orderBy('id')->get()->keyBy('id');
        OfficesInReach::ahead($people->pluck('user'));
        $days = $offices->map(static fn (WorkforceOffice $one): string => app(OfficeClock::class)->today($one)->toDateString());
        // Whoever does not reach the office any more is no colleague of today: their account was turned off, or a company taken from them.
        $people = $people->filter(static fn (WorkforcePerson $one): bool => $one->isHereOn($days[$one->office_id]) && OfficesInReach::reaches($one->user, $offices[$one->office_id]));
        $orders = self::ordersOf($ids, $employees->modelKeys(), $deployment !== null ? [] : $people->pluck('user_id')->all());
        $holds = WorkforceHold::query()->whateverTheOffice()->standing()->where('scope', '<>', WorkforceHold::BUDGET)
            ->where(static fn (Builder $either): Builder => $either->whereNull('office_id')->orWhereIn('office_id', $ids))->orderBy('id')->get();
        $looks = WorkforceReview::query()->whateverItNeeds()->whereIn('office_id', $ids)->where('state', WorkforceReview::WAITING)->toBase()->get(['id', 'office_id', 'order_id', 'reviewer_deployment_id']);
        $open = self::openAmong(array_values(array_unique([...$orders->modelKeys(), ...$looks->pluck('order_id')->filter()->map(intval(...))->all()])), $reader);
        // A look is known to whoever may know of what it needs and of the work it is about.
        $told = $looks->isEmpty() ? [] : OfficeNeedsScope::openTo(WorkforceReview::query()->whereKey($looks->pluck('id')->all()), $reader)->toBase()->pluck('id')->flip()->all();
        $known = $looks->filter(static fn (object $one): bool => isset($told[$one->id]) && ($one->order_id === null || isset($open[(int) $one->order_id])));

        return new self(
            $offices, $employees, $people, $orders, self::runsOf($orders), $open, $holds,
            WorkforceDepartment::query()->whereIn('office_id', $ids)->pluck('parent_id', 'id')->all(),
            self::chainOf($orders, $holds), self::whoRestsToday($employees, $offices),
            $looks->whereNotNull('reviewer_deployment_id')->pluck('reviewer_deployment_id')->flip()->map(static fn (int $_, int $one): bool => $known->contains('reviewer_deployment_id', $one))->all(),
            $known->countBy('office_id')->all(),
            self::busyElsewhere($employees, $reader),
            $offices->map(static fn (WorkforceOffice $one): array => GoingOn::in($one))->all(),
        );
    }

    /** @return list<WorkforceOrder> of an employee, the oldest first */
    public function workOf(WorkforceDeployment $one): array
    {
        return $this->byEmployee()->get($one->id)?->all() ?? [];
    }

    /** @return list<WorkforceOrder> what a person has in their own hands and began */
    public function doneByHand(WorkforcePerson $one): array
    {
        return $this->byPerson()->get($one->office_id.':'.$one->user_id)?->all() ?? [];
    }

    public function isOpen(WorkforceOrder $order): bool
    {
        return isset($this->open[(int) $order->id]);
    }

    public function order(int $number): ?WorkforceOrder
    {
        return $this->orders->get($number);
    }

    public function runOf(WorkforceOrder $order): ?WorkforceRun
    {
        return $this->runs[(int) $order->id] ?? null;
    }

    /** Whether a look waits for this employee. What it is about is not said. */
    public function hasToLook(WorkforceDeployment $one): bool
    {
        return isset($this->looks[(int) $one->id]);
    }

    /** Whether the reader may know that it is a look that waits, and not only that something does. */
    public function isLookOpen(WorkforceDeployment $one): bool
    {
        return $this->looks[(int) $one->id] ?? false;
    }

    public function whyNotToday(WorkforceDeployment $one): ?string
    {
        return $this->notToday[(int) $one->id] ?? null;
    }

    public function worksElsewhere(WorkforceDeployment $one): bool
    {
        return isset($this->elsewhere[(int) $one->id]);
    }

    /** @return array{meeting: int, room: string|null, kind: string, since: string, people: list<int>, employees: list<int>}|null the meeting somebody takes part in at this moment */
    public function meetingOf(WorkforceDeployment|WorkforcePerson $one): ?array
    {
        return array_find($this->meetings[$one->office_id] ?? [], static fn (array $now): bool => $one instanceof WorkforcePerson ? in_array((int) $one->user_id, $now['people'], true) : in_array((int) $one->id, $now['employees'], true));
    }

    /** The hold nearest to the whole over an employee, or over a piece of its work. */
    public function holdOver(WorkforceDeployment $one, ?WorkforceOrder $order = null): ?WorkforceHold
    {
        [$orders, $schedules] = $this->partsOf($order);
        $departments = [];

        for ($at = $one->department_id; $at !== null && ! in_array((int) $at, $departments, true); $at = $this->above[(int) $at] ?? null) {
            $departments[] = (int) $at;
        }

        // Laid out once by what each one stops: every piece of work of everybody is asked about.
        $this->over ??= self::byWhatTheyStop($this->holds);

        foreach ([WorkforceHold::EVERYTHING => [0], WorkforceHold::OFFICE => [0], WorkforceHold::DEPARTMENT => $departments, WorkforceHold::EMPLOYEE => [(int) $one->id], WorkforceHold::SCHEDULE => $schedules, WorkforceHold::RUN => $orders] as $scope => $named) {
            $found = [];

            foreach (isset($this->over[$scope]) ? $named : [] as $id) {
                $found += array_filter($this->over[$scope][$id] ?? [], static fn (WorkforceHold $hold): bool => $hold->office_id === null || $hold->office_id === $one->office_id);
            }

            if ($found !== []) {
                return $found[min(array_keys($found))];
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, WorkforceHold>  $holds
     * @return array<string, array<int, array<int, WorkforceHold>>> by the scope and by what is named in it, each at its place in the row
     */
    private static function byWhatTheyStop(Collection $holds): array
    {
        $over = [];

        foreach ($holds->values() as $place => $hold) {
            $over[$hold->scope][(int) (isset(WorkforceHold::NAMED_BY[$hold->scope]) ? $hold->{WorkforceHold::NAMED_BY[$hold->scope]} : 0)][$place] = $hold;
        }

        return $over;
    }

    /** @return list<WorkforceHold> what stands over a whole office */
    public function holdsOver(WorkforceOffice $office): array
    {
        return $this->holds->filter(static fn (WorkforceHold $one): bool => $one->office_id === null || ($one->office_id === (int) $office->id && $one->scope === WorkforceHold::OFFICE))->values()->all();
    }

    /** @return array<string, int> how much work that has not begun lies before whom, by `d12` and `u7`, as far as the reader may know of it */
    public function trays(WorkforceOffice $office): array
    {
        $trays = [];

        foreach ($this->orders as $order) {
            if ($order->office_id === (int) $office->id && in_array($order->stage, [Stage::Requested, Stage::Planned, Stage::Queued, Stage::Waiting, Stage::RetryScheduled, Stage::Reopened], true) && $this->isOpen($order)) {
                $who = $order->deployment_id !== null ? 'd'.$order->deployment_id : 'u'.$order->assigned_to;
                $trays[$who] = ($trays[$who] ?? 0) + 1;
            }
        }

        return $trays;
    }

    /** @return Collection<int, Collection<int, WorkforceOrder>> */
    private function byEmployee(): Collection
    {
        return $this->grouped['d'] ??= $this->orders->whereNotNull('deployment_id')->groupBy('deployment_id')->map->values();
    }

    /** @return Collection<string, Collection<int, WorkforceOrder>> */
    private function byPerson(): Collection
    {
        return $this->grouped['u'] ??= $this->orders->whereNull('deployment_id')->where('stage', Stage::Running)->groupBy(static fn (WorkforceOrder $one): string => $one->office_id.':'.$one->assigned_to)->map->values();
    }

    /** @var array<string, Collection<int|string, Collection<int, WorkforceOrder>>> */
    private array $grouped = [];

    /** @return array{0: list<int>, 1: list<int>} the work and all it is a part of, and the schedules any of it came from */
    private function partsOf(?WorkforceOrder $order): array
    {
        [$orders, $schedules] = [[], []];

        for ($at = $order === null ? null : (int) $order->id; $at !== null && ! in_array($at, $orders, true); $at = $parent) {
            $orders[] = $at;
            [$parent, $from, $id] = $this->chain[$at] ?? [null, null, null];
            $from === 'schedule' && $schedules[] = (int) $id;
        }

        return [$orders, $schedules];
    }

    /**
     * @param  list<int>  $offices
     * @param  list<int>  $employees
     * @param  list<int>  $people
     * @return Collection<int, WorkforceOrder>
     */
    private static function ordersOf(array $offices, array $employees, array $people): Collection
    {
        $lately = now()->subMinutes((int) config('premier.workforce.picture.handed_in_minutes'))->utc();

        return WorkforceOrder::query()->whateverItNeeds()->whereIn('workforce_orders.office_id', $offices)
            ->join('tasks', 'tasks.id', '=', 'workforce_orders.task_id')
            ->select([...array_map(static fn (string $one): string => 'workforce_orders.'.$one, self::ORDER), 'tasks.title as title', 'tasks.assigned_to as assigned_to'])
            ->where(static fn (Builder $whose): Builder => $whose->whereIn('workforce_orders.deployment_id', $employees)->orWhere(static fn (Builder $theirs): Builder => $theirs->whereNull('workforce_orders.deployment_id')->whereIn('tasks.assigned_to', $people)))
            ->where(static fn (Builder $which): Builder => $which->whereNotIn('stage', Stage::settled())->orWhere(static fn (Builder $just): Builder => $just->where('stage', Stage::Completed->value)->where('stage_at', '>=', $lately)))
            ->orderBy('workforce_orders.id')->get()->keyBy('id');
    }

    /**
     * @param  Collection<int, WorkforceOrder>  $orders
     * @return array<int, WorkforceRun>
     */
    private static function runsOf(Collection $orders): array
    {
        return $orders->isEmpty() ? [] : WorkforceRun::query()->whereIn('workforce_runs.order_id', $orders->modelKeys())->where('workforce_runs.state', '<>', WorkforceRun::ENDED)
            ->leftJoin('workforce_run_steps as now', static fn ($step) => $step->on('now.run_id', '=', 'workforce_runs.id')->on('now.key', '=', 'workforce_runs.step'))
            ->select(['workforce_runs.id', 'workforce_runs.order_id', 'workforce_runs.state', 'workforce_runs.lease_until', 'workforce_runs.heard_at', 'workforce_runs.began_at', 'workforce_runs.step', 'workforce_runs.steps_done', 'workforce_runs.steps_known', 'now.kind as step_kind', 'now.skill_key as step_skill', 'now.title as step_title'])
            ->get()->keyBy('order_id')->all();
    }

    /**
     * Of some work what this reader may be told of. Two things keep its words from somebody: a permission it rests
     * on, and the record of an older center it is about.
     *
     * @param  list<int>  $orders
     * @return array<int, object{id: int, task_id: int, deployment_id: int|null, assigned_to: int|null, title: string}> by its number
     */
    public static function openAmong(array $orders, User $reader): array
    {
        if ($orders === []) {
            return [];
        }

        $open = OfficeNeedsScope::openTo(WorkforceOrder::query()->whereKey($orders), $reader)->join('tasks', 'tasks.id', '=', 'workforce_orders.task_id')->toBase()
            ->get(['workforce_orders.id', 'workforce_orders.task_id', 'workforce_orders.deployment_id', 'tasks.assigned_to', 'tasks.title', 'tasks.kind'])->keyBy('id');
        $older = $open->where('kind', '<>', OrderWork::KIND)->pluck('task_id')->all();
        $closed = $older === [] ? [] : WorkIsAbout::to($reader)->closedAmong(Task::query()->withoutGlobalScopes()->whereKey($older)->get());

        return $open->reject(static fn (object $one): bool => isset($closed[(int) $one->task_id]))->all();
    }

    /**
     * Only a hold over one piece of work or over a schedule asks what the work is a part of. Work above that is over
     * already is read level by level.
     *
     * @param  Collection<int, WorkforceOrder>  $orders
     * @param  Collection<int, WorkforceHold>  $holds
     * @return array<int, array{0: int|null, 1: string|null, 2: int|null}>
     */
    private static function chainOf(Collection $orders, Collection $holds): array
    {
        if ($holds->whereIn('scope', [WorkforceHold::RUN, WorkforceHold::SCHEDULE])->isEmpty()) {
            return [];
        }

        $projects = $orders->pluck('project_id')->filter()->unique()->all();
        // The parts of a project begun by a schedule go back to it as the work of a schedule does.
        $begun = $projects === [] ? [] : WorkforceProject::query()->whereKey($projects)->where('came_from', 'schedule')->pluck('came_from_id', 'id')->all();
        $line = static fn (object $one): array => isset($begun[$one->project_id]) ? [$one->parent_id === null ? null : (int) $one->parent_id, 'schedule', (int) $begun[$one->project_id]] : [$one->parent_id === null ? null : (int) $one->parent_id, $one->came_from, $one->came_from_id === null ? null : (int) $one->came_from_id];
        $chain = $orders->map($line)->all();

        while (($above = array_values(array_diff(array_filter(array_column($chain, 0)), array_keys($chain)))) !== []) {
            $more = WorkforceOrder::query()->whateverItNeeds()->whereKey($above)->toBase()->get(['id', 'parent_id', 'came_from', 'came_from_id', 'project_id'])->keyBy('id')->map($line)->all();
            $chain += $more + array_fill_keys($above, [null, null, null]);
        }

        return $chain;
    }

    /**
     * @param  Collection<int, WorkforceDeployment>  $employees
     * @param  Collection<int, WorkforceOffice>  $offices
     * @return array<int, string>
     */
    private static function whoRestsToday(Collection $employees, Collection $offices): array
    {
        [$rests, $known] = [[], []];
        $today = $offices->map(static fn (WorkforceOffice $one): string => app(OfficeClock::class)->today($one)->toDateString());
        WorksToday::ahead($employees);

        foreach ($employees as $one) {
            // That one of them is paused says nothing of the others.
            if (! $one->isSetToWork()) {
                continue;
            }

            // Asked once for all who are answered for by the same person, work for the same one and are within their days or outside of them alike.
            [$is, $now] = [$one->getAttributes(), $today[$one->office_id]];
            $alike = implode('|', [$is['office_id'], $is['responsible_user_id'], $one->employee?->for_user_id, (int) (substr((string) $is['from_on'], 0, 10) > $now), (int) ($is['until_on'] !== null && substr((string) $is['until_on'], 0, 10) < $now)]);
            $known[$alike] ??= app(WorksToday::class)->whyNot($one, $offices[$one->office_id]);
            $known[$alike] !== [] && $rests[(int) $one->id] = $known[$alike][0];
        }

        return $rests;
    }

    /**
     * A specialist whom several offices share is shown here with its work here. That it works for another one is said
     * only where the reader may open that office as well, and not which, nor at what.
     *
     * @param  Collection<int, WorkforceDeployment>  $employees
     * @return array<int, true>
     */
    private static function busyElsewhere(Collection $employees, User $reader): array
    {
        $shared = $employees->filter(static fn (WorkforceDeployment $one): bool => $one->employee?->kind === WorkforceEmployee::SHARED);

        if ($shared->isEmpty()) {
            return [];
        }

        $others = OfficesInReach::of($reader);
        $busy = WorkforceRun::query()->whateverTheOffice()->join('workforce_deployments as at', 'at.id', '=', 'workforce_runs.deployment_id')->whereIn('at.employee_id', $shared->pluck('employee_id')->unique()->all())
            ->whereIn('workforce_runs.office_id', $others)->where('workforce_runs.state', WorkforceRun::RUNNING)->where('workforce_runs.lease_until', '>', now()->utc())->toBase()->get(['at.employee_id', 'workforce_runs.office_id']);

        return $shared->filter(static fn (WorkforceDeployment $one): bool => $busy->contains(static fn (object $run): bool => (int) $run->employee_id === $one->employee_id && (int) $run->office_id !== $one->office_id))->map(static fn (): bool => true)->all();
    }
}

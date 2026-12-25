<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\Permissions as P;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Pressed on the page of emergencies: pauses and stops, from one piece of work to everything. An office and an
 * employee are put to rest by the desks that keep them; the rest stands here. It holds from the moment it is written,
 * because each step asks for it; what runs is asked to end, and `HoldBook::settle()` puts down when it has.
 *
 * Taking one away starts nothing: every piece of work asks for its rights anew when it goes on.
 */
final readonly class HoldDesk
{
    /** The register of the law is watched by no employee, and still: who follows it up stands still meanwhile. */
    public const LAW = 'the_law_is_followed_up_by_nobody';

    public const RESEARCH_OF_THE_LAW = 'the_law_is_not_read_meanwhile';

    public const BEYOND_THEIR_OFFICES = 'offices_beyond_yours_rest_as_well';

    public function __construct(private HoldBook $book, private OfficeDesk $offices, private StaffDesk $staff, private OfficeTrail $trail, private OfficeContext $context, private Runner $runner) {}

    /** Nothing is changed by asking. */
    public function foresee(?WorkforceOffice $office, string $scope, ?int $target, User $by, ?string $kind = null): Reckoning
    {
        $hold = $this->unsaved($office, $scope, $target);
        $problems = $this->whyNotPlaced($office, $scope, $target, $by, $kind ?? $this->kindOf($scope));

        if (array_intersect($problems, ['not_permitted', 'nothing_there']) !== []) {
            return new Reckoning($problems, [], ['running' => 0, 'waiting' => 0, 'employees' => 0, 'offices' => 0], [], []);
        }

        $settled = array_map(static fn (Stage $one): string => $one->value, array_filter(Stage::cases(), static fn (Stage $one): bool => $one->isSettled()));
        // Whoever administers the center stops every office, and is told the figures of those they reach.
        $told = $this->officesTold($office, $by);
        $running = $this->book->running($hold)->whereIn('office_id', $told)->count();
        $work = [
            'running' => $running,
            'waiting' => $this->book->under($hold)->whereIn('office_id', $told)->whereNotIn('stage', $settled)->count() - $running,
            'employees' => $this->employeesUnder($hold)->whereIn('office_id', $told)->count(),
            'offices' => $office !== null ? 1 : WorkforceOffice::query()->whateverTheOffice()->whereKey($told)->where('state', '<>', WorkforceOffice::OFF)->count(),
        ];

        return new Reckoning($problems, $this->warnings($hold, $by), $work,
            ['work_by_hand', 'the_older_centers', 'reading_what_stands', ...($scope === WorkforceHold::BUDGET ? ['work_that_costs_nothing'] : [])],
            ['what_was_sent_is_paid', ...($running > 0 ? ['the_step_that_runs'] : [])]);
    }

    /**
     * @param  list<string>  $confirmed  the warnings this person has read
     * @return array{0: WorkforceHold|null, 1: list<string>}
     */
    public function place(?WorkforceOffice $office, string $scope, ?int $target, string $why, User $by, ?string $kind = null, array $confirmed = []): array
    {
        $kind ??= $this->kindOf($scope);
        $problems = [...$this->whyNotPlaced($office, $scope, $target, $by, $kind), ...(trim($why) === '' ? ['say_why'] : [])];
        $problems = $problems !== [] ? $problems : array_values(array_diff($this->warnings($this->unsaved($office, $scope, $target), $by), $confirmed) === [] ? [] : ['confirm_what_it_means']);

        if ($problems !== []) {
            return [null, $problems];
        }

        [$hold, $problems] = DB::transaction(function () use ($office, $scope, $target, $why, $by, $kind): array {
            $problems = match ($scope) {
                WorkforceHold::OFFICE => $this->offices->put($office, $kind === WorkforceHold::STOP ? WorkforceOffice::STOPPED : WorkforceOffice::PAUSED, $by, $why),
                WorkforceHold::EMPLOYEE => $this->staff->move(WorkforceDeployment::query()->findOrFail($target), WorkforceDeployment::SUSPENDED, $by, $why),
                default => [],
            };

            if ($problems !== []) {
                return [null, $problems];
            }

            $hold = $this->book->begins($office, $scope, $target, $why, $by, $kind);
            $office !== null && in_array($scope, [WorkforceHold::OFFICE, WorkforceHold::EMPLOYEE], true) || $this->onTheTrail('workforce.hold.placed', $hold, $office, $by);

            return [$hold, []];
        });

        $hold === null || $this->askWhatRunsToEnd($hold, $by, $why);

        return [$hold, $problems];
    }

    /** @return list<string> */
    public function lift(WorkforceHold $hold, ?WorkforceOffice $office, User $by, ?string $why): array
    {
        $why = trim((string) $why);
        $problems = $hold->lifted_at !== null ? ['hold_is_lifted'] : array_keys(array_filter([
            'not_permitted' => ! $this->mayLift($hold, $office, $by),
            'say_why_it_goes_on' => $why === '' && $hold->kind === WorkforceHold::STOP,
        ]));

        return $problems !== [] ? $problems : DB::transaction(function () use ($hold, $office, $by, $why): array {
            $problems = match ($hold->scope) {
                WorkforceHold::OFFICE => $this->offices->put($office, WorkforceOffice::ON, $by, $why),
                WorkforceHold::EMPLOYEE => $this->backToWork(WorkforceDeployment::query()->findOrFail($hold->deployment_id), $by, $why),
                default => [],
            };

            if ($problems === [] && $this->book->ends($office, $hold->scope, $hold->target(), $by, $why) !== null) {
                in_array($hold->scope, [WorkforceHold::OFFICE, WorkforceHold::EMPLOYEE], true) || $this->onTheTrail('workforce.hold.lifted', $hold, $office, $by);
            }

            return $problems;
        });
    }

    public function mayPlace(?WorkforceOffice $office, string $scope, User $by): bool
    {
        return match ($scope) {
            WorkforceHold::EVERYTHING => $by->hasPermission(P::WORKFORCE_ADMINISTER) || $this->holdsItInEveryOffice($by, [P::WORKFORCE_STOP, P::WORKFORCE_GOVERN]),
            // The desk of the offices keeps their state, so it is its right that is asked and offered here.
            WorkforceHold::OFFICE => $this->holdsOne($by, OfficeDesk::takes(WorkforceOffice::ON, WorkforceOffice::PAUSED), $office),
            WorkforceHold::EMPLOYEE => $this->holdsOne($by, [P::WORKFORCE_STOP, P::WORKFORCE_APPOINT], $office),
            WorkforceHold::BUDGET => $this->holdsOne($by, [P::WORKFORCE_STOP, P::WORKFORCE_GOVERN, P::WORKFORCE_MANAGE_BUDGETS], $office),
            WorkforceHold::SCHEDULE => $this->holdsOne($by, [P::WORKFORCE_STOP, P::WORKFORCE_GOVERN, P::WORKFORCE_SCHEDULE], $office),
            default => $this->holdsOne($by, [P::WORKFORCE_STOP, P::WORKFORCE_GOVERN], $office),
        };
    }

    /** A pause by whoever may set one. A stop only by whoever governs or administers. */
    public function mayLift(WorkforceHold $hold, ?WorkforceOffice $office, User $by): bool
    {
        return match (true) {
            $hold->scope === WorkforceHold::EVERYTHING => $by->hasPermission(P::WORKFORCE_ADMINISTER) || $this->holdsItInEveryOffice($by, [P::WORKFORCE_GOVERN]),
            $hold->kind === WorkforceHold::STOP => $this->holdsOne($by, [P::WORKFORCE_GOVERN, P::WORKFORCE_ADMINISTER], $office),
            default => $this->mayPlace($office, $hold->scope, $by),
        };
    }

    /** @return list<string> */
    private function whyNotPlaced(?WorkforceOffice $office, string $scope, ?int $target, User $by, string $kind): array
    {
        return match (true) {
            ! in_array($scope, WorkforceHold::SCOPES, true), ($scope === WorkforceHold::EVERYTHING) !== ($office === null) => ['nothing_there'],
            ! $this->mayPlace($office, $scope, $by) => ['not_permitted'],
            ! $this->isThere($office, $scope, $target) => ['nothing_there'],
            $kind === WorkforceHold::STOP && ! in_array($scope, [WorkforceHold::OFFICE, WorkforceHold::EVERYTHING], true) => ['a_stop_is_for_an_office_or_everything'],
            $scope === WorkforceHold::EMPLOYEE && ! WorkforceDeployment::query()->findOrFail($target)->isSetToWork() => ['employee_not_at_work'],
            ($standing = $this->book->standing($office, $scope, $target)) !== null && ($standing->kind === $kind || $standing->kind === WorkforceHold::STOP) => ['it_rests_already'],
            default => [],
        };
    }

    private function isThere(?WorkforceOffice $office, string $scope, ?int $target): bool
    {
        return match ($scope) {
            WorkforceHold::EMPLOYEE => $target !== null && WorkforceDeployment::query()->whereKey($target)->exists(),
            WorkforceHold::DEPARTMENT => $target !== null && WorkforceDepartment::query()->whereKey($target)->exists(),
            WorkforceHold::RUN => $target !== null && WorkforceOrder::query()->find($target)?->stage->isSettled() === false,
            WorkforceHold::SCHEDULE => $target !== null && WorkforceSchedule::query()->whereKey($target)->where('state', '<>', WorkforceSchedule::ENDED)->exists(),
            default => true,
        };
    }

    /** @return list<string> */
    private function warnings(WorkforceHold $hold, User $by): array
    {
        return array_keys(array_filter([
            self::LAW => $hold->scope !== WorkforceHold::BUDGET && $this->employeesUnder($hold)->whereHas('employee', static fn ($one) => $one->withoutGlobalScopes()->where('officer', 'legal'))->exists(),
            self::BEYOND_THEIR_OFFICES => $hold->office_id === null && WorkforceOffice::query()->whateverTheOffice()->where('state', '<>', WorkforceOffice::OFF)->whereKeyNot($this->officesTold(null, $by))->exists(),
        ]));
    }

    /** @return list<int> the offices whose work this reader is told of: the one they stand in, or each they reach */
    public function officesTold(?WorkforceOffice $office, User $reader): array
    {
        return $office !== null ? [(int) $office->id] : ReadOnce::of('the offices '.$reader->id.' is told of', static fn (): array => WorkforceOffice::query()->whateverTheOffice()->with('members')->orderBy('id')->get()
            ->filter(static fn (WorkforceOffice $one): bool => OfficesInReach::reaches($reader, $one))->map(static fn (WorkforceOffice $one): int => (int) $one->id)->values()->all());
    }

    /** @return Builder<WorkforceDeployment> those at work now who would stand still */
    private function employeesUnder(WorkforceHold $hold): Builder
    {
        $all = WorkforceDeployment::query()->whateverTheOffice()->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])
            ->when($hold->office_id !== null, static fn ($here) => $here->where('office_id', $hold->office_id));

        return match ($hold->scope) {
            WorkforceHold::EMPLOYEE => $all->whereKey($hold->deployment_id),
            WorkforceHold::DEPARTMENT => $all->whereIn('department_id', WorkChain::below((int) $hold->department_id, (int) $hold->office_id)),
            WorkforceHold::RUN, WorkforceHold::SCHEDULE, WorkforceHold::BUDGET => $all->whereRaw('1 = 0'),
            default => $all,
        };
    }

    /** After it is on record: whoever runs the work ends it at the next safe place. */
    private function askWhatRunsToEnd(WorkforceHold $hold, User $by, string $why): void
    {
        foreach ($this->book->running($hold)->with(['office' => static fn ($office) => $office->withoutGlobalScopes()])->orderBy('id')->get()->groupBy('office_id') as $orders) {
            $office = $orders->first()->office;
            $this->context->upkeep(function () use ($orders, $office, $by, $why): void {
                foreach ($orders as $order) {
                    $this->runner->stop($order, ActingFor::person($by, $office), $why);
                }
            }, $office);
        }

        $this->book->settle();
        $hold->refresh();
    }

    /** @return list<string> */
    private function backToWork(WorkforceDeployment $employee, User $by, string $why): array
    {
        return $employee->state !== WorkforceDeployment::SUSPENDED ? [] : $this->staff->move($employee, $employee->suspended_from ?? WorkforceDeployment::ACTIVE, $by, $why);
    }

    /** What would be asked for, without asking for it. */
    public function unsaved(?WorkforceOffice $office, string $scope, ?int $target): WorkforceHold
    {
        $column = WorkforceHold::NAMED_BY[$scope] ?? null;

        return new WorkforceHold(['office_id' => $office?->id, 'scope' => $scope, 'kind' => $this->kindOf($scope)] + ($column === null ? [] : [$column => $target]));
    }

    private function kindOf(string $scope): string
    {
        return $scope === WorkforceHold::EVERYTHING ? WorkforceHold::STOP : WorkforceHold::PAUSE;
    }

    /** What stands over everything is on the trail of each office, as every other act in it. */
    private function onTheTrail(string $act, WorkforceHold $hold, ?WorkforceOffice $office, User $by): void
    {
        foreach ($office !== null ? [$office] : WorkforceOffice::query()->whateverTheOffice()->with('members')->where('state', '<>', WorkforceOffice::OFF)->orderBy('id')->get() as $one) {
            $this->trail->write($act, $one, $hold, $by, ['scope' => $hold->scope, 'kind' => $hold->kind, 'about' => $hold->target()]);
        }
    }

    /** @param  list<string>  $permissions */
    private function holdsOne(User $by, array $permissions, ?WorkforceOffice $office): bool
    {
        return $office !== null && array_any($permissions, static fn (string $one): bool => OfficesInReach::holdsFor($by, $one, $office));
    }

    /** @param  list<string>  $permissions */
    private function holdsItInEveryOffice(User $by, array $permissions): bool
    {
        $all = WorkforceOffice::query()->whateverTheOffice()->with('members')->where('state', '<>', WorkforceOffice::OFF)->get();

        return $all->isNotEmpty() && $all->every(fn (WorkforceOffice $one): bool => in_array(OfficesInReach::whyNot($by, (int) $one->id), [null, OfficesInReach::OFF], true) && $this->holdsOne($by, $permissions, $one));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Tower;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Costs\InDollars;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Domain\Workforce\Governance\ApprovalCenter;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Recovery\StuckWork;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What is counted of an office at this moment. Every count is the number of the rows of one query, and the list
 * behind it is that query and no other, so that a number and what it opens can never tell two stories. What a reader
 * may not read is in neither. Called inside the office, as its reader.
 */
final readonly class Tower
{
    public const EMPLOYEES = 'employees';

    public const WORK = 'work';

    public const APPROVALS = 'approvals';

    public const SCHEDULES = 'schedules';

    /** What another piece counts. @var list<string> */
    public const OF_OTHERS = ['projects', 'quality'];

    private const AT_WORK = [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED];

    /** @param  iterable<TellsTheTower>  $others */
    public function __construct(private OfficeHours $hours, private ApprovalCenter $approvals, private OfficeLedger $ledger, private iterable $others) {}

    /**
     * @param  list<string>|null  $only  the keys that are asked for: nothing is asked of the others
     * @return array<string, array{group: string, query: Builder|null, list: Collection|null, by: TellsTheTower|null}> each count by its key
     */
    public function counts(WorkforceOffice $office, User $reader, ?array $only = null): array
    {
        $isAsked = static fn (string $key): bool => $only === null || in_array($key, $only, true);
        $orders = static fn (): Builder => WorkforceOrder::query()->where('workforce_orders.office_id', $office->id);
        $open = static fn (): Builder => $orders()->whereNotIn('stage', Stage::settled());
        $in = static fn (Stage ...$some): Builder => $orders()->whereIn('stage', array_column($some, 'value'));
        $staff = static fn (string ...$states): Builder => WorkforceDeployment::query()->where('office_id', $office->id)->whereIn('state', $states);
        $busy = static fn ($some) => $some->selectRaw('1')->from('workforce_orders as busy')->whereColumn('busy.deployment_id', 'workforce_deployments.id')->whereIn('busy.stage', [Stage::Running->value, Stage::Stopping->value]);
        $today = CarbonImmutable::now($this->hours->of($office)['zone'])->startOfDay();
        $schedules = static fn (): Builder => WorkforceSchedule::query()->where('office_id', $office->id);

        $counts = [
            self::EMPLOYEES => [
                'at_work' => $staff(...self::AT_WORK), 'busy' => $staff(...self::AT_WORK)->whereExists($busy), 'free' => $staff(...self::AT_WORK)->whereNotExists($busy), 'suspended' => $staff(WorkforceDeployment::SUSPENDED),
                'being_prepared' => $staff(WorkforceDeployment::DRAFT, WorkforceDeployment::TESTING, WorkforceDeployment::IN_REVIEW, WorkforceDeployment::APPROVED),
            ],
            self::WORK => [
                'open' => $open(), 'running' => $in(Stage::Running, Stage::Stopping), 'queued' => $in(Stage::Queued, Stage::RetryScheduled), 'waiting' => $in(Stage::Requested, Stage::Draft, Stage::Planned, Stage::Waiting, Stage::Reopened, Stage::Paused),
                'needs_answer' => $in(Stage::NeedsAnswer), 'needs_approval' => $in(Stage::NeedsApproval), 'in_review' => $in(Stage::InReview), 'stuck' => StuckWork::of($office), 'late' => OrderList::overdue($orders()),
                // Not late yet, and it will be unless somebody does something: due within a day and not begun.
                'at_risk' => $open()->where('due_at', '>', now()->utc())->where('due_at', '<=', now()->addDay()->utc())->whereNotIn('stage', [Stage::Running->value, Stage::InReview->value]),
                'critical' => $open()->where('priority', 'urgent'), 'high' => $open()->where('priority', 'high'),
                'done_today' => EndOfDay::finished($office, $today, $today->addDay()),
                'done_with_a_result' => EndOfDay::finished($office, $today, $today->addDay())->whereExists(static fn ($some) => $some->selectRaw('1')->from('workforce_deliverables as made')->whereColumn('made.order_id', 'workforce_orders.id')->where('made.state', WorkforceDeliverable::PASSED)),
                'failed_today' => EndOfDay::failed($office, $today, $today->addDay()),
            ],
            self::SCHEDULES => [
                'today' => $schedules()->inForce()->paused(false)->where('next_at', '<', $today->addDay()->utc()), 'missed' => $schedules()->inForce()->where('missed_in_a_row', '>', 0),
                // Its time came and nothing began, whether the clock looked or not.
                'due_and_waiting' => $schedules()->inForce()->paused(false)->where('next_at', '<', self::longSince()->utc()),
                'paused' => $schedules()->inForce()->paused(), 'proposed' => $schedules()->where('state', WorkforceSchedule::PROPOSED), 'stopped' => $schedules()->where('state', WorkforceSchedule::STOPPED),
            ],
        ];
        $all = [];

        foreach ($counts as $group => $some) {
            foreach ($some as $key => $query) {
                $isAsked($group.'.'.$key) && $all[$group.'.'.$key] = ['group' => $group, 'query' => $query, 'list' => null, 'by' => null];
            }
        }

        // Who may answer which is not a matter of one query: the list is made, and the number is its length.
        $isAsked(self::APPROVALS.'.for_you') && $all[self::APPROVALS.'.for_you'] = ['group' => self::APPROVALS, 'query' => null, 'list' => new Collection($this->approvals->waitingFor($reader, $office, true)), 'by' => null];

        foreach ($this->others as $one) {
            if ($only !== null && ! array_any($only, static fn (string $key): bool => str_starts_with($key, $one->group().'.'))) {
                continue;
            }

            foreach ($one->counts($office, $reader) as $key => $query) {
                $isAsked($one->group().'.'.$key) && $all[$one->group().'.'.$key] = ['group' => $one->group(), 'query' => $query, 'list' => null, 'by' => $one];
            }
        }

        return $all;
    }

    /**
     * How many each is, by group and key. They are asked in one question, and each part of it is the query of the list
     * behind that number. Called where {@see counts()} was.
     *
     * @param  array<string, array{group: string, query: Builder|null, list: Collection|null, by: TellsTheTower|null}>  $counts
     * @return array<string, array<string, int>>
     */
    public static function numbers(array $counts): array
    {
        $queries = array_filter(array_map(static fn (array $one): ?Builder => $one['query'], $counts));
        $ask = DB::query();

        foreach (array_keys($queries) as $n => $key) {
            $ask->selectSub(DB::query()->fromSub($queries[$key]->toBase(), 'counted')->selectRaw('count(*)'), 'n'.$n);
        }

        $found = $queries === [] ? [] : array_combine(array_keys($queries), array_values((array) $ask->first()));
        $numbers = [];

        foreach ($counts as $key => $one) {
            [$group, $name] = explode('.', $key, 2);
            $numbers[$group][$name] = (int) ($found[$key] ?? $one['list']->count());
        }

        return $numbers;
    }

    /** A schedule whose time was before this has not begun at its time. */
    public static function longSince(): CarbonImmutable
    {
        return now()->toImmutable()->subMinutes((int) config('premier.workforce.schedules.grace_minutes'));
    }

    /** @return list<string> the groups nobody counts yet */
    public function notCountedYet(): array
    {
        $there = [];

        foreach ($this->others as $one) {
            $there[] = $one->group();
        }

        return array_values(array_diff(self::OF_OTHERS, $there));
    }

    /** What today has cost, for whoever may see it. @return array{day: string, currency: string, actual: string, estimated: string, held: string, total: string, unmeasured: int}|null */
    public function costToday(WorkforceOffice $office, User $reader): ?array
    {
        if (! OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_VIEW_COSTS, $office)) {
            return null;
        }

        $today = CarbonImmutable::now($this->hours->of($office)['zone'])->startOfDay();
        $sum = $this->ledger->sum($this->ledger->rows($office, between: [$today, $today->addDay()]));

        return ['day' => $today->toDateString(), 'currency' => InDollars::CURRENCY, 'actual' => $sum['actual'], 'estimated' => $sum['estimated'], 'held' => $sum['held'], 'total' => $sum['total'], 'unmeasured' => $sum['unmeasured']];
    }

    /** @param  Collection<int, mixed>  $records */
    public static function kindOf(Collection $records): string
    {
        return match (true) {
            $records->first() instanceof WorkforceOrder => 'orders', $records->first() instanceof WorkforceDeployment => 'employees', $records->first() instanceof WorkforceSchedule => 'schedules', $records->first() instanceof Approval => 'approvals',
            default => 'others',
        };
    }
}

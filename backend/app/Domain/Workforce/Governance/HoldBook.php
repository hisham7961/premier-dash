<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Jobs\Workforce\TakeUpAgain;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one writer of holds. An office and an employee have a state of their own, changed by the desks that keep
 * them: those write here in the same transaction, so that a stop is one thing wherever it was pressed. What is asked
 * for and what has really come to rest are two moments, and the second is put down when nothing runs any more.
 */
final readonly class HoldBook
{
    public function __construct(private OfficeEvents $events) {}

    /** What was put to rest. Put to rest again, or harder, it is another hold and the one before ends with it. */
    public function begins(?WorkforceOffice $office, string $scope, ?int $target, string $why, ?User $by, string $kind = WorkforceHold::PAUSE): WorkforceHold
    {
        self::holdTheWorkUnder($office);
        $before = $this->standing($office, $scope, $target);

        if ($before !== null && $before->kind === $kind) {
            return $before;
        }

        $this->ends($office, $scope, $target, $by, null);
        $column = WorkforceHold::NAMED_BY[$scope] ?? null;
        $hold = new WorkforceHold(['office_id' => $office?->id, 'scope' => $scope, 'kind' => $kind, 'why' => trim($why) === '' ? '-' : $why, 'asked_by' => $by?->id, 'asked_at' => now()] + ($column === null ? [] : [$column => $target]));
        $hold->ran = $this->running($hold)->pluck('id')->map(intval(...))->all();
        $hold->confirmed_at = $hold->ran === [] ? now() : null;
        $hold->save();
        $this->tell(EventType::HoldPlaced, $hold, $office, $by);

        return $hold;
    }

    /**
     * Whoever begins work asks for the holds with the work of its office held. Held here as well, it has either begun
     * and is counted as running, or finds the hold. Taken before any row, by whoever locks one on the way here.
     */
    public static function holdTheWorkUnder(?WorkforceOffice $office): void
    {
        foreach ($office !== null ? [(int) $office->id] : WorkforceOffice::query()->whateverTheOffice()->orderBy('id')->pluck('id') as $one) {
            OrderBoard::holdTheWorkOf((int) $one);
        }
    }

    public function ends(?WorkforceOffice $office, string $scope, ?int $target, ?User $by, ?string $why): ?WorkforceHold
    {
        $hold = $this->standing($office, $scope, $target);

        if ($hold !== null) {
            $hold->fill(['lifted_at' => now(), 'lifted_by' => $by?->id, 'lifted_why' => trim((string) $why) === '' ? null : $why])->save();
            $this->tell(EventType::HoldLifted, $hold, $office, $by);
            TakeUpAgain::dispatch($office === null ? null : (int) $office->id);
        }

        return $hold;
    }

    public function standing(?WorkforceOffice $office, string $scope, ?int $target): ?WorkforceHold
    {
        $column = WorkforceHold::NAMED_BY[$scope] ?? null;

        return WorkforceHold::query()->whateverTheOffice()->standing()->where('scope', $scope)->where('office_id', $office?->id)
            ->when($column !== null, static fn (Builder $holds): Builder => $holds->where($column, $target))->lockForUpdate()->first();
    }

    /**
     * How much still runs under each of these, asked in one question however many stand.
     *
     * @param  iterable<WorkforceHold>  $holds
     * @param  list<int>  $offices
     * @return array<int, int> by the number of the hold
     */
    public function stillRunning(iterable $holds, array $offices): array
    {
        $all = null;

        foreach ($holds as $one) {
            $of = $this->running($one)->whereIn('office_id', $offices)->toBase()->selectRaw('?::bigint as hold, count(*) as n', [(int) $one->id]);
            $all = $all === null ? $of : $all->unionAll($of);
        }

        return $all === null ? [] : $all->pluck('n', 'hold')->map(intval(...))->all();
    }

    /**
     * The work under a hold that has not come to rest yet, whatever its reader holds: it is counted and asked to end,
     * and never shown.
     *
     * @return Builder<WorkforceOrder>
     */
    public function running(WorkforceHold $hold): Builder
    {
        return $this->under($hold)->whereIn('stage', [Stage::Running->value, Stage::Stopping->value]);
    }

    /**
     * How much of what ran when it was placed is of these offices.
     *
     * @param  list<int>  $offices
     */
    public function ranIn(WorkforceHold $hold, array $offices): int
    {
        return $hold->office_id !== null ? count($hold->ran) : WorkforceOrder::query()->whateverTheOffice()->whateverItNeeds()->whereKey($hold->ran)->whereIn('office_id', $offices)->count();
    }

    /**
     * All work a hold stands over, whatever its stage. Money alone holds no work.
     *
     * @return Builder<WorkforceOrder>
     */
    public function under(WorkforceHold $hold): Builder
    {
        $orders = WorkforceOrder::query()->whateverTheOffice()->whateverItNeeds()->when($hold->office_id !== null, static fn (Builder $here): Builder => $here->where('office_id', $hold->office_id));

        return match ($hold->scope) {
            WorkforceHold::EVERYTHING, WorkforceHold::OFFICE => $orders,
            WorkforceHold::EMPLOYEE => $orders->where('deployment_id', $hold->deployment_id),
            WorkforceHold::DEPARTMENT => $orders->whereIn('deployment_id', WorkforceDeployment::query()->whateverTheOffice()->where('office_id', $hold->office_id)
                ->whereIn('department_id', WorkChain::below((int) $hold->department_id, (int) $hold->office_id))->select('id')),
            WorkforceHold::SCHEDULE => $orders->whereIn('id', self::withItsParts((int) $hold->office_id, static fn (Builder $first): Builder => $first->where(static fn (Builder $either): Builder => $either
                ->where(['came_from' => 'schedule', 'came_from_id' => $hold->schedule_id])->orWhereIn('project_id', WorkforceProject::query()->whateverTheOffice()->where(['office_id' => $hold->office_id, 'came_from' => 'schedule', 'came_from_id' => $hold->schedule_id])->select('id'))))),
            WorkforceHold::RUN => $orders->whereIn('id', self::withItsParts((int) $hold->office_id, static fn (Builder $first): Builder => $first->whereKey($hold->order_id))),
            default => $orders->whereRaw('1 = 0'),
        };
    }

    /** Puts down when what was stopped has come to rest. @return int how many did */
    public function settle(?WorkforceOffice $office = null): int
    {
        $done = 0;

        foreach (WorkforceHold::query()->whateverTheOffice()->standing()->whereNull('confirmed_at')->when($office !== null, static fn (Builder $holds): Builder => $holds->where(static fn (Builder $any): Builder => $any->whereNull('office_id')->orWhere('office_id', $office->id)))->orderBy('id')->get() as $hold) {
            if ($this->running($hold)->doesntExist()) {
                $done += WorkforceHold::query()->whateverTheOffice()->whereKey($hold->id)->whereNull('confirmed_at')->update(['confirmed_at' => now(), 'updated_at' => now()]);
            }
        }

        return $done;
    }

    /**
     * @param  callable(Builder<WorkforceOrder>): Builder<WorkforceOrder>  $first
     * @return list<int>
     */
    private static function withItsParts(int $office, callable $first): array
    {
        $found = $next = $first(WorkforceOrder::query()->whateverTheOffice()->whateverItNeeds()->where('office_id', $office))->pluck('id')->map(intval(...))->all();

        while ($next !== []) {
            $next = array_values(array_diff(WorkforceOrder::query()->whateverTheOffice()->whateverItNeeds()->where('office_id', $office)->whereIn('parent_id', $next)->pluck('id')->map(intval(...))->all(), $found));
            $found = [...$found, ...$next];
        }

        return $found;
    }

    /**
     * An employee has an event of its own for its state, and one thing is told once.
     *
     * What stands over everything is told in every office that is on, without who did it and why: it is nobody's of them.
     */
    private function tell(EventType $type, WorkforceHold $hold, ?WorkforceOffice $office, ?User $by): void
    {
        if ($hold->scope === WorkforceHold::EMPLOYEE) {
            return;
        }

        $offices = $office !== null ? [$office] : WorkforceOffice::query()->whateverTheOffice()->where('state', '<>', WorkforceOffice::OFF)->orderBy('id')->get()->all();

        foreach ($offices as $one) {
            $this->events->tell($one, new OfficeEvent($type, $by === null || $office === null ? Actor::platform() : Actor::person($by),
                deployment: $hold->deployment_id, order: $hold->order_id, department: $hold->department_id, facts: ['hold' => (int) $hold->id, 'scope' => $hold->scope]));
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Contracts\Ledger;
use App\Domain\Workforce\Costs\Bill;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderWork;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Who;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What one employee does, what holds it up, what came out lately and what it cost, out of its records and as one reader may be told. */
final readonly class WhatItDoes
{
    public const HELD_UP = [Stage::Waiting, Stage::NeedsAnswer, Stage::NeedsApproval, Stage::Blocked, Stage::Failed, Stage::Paused, Stage::RetryScheduled];

    public function __construct(private Ledger $ledger) {}

    /** @return list<array<string, mixed>> what it works on or has to begin with */
    public function doing(WorkforceDeployment $employee, User $reader, int $most = 5): array
    {
        return self::lines(self::atWork($this->of($employee, $reader))->limit($most)->get(), $reader);
    }

    /**
     * @param  Builder<WorkforceOrder>  $of  its work
     * @return Builder<WorkforceOrder> what it works on or has to begin with, what runs first
     */
    public static function atWork(Builder $of): Builder
    {
        return $of->whereIn('stage', [Stage::Running->value, Stage::Stopping->value, Stage::Queued->value, Stage::InReview->value])->orderByRaw("case when stage in ('running', 'stopping') then 0 else 1 end")->orderByDesc('id');
    }

    /** @return list<array<string, mixed>> what does not go on, and why */
    public function heldUp(WorkforceDeployment $employee, User $reader, int $most = 5): array
    {
        return self::lines(self::stuck($this->of($employee, $reader))->limit($most)->get(), $reader);
    }

    /**
     * @param  Builder<WorkforceOrder>  $of  its work
     * @return Builder<WorkforceOrder>
     */
    public static function stuck(Builder $of): Builder
    {
        return $of->whereIn('stage', array_column(self::HELD_UP, 'value'))->orderByDesc('id');
    }

    /** @return list<array<string, mixed>> what came out last, with the result that counts */
    public function done(WorkforceDeployment $employee, User $reader, int $most = 5): array
    {
        return self::withWhatCameOut(self::finished($this->of($employee, $reader))->limit($most)->get(), $reader);
    }

    /**
     * What was done last comes first. Whoever closes finished work later does not make it new.
     *
     * @param  Builder<WorkforceOrder>  $of  its work
     * @return Builder<WorkforceOrder>
     */
    public static function finished(Builder $of): Builder
    {
        return $of->whereIn('stage', [Stage::Completed->value, Stage::Closed->value])->orderByDesc(Task::query()->withoutGlobalScopes()->whereColumn('tasks.id', 'workforce_orders.task_id')->select('completed_at'))->orderByDesc('workforce_orders.id');
    }

    /**
     * @param  Collection<int, WorkforceOrder>  $orders
     * @return list<array<string, mixed>>
     */
    public static function withWhatCameOut(Collection $orders, User $reader): array
    {
        $came = WhatCameOut::of($orders->modelKeys(), $reader);

        return array_map(static fn (array $one): array => $one + ['came_out' => $came[$one['id']] ?? null], self::lines($orders, $reader));
    }

    /** What it cost so far, for whoever may see costs; null for everybody else. */
    public function cost(WorkforceDeployment $employee, WorkforceOffice $office, User $reader): ?Bill
    {
        return OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_VIEW_COSTS, $office) ? $this->ledger->of($office, 'deployment', (int) $employee->id) : null;
    }

    /**
     * @param  Collection<int, WorkforceOrder>  $orders  with their task
     * @return list<array{id: int, title: string, stage: string, stage_said: array{en: string, ar: string}, why: array{en: string, ar: string}|null, due_on: string|null, to: string}>
     */
    public static function lines(Collection $orders, User $reader): array
    {
        return $orders->map(static function (WorkforceOrder $one) use ($reader): array {
            $isClosed = $one->task !== null && $one->task->kind !== OrderWork::KIND && WorkIsAbout::to($reader)->isClosed($one->task);
            $why = $one->stage_reason === null ? null : WhyItStands::said($one->stage_reason, 'en');

            return [
                'id' => (int) $one->id, 'title' => $isClosed ? '#'.$one->id : (string) $one->task?->title, 'stage' => $one->stage->value,
                'stage_said' => ['en' => (string) __('workforce_base.words.stage.'.$one->stage->value, locale: 'en'), 'ar' => (string) __('workforce_base.words.stage.'.$one->stage->value, locale: 'ar')],
                'why' => $why === null ? null : ['en' => $why, 'ar' => (string) WhyItStands::said((string) $one->stage_reason, 'ar')], 'due_on' => $one->due_on?->toDateString(), 'to' => Who::pageOfOrder($one),
            ];
        })->values()->all();
    }

    /**
     * Whether there is work of one sort that is not open to the reader: it asks for more than they hold, or a meeting
     * they may not open gave it. That it is there is said, and nothing of what it is.
     *
     * @param  Closure(Builder<WorkforceOrder>): Builder<WorkforceOrder>  $sort  {@see self::atWork()} and those beside it
     */
    public function hasMore(WorkforceDeployment $employee, User $reader, Closure $sort): bool
    {
        $every = WorkforceOrder::query()->whateverItNeeds()->where('office_id', $employee->office_id)->where('deployment_id', $employee->id);

        return $sort($every)->whereNotIn('workforce_orders.id', $this->of($employee, $reader)->select('workforce_orders.id'))->exists();
    }

    /** @return Builder<WorkforceOrder> all of its work this reader may be told of */
    public function of(WorkforceDeployment $employee, User $reader): Builder
    {
        return WorkforceOrder::query()->seenBy($reader)->where('office_id', $employee->office_id)->where('deployment_id', $employee->id)->with(['task' => static fn ($task) => $task->withoutGlobalScopes()]);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Workforce\Orders\Stage;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * How much lies before an office and who has a hand free: counted from its orders and employees as they are. Urgent
 * work and what is due soonest comes first. It moves nothing and asks no model.
 */
final readonly class Load
{
    public function __construct(private Named $named) {}

    private const WAITS = [Stage::Queued, Stage::Waiting, Stage::RetryScheduled];

    /** @return array<string, mixed> */
    public function of(WorkforceOffice $office): array
    {
        $open = WorkforceOrder::query()->where('office_id', $office->id)->whereNotIn('stage', [Stage::Completed->value, Stage::Closed->value, Stage::Cancelled->value]);
        $stages = (clone $open)->toBase()->selectRaw('stage, count(*) as orders')->groupBy('stage')->orderBy('stage')->pluck('orders', 'stage')->map(static fn (mixed $orders): int => (int) $orders);
        $waits = (clone $open)->whereIn('stage', array_column(self::WAITS, 'value'));

        return [
            'open' => $stages->sum(), 'by_stage' => $stages->all(),
            'waiting' => (clone $waits)->count(), 'waiting_since' => ($oldest = (clone $waits)->min('stage_at')) === null ? null : now()->parse($oldest)->toIso8601String(),
            'overdue' => (clone $open)->whereNotNull('due_at')->where('due_at', '<', now())->count(),
            'employees' => $this->employees($office),
            'next' => $this->orders($waits, 10),
            'waits_for_a_budget' => $this->waitsForABudget($office), 'waits_for_a_budget_in_all' => $this->howManyWaitForABudget($office),
        ];
    }

    /** @return list<array<string, mixed>> what stopped because a limit left no room, or nobody had set one */
    public function waitsForABudget(WorkforceOffice $office, int $atMost = 50): array
    {
        return $this->orders(self::withoutMoney($office), $atMost);
    }

    /** All of them, however many the list shows. */
    public function howManyWaitForABudget(WorkforceOffice $office): int
    {
        return self::withoutMoney($office)->count();
    }

    /** @return Builder<WorkforceOrder> */
    private static function withoutMoney(WorkforceOffice $office): Builder
    {
        return WorkforceOrder::query()->where('office_id', $office->id)->whereIn('stage_reason', WhyNot::ALL)
            ->whereNotIn('stage', [Stage::Completed->value, Stage::Closed->value, Stage::Cancelled->value]);
    }

    /** @return list<array<string, mixed>> */
    private function employees(WorkforceOffice $office): array
    {
        $at = WorkforceDeployment::query()->where('office_id', $office->id)->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->orderBy('id')->get();
        $counts = WorkforceOrder::query()->where('office_id', $office->id)->whereIn('deployment_id', $at->modelKeys())->whereIn('stage', ['running', 'stopping', 'queued', 'waiting', 'retry_scheduled'])->toBase()
            ->selectRaw("deployment_id, count(*) filter (where stage in ('running', 'stopping')) as running, count(*) filter (where stage in ('queued', 'waiting', 'retry_scheduled')) as waiting")->groupBy('deployment_id')->get()->keyBy('deployment_id');
        $skills = WorkforceDeploymentVersion::query()->where('office_id', $office->id)->whereKey($at->pluck('version_id')->filter()->all())->get()
            ->mapWithKeys(static fn (WorkforceDeploymentVersion $one): array => [(int) $one->deployment_id => array_values(array_filter(array_column($one->terms['skills'] ?? [], 'key'), is_string(...)))]);

        return $at->map(static function (WorkforceDeployment $one) use ($counts, $skills): array {
            $running = (int) ($counts->get($one->id)->running ?? 0);

            return ['deployment' => (int) $one->id, 'state' => $one->state, 'at_once' => $one->at_once, 'running' => $running, 'waiting' => (int) ($counts->get($one->id)->waiting ?? 0),
                'free' => max(0, $one->at_once - $running), 'skills' => $skills->get((int) $one->id, [])];
        })->all();
    }

    /**
     * @param  Builder<WorkforceOrder>  $orders
     * @return list<array<string, mixed>>
     */
    private function orders(Builder $orders, int $atMost): array
    {
        /** @var Collection<int, WorkforceOrder> $rows */
        $rows = (clone $orders)->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->orderByRaw('due_at nulls last')->orderBy('id')->limit($atMost)
            ->with(['task' => static fn (Relation $task): Relation => $task->withoutGlobalScopes(), 'task.assignee:id,name'])->get();
        $titles = $this->named->all('order', $rows->modelKeys());
        $names = $this->named->all('deployment', $rows->pluck('deployment_id')->filter()->unique()->map(intval(...))->values()->all());

        return $rows->map(static fn (WorkforceOrder $one): array => [
            'order' => (int) $one->id, 'title' => $titles[$one->id]['en'] ?? null, 'deployment' => $one->deployment_id === null ? null : (int) $one->deployment_id,
            'employee' => $names[$one->deployment_id]['en'] ?? null, 'employee_ar' => $names[$one->deployment_id]['ar'] ?? null,
            // A colleague may have it as well, and then it is not nobody's.
            'person' => $one->deployment_id === null ? $one->task?->assignee?->name : null, 'priority' => $one->priority,
            'stage' => $one->stage instanceof Stage ? $one->stage->value : (string) $one->stage, 'why' => $why = in_array($one->stage_reason, WhyNot::ALL, true) ? $one->stage_reason : null,
            'said' => $why === null ? null : WhyNot::says($why),
            // The day it is due on is a day of its office. `due_at` is the moment that day is over.
            'due_on' => $one->due_on?->toDateString(), 'is_overdue' => $one->due_at !== null && $one->due_at->isPast(),
            'due_at' => $one->due_at?->toIso8601String(), 'since' => $one->stage_at?->toIso8601String(),
        ])->values()->all();
    }
}

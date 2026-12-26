<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Work\MadeRecords;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSkillUse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Which employees stand behind something of an older center: a specialist of the assistant, an officer, a task, or a
 * record one of them opened or works on. Asked inside the offices that are open to its reader, so an employee of another office is not there; and
 * only of a task or a record its reader may open, so that one kept from them is as one that does not exist.
 */
final class WhoWorksOn
{
    public const KINDS = ['specialist', 'officer', 'task', 'decision', 'plan', 'opportunity', 'study', 'law_search'];

    /** The records of the older centers, by the name an employee that opened one keeps it under. */
    private const RECORDS = ['decision' => 'strategy_decision', 'plan' => 'strategy_plan', 'opportunity' => 'strategy_opportunity', 'study' => 'strategy_research_run', 'law_search' => 'legal_source_search'];

    /** So many tasks of one list are asked about at once. */
    public const MOST_TASKS = 100;

    private const MOST = 12;

    /** @return Collection<int, WorkforceDeployment> */
    public static function find(string $kind, string $which, ?int $company, User $reader): Collection
    {
        $open = WorkIsAbout::to($reader);

        if (isset(self::RECORDS[$kind]) && ! MadeRecords::opens(self::record($kind, $which), $reader)) {
            return new Collection;
        }

        $found = WorkforceDeployment::query()->seenBy($reader)->with(['employee', 'department', 'office.members', 'office.legalEntity'])->where('state', '<>', WorkforceDeployment::RETIRED)
            ->when($company !== null, static fn (Builder $any): Builder => $any->whereIn('office_id', WorkforceOffice::query()->where(static fn (Builder $one): Builder => $one->where('legal_entity_id', $company)->orWhereHas('members', static fn (Builder $of): Builder => $of->where('legal_entity_id', $company)))->select('id')));

        $asked = match ($kind) {
            'specialist', 'officer' => $found->whereHas('employee', static fn (Builder $one): Builder => $one->where($kind, $which)),
            'task' => $found->whereIn('id', self::orders()->whereIn('task_id', $open->among(Task::query()->withoutGlobalScopes()->whereKey((int) $which))->select('tasks.id'))->select('deployment_id')),
            // Whoever wrote it, and whoever has work that is about it.
            default => $found->where(static fn (Builder $any): Builder => $any
                ->whereIn('id', self::uses($kind, $which)->select('deployment_id'))
                ->orWhereIn('id', self::orders()->whereIn('task_id', self::tasksAbout($kind, $which))->select('deployment_id'))),
        };

        return $asked->orderBy('id')->limit(self::MOST)->get();
    }

    /**
     * The latest work of each of them on it that the reader may see, by the number of the employee. Of a specialist or
     * an officer there is none: they are not one piece of work.
     *
     * @param  Collection<int, WorkforceDeployment>  $found
     * @return Collection<int, WorkforceOrder>
     */
    public static function workOf(string $kind, string $which, Collection $found): Collection
    {
        if ($found->isEmpty() || in_array($kind, ['specialist', 'officer'], true)) {
            return new Collection;
        }

        return self::orders()->with(['task' => static fn ($task) => $task->withoutGlobalScopes(), ...OrderList::WITH])->whereIn('deployment_id', $found->modelKeys())
            ->where(static fn (Builder $any): Builder => $kind === 'task' ? $any->where('task_id', (int) $which)
                : $any->whereIn('id', self::uses($kind, $which)->whereNotNull('order_id')->select('order_id'))->orWhereIn('task_id', self::tasksAbout($kind, $which)))
            ->orderBy('id')->get()->keyBy('deployment_id');
    }

    /**
     * Which employee has a task of an older center in hand, for a whole list of them. Only what the reader may open and see.
     *
     * @param  list<int>  $tasks
     * @return Collection<int, WorkforceOrder> the latest work on each
     */
    public static function behind(array $tasks, User $reader): Collection
    {
        return self::orders()->with(['task' => static fn ($task) => $task->withoutGlobalScopes(), ...OrderList::WITH])
            ->whereIn('task_id', WorkIsAbout::to($reader)->among(Task::query()->withoutGlobalScopes()->whereKey($tasks))->select('tasks.id'))
            ->whereIn('deployment_id', WorkforceDeployment::query()->seenBy($reader)->select('id'))->orderBy('id')->get()->keyBy('task_id')->values();
    }

    private static function record(string $kind, string $which): ?Model
    {
        return MadeRecords::KINDS[self::RECORDS[$kind]]::query()->withoutGlobalScopes()->find((int) $which);
    }

    /** @return Builder<WorkforceSkillUse> */
    private static function uses(string $kind, string $which): Builder
    {
        return WorkforceSkillUse::query()->whereNotNull('deployment_id')->whereJsonContains('made', [['kind' => self::RECORDS[$kind], 'id' => (int) $which]]);
    }

    /** @return Builder<Task> */
    private static function tasksAbout(string $kind, string $which): Builder
    {
        return Task::query()->withoutGlobalScopes()->where('subject_type', (new (MadeRecords::KINDS[self::RECORDS[$kind]]))->getMorphClass())->where('subject_id', (int) $which)->select('id');
    }

    /** @return Builder<WorkforceOrder> work of an employee that the reader may see */
    private static function orders(): Builder
    {
        return WorkforceOrder::query()->whereNotNull('deployment_id');
    }
}

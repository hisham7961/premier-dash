<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Models\StrategyDecision;
use App\Models\Task;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSkillUse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which employees stand behind something of an older center: a specialist of the assistant, an officer, a task or a
 * decision. Asked inside the offices that are open to its reader, so an employee of another office is not there.
 */
final class WhoWorksOn
{
    public const KINDS = ['specialist', 'officer', 'task', 'decision'];

    private const MOST = 12;

    /** @return Collection<int, WorkforceDeployment> */
    public static function find(string $kind, string $which, ?int $company): Collection
    {
        $found = WorkforceDeployment::query()->with(['employee', 'department', 'office.members'])->where('state', '<>', WorkforceDeployment::RETIRED)
            ->when($company !== null, static fn (Builder $any): Builder => $any->whereIn('office_id', WorkforceOffice::query()->where(static fn (Builder $one): Builder => $one->where('legal_entity_id', $company)->orWhereHas('members', static fn (Builder $of): Builder => $of->where('legal_entity_id', $company)))->select('id')));

        $asked = match ($kind) {
            'specialist', 'officer' => $found->whereHas('employee', static fn (Builder $one): Builder => $one->where($kind, $which)),
            'task' => $found->whereIn('id', Task::query()->withoutGlobalScopes()->whereKey((int) $which)->whereNotNull('assigned_deployment_id')->select('assigned_deployment_id')),
            // Whoever wrote it, and whoever has work that is about it.
            default => $found->where(static fn (Builder $any): Builder => $any
                ->whereIn('id', WorkforceSkillUse::query()->whereNotNull('deployment_id')->whereJsonContains('made', [['kind' => 'strategy_decision', 'id' => (int) $which]])->select('deployment_id'))
                ->orWhereIn('id', WorkforceOrder::query()->whereNotNull('deployment_id')->whereIn('task_id', Task::query()->withoutGlobalScopes()->where('subject_type', (new StrategyDecision)->getMorphClass())->where('subject_id', (int) $which)->select('id'))->select('deployment_id'))),
        };

        return $asked->orderBy('id')->limit(self::MOST)->get();
    }
}

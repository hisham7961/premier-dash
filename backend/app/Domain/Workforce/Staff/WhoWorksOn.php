<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Models\StrategyDecision;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSkillUse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which employees stand behind something of an older center: a specialist of the assistant, an officer, a task or a
 * decision. Asked inside the offices that are open to its reader, so an employee of another office is not there; and
 * only of a task or a decision its reader may open, so that one kept from them is as one that does not exist.
 */
final class WhoWorksOn
{
    public const KINDS = ['specialist', 'officer', 'task', 'decision'];

    private const MOST = 12;

    /** @return Collection<int, WorkforceDeployment> */
    public static function find(string $kind, string $which, ?int $company, User $reader): Collection
    {
        $open = WorkIsAbout::to($reader);

        if ($kind === 'decision' && ! self::opens($reader, StrategyDecision::query()->withoutGlobalScopes()->find((int) $which), $open)) {
            return new Collection;
        }

        $found = WorkforceDeployment::query()->seenBy($reader)->with(['employee', 'department', 'office.members'])->where('state', '<>', WorkforceDeployment::RETIRED)
            ->when($company !== null, static fn (Builder $any): Builder => $any->whereIn('office_id', WorkforceOffice::query()->where(static fn (Builder $one): Builder => $one->where('legal_entity_id', $company)->orWhereHas('members', static fn (Builder $of): Builder => $of->where('legal_entity_id', $company)))->select('id')));

        $asked = match ($kind) {
            'specialist', 'officer' => $found->whereHas('employee', static fn (Builder $one): Builder => $one->where($kind, $which)),
            'task' => $found->whereIn('id', self::orders()->whereIn('task_id', $open->among(Task::query()->withoutGlobalScopes()->whereKey((int) $which))->select('tasks.id'))->select('deployment_id')),
            // Whoever wrote it, and whoever has work that is about it.
            default => $found->where(static fn (Builder $any): Builder => $any
                ->whereIn('id', WorkforceSkillUse::query()->whereNotNull('deployment_id')->whereJsonContains('made', [['kind' => 'strategy_decision', 'id' => (int) $which]])->select('deployment_id'))
                ->orWhereIn('id', self::orders()->whereIn('task_id', Task::query()->withoutGlobalScopes()->where('subject_type', (new StrategyDecision)->getMorphClass())->where('subject_id', (int) $which)->select('id'))->select('deployment_id'))),
        };

        return $asked->orderBy('id')->limit(self::MOST)->get();
    }

    /** Whether they could open the page of this decision: its company whole, the center it stands in, and what it names itself. */
    private static function opens(User $reader, ?StrategyDecision $decision, WorkIsAbout $open): bool
    {
        return $decision !== null
            && CompaniesInReach::whyNot($reader, (int) $decision->legal_entity_id) === null
            && CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW, (int) $decision->legal_entity_id)
            && $open->problems($decision) === [];
    }

    /** @return Builder<WorkforceOrder> work of an employee that the reader may see */
    private static function orders(): Builder
    {
        return WorkforceOrder::query()->whereNotNull('deployment_id');
    }
}

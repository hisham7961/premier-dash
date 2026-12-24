<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Memory;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\RequestsOutOfReach;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use App\Models\Scopes\ApprovalScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What was decided: by the company itself, and by a person here about something of the company's.
 *
 * A request nobody has answered is in the line under the day it was made. That it is still waiting is
 * part of the history, and the part that is easiest to lose.
 */
final readonly class DecisionsInMemory implements MemoryStore
{
    public function __construct(private RequestsOutOfReach $elsewhere) {}

    public function kind(): string
    {
        return self::DECISION;
    }

    public function events(LegalEntity $entity, User $reader, string $zone): array
    {
        // What the strategy center asked is remembered by whoever its pages are open to.
        $isOpen = in_array((int) $entity->id, CompanyAuthority::whereStrategyIsOpen($reader), true);
        $asked = static fn () => Approval::query()->withoutGlobalScope(ApprovalScope::class)->where('approvals.legal_entity_id', $entity->id)
            ->when(! $isOpen, static fn (Builder $theirs): Builder => $theirs->whereNotIn('approvals.operation', ApprovalOperation::OF_STRATEGY));

        return [
            'decision_asked' => $asked()->where('approvals.status', Approval::PENDING)
                ->selectRaw('approvals.id as id, (approvals.requested_at at time zone ?)::date as day, approvals.requested_at as moment, true as stated', [$zone]),
            'decision_made' => $asked()->where('approvals.status', '<>', Approval::PENDING)
                ->selectRaw('approvals.id as id, (coalesce(approvals.decided_at, approvals.requested_at) at time zone ?)::date as day, coalesce(approvals.decided_at, approvals.requested_at) as moment, true as stated', [$zone]),
            'company_decided' => LegalGovernanceAct::query()
                ->where('legal_governance_acts.legal_entity_id', $entity->id)
                ->where('legal_governance_acts.record_state', '<>', LegalGovernanceAct::DRAFTED)
                ->selectRaw(
                    'legal_governance_acts.id as id, '
                    ."coalesce(legal_governance_acts.decided_on, (legal_governance_acts.created_at at time zone 'UTC' at time zone ?)::date) as day, "
                    ."(legal_governance_acts.created_at at time zone 'UTC') as moment, legal_governance_acts.decided_on is not null as stated",
                    [$zone],
                ),
        ];
    }

    public function read(string $event, array $ids, LegalEntity $entity, User $reader): array
    {
        return $event === 'company_decided' ? $this->acts($ids, $entity, $reader) : $this->approvals($ids);
    }

    /**
     * Under the scope an approval is always read in, so one that is not in it here is not in it anywhere.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function approvals(array $ids): array
    {
        $rows = Approval::query()->with(['requester:id,name', 'decider:id,name'])->whereKey($ids)->get();
        $lost = $this->elsewhere->among($rows);
        $out = [];

        foreach ($rows as $row) {
            if (in_array((int) $row->id, $lost, true)) {
                continue;
            }

            $out[(int) $row->id] = MemoryEntry::of(
                title: ['en' => self::operation((string) $row->operation, 'en'), 'ar' => self::operation((string) $row->operation, 'ar')],
                state: MemoryEntry::state((string) $row->status, MemoryEntry::words('decision.'.$row->status)),
                by: ($row->decider ?? $row->requester)?->name,
                href: '/legal/approvals?request='.$row->id,
            );
        }

        return $out;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function acts(array $ids, LegalEntity $entity, User $reader): array
    {
        $parties = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $out = [];

        foreach (LegalGovernanceAct::query()->with('recorder:id,name')->whereKey($ids)->get() as $act) {
            $out[(int) $act->id] = MemoryEntry::of(
                title: ['en' => $act->title, 'ar' => $act->title_ar],
                state: $act->record_state === LegalGovernanceAct::RECORDED ? null : MemoryEntry::state((string) $act->record_state, [
                    'en' => (string) __('legal_governance.stages.'.$act->record_state, [], 'en'),
                    'ar' => (string) __('legal_governance.stages.'.$act->record_state, [], 'ar'),
                ]),
                by: $act->recorder?->name,
                href: RecordPage::of(RecordPage::about($act), (int) $entity->id),
                masked: GovernanceActKind::isSensitive((string) $act->kind) && ! $parties,
            );
        }

        return $out;
    }

    private static function operation(string $operation, string $language): string
    {
        $all = __('legal.approval_operation', [], $language);

        return is_array($all) && isset($all[$operation]) ? (string) $all[$operation] : $operation;
    }
}

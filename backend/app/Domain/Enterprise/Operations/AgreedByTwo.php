<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Approvals\ToldOnlyToSome;
use App\Models\Approval;
use App\Models\EnterpriseProcess;
use App\Models\EnterpriseTarget;
use App\Models\LegalEntity;
use App\Models\User;

/** What follows once somebody else said yes or no to how a process is meant to go or what it should come to. */
final readonly class AgreedByTwo implements DecisionRule, HearsWhenDropped, NamesWhoPrepared, ToldOnlyToSome
{
    public function __construct(private ApprovalGate $gate, private AuditLogger $audit, private Processes $processes) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $one = self::behind($request);

        return $one === null ? [] : [(int) $one->proposed_by];
    }

    /** How a process goes is told to whoever may see its records, here as on its page. */
    public function isKeptFrom(Approval $request, User $reader): bool
    {
        $one = self::behind($request);
        $company = $one === null ? null : LegalEntity::query()->withoutGlobalScopes()->find($one->legal_entity_id);
        $needs = $company === null ? [] : $this->processes->get($company, $one->process)?->needs() ?? [];

        return array_any($needs, static fn (string $right): bool => ! CompanyAuthority::holdsForEntity($reader, $right, (int) $one->legal_entity_id));
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $one = self::behind($request);

        if ($one === null || ! CompanyAuthority::holdsForEntity($by, Permissions::ENTERPRISE_IMPROVE, (int) $request->legal_entity_id) || $this->isKeptFrom($request, $by)) {
            return ['not_permitted'];
        }

        return $decision !== Approval::APPROVED || $one->state === EnterpriseProcess::PROPOSED && ApprovalDigest::matches(Agreements::asked($one), (string) $request->payload_digest) ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $one = self::behind($decided, true);

        if ($one === null || $one->state !== EnterpriseProcess::PROPOSED) {
            return;
        }

        if (! $decided->isApproved()) {
            $this->isRefused($one, $by);

            return;
        }

        $its = $one::query()->withoutGlobalScopes()->where('legal_entity_id', $one->legal_entity_id)->where('process', $one->process)->when($one instanceof EnterpriseTarget, static fn ($some) => $some->where('measure', $one->measure));
        $its->where('state', EnterpriseProcess::APPROVED)->update(['state' => EnterpriseProcess::ENDED, 'ended_at' => now('UTC'), 'ended_by' => $by->id]);
        $one->forceFill(['state' => EnterpriseProcess::APPROVED, 'approved_by' => $by->id, 'approved_at' => now()])->save();
        $this->audit->log(Agreements::word($one).'.approved', $one, [], Agreements::about($one), $by);
        $this->gate->consume(ApprovalOperation::ENTERPRISE_PROCESS_AGREE, (int) $decided->id, $by, (array) $decided->payload, Agreements::word($one).':'.$one->id);
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $one = self::behind($request, true);
        $one?->state === EnterpriseProcess::PROPOSED && $this->isRefused($one, $by);
    }

    private function isRefused(EnterpriseProcess|EnterpriseTarget $one, ?User $by): void
    {
        $one->forceFill(['state' => EnterpriseProcess::REFUSED])->save();
        $this->audit->log(Agreements::word($one).'.refused', $one, [], Agreements::about($one), $by);
    }

    private static function behind(Approval $request, bool $lock = false): EnterpriseProcess|EnterpriseTarget|null
    {
        $model = $request->subject_type === EnterpriseTarget::class ? EnterpriseTarget::query() : EnterpriseProcess::query();

        return $request->legal_entity_id === null ? null : $model->withoutGlobalScopes()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn ($its) => $its->lockForUpdate())->find($request->subject_id);
    }
}

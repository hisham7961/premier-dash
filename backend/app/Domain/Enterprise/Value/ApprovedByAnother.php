<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Models\Approval;
use App\Models\EnterpriseImprovement;
use App\Models\User;

/** What follows once somebody else said yes or no to an improvement in the approval center. The yes is to what was asked and to nothing that was written since. */
final readonly class ApprovedByAnother implements DecisionRule, HearsWhenDropped, NamesWhoPrepared
{
    public function __construct(private Improvements $improvements, private ApprovalGate $gate) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $its = self::behind($request);

        return $its === null ? [] : Hands::inTheQuestion($its);
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $its = self::behind($request);

        if ($its === null || ! CompanyAuthority::holdsForEntity($by, Permissions::ENTERPRISE_IMPROVE, (int) $request->legal_entity_id) || ! $its->mayBeReadBy($by)) {
            return ['not_permitted'];
        }

        return $decision !== Approval::APPROVED || ($its->isAsked() && ApprovalDigest::matches($this->improvements->asked($its), (string) $request->payload_digest)) ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $its = self::behind($decided, true);

        if ($its === null || ! $its->isAsked()) {
            return;
        }

        if (! $decided->isApproved()) {
            $this->improvements->isNotApproved($its, $by, 'approvals');

            return;
        }

        $this->improvements->isApproved($its, $by, 'approvals');
        $this->gate->consume(ApprovalOperation::ENTERPRISE_IMPROVEMENT_APPROVE, (int) $decided->id, $by, (array) $decided->payload, 'enterprise.improvement:'.$its->id);
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $its = self::behind($request, true);
        $its?->isAsked() && (int) $its->approval_id === (int) $request->id && $this->improvements->isNotApproved($its, $by, 'approvals');
    }

    private static function behind(Approval $request, bool $lock = false): ?EnterpriseImprovement
    {
        return $request->legal_entity_id === null ? null : EnterpriseImprovement::query()->withoutGlobalScopes()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn ($its) => $its->lockForUpdate())->find($request->subject_id);
    }
}

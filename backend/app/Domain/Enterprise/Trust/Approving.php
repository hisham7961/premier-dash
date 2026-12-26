<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Approvals\WaitingChange;
use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Fabric\Authority\SomebodySpeaks;
use App\Domain\Fabric\Contracts\AsksForApproval;
use App\Domain\Fabric\Trust\Targets;
use App\Models\Approval;
use App\Models\FabricAuthority;
use App\Models\FabricTrustTarget;
use App\Models\User;

/**
 * What a company believes, and what it expects of a source, is changed by a request in the one approval center and by the
 * yes of somebody else than who asked. It counts from the approval on and never before.
 */
final readonly class Approving implements AsksForApproval, DecisionRule, HearsWhenDropped, NamesWhoPrepared
{
    public function __construct(private ApprovalGate $gate, private AuditLogger $audit) {}

    public function ask(FabricAuthority|FabricTrustTarget $proposed, User $by, string $because): void
    {
        [$request, $problems] = $this->gate->request(
            ApprovalOperation::ENTERPRISE_AUTHORITY_APPROVE, $by, self::asked($proposed->refresh()), legalEntityId: (int) $proposed->legal_entity_id,
            subjectType: $proposed::class, subjectId: (int) $proposed->id, subjectVersion: (string) $proposed->version, note: $because,
        );
        $request === null && throw new NotSettled($problems);
        $proposed->forceFill(['approval_id' => $request->id])->save();
    }

    /** @return array<string, mixed> everything that was proposed and counts for anything */
    public static function asked(FabricAuthority|FabricTrustTarget $one): array
    {
        return $one instanceof FabricAuthority ? [
            'about' => 'authority', 'fact' => $one->fact, 'version' => $one->version, 'from' => $one->from_day->toDateString(), 'to' => $one->to_day?->toDateString(), 'is_usual' => $one->is_usual,
            'origins' => $one->voices()->get()->map(static fn ($voice): string => $voice->origin())->all(), 'because' => $one->because, 'looked_at' => $one->looked_at,
        ] : ['about' => 'target', 'version' => $one->version, 'because' => $one->because, ...Targets::expected($one)];
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $one = self::behind($request);

        return $one === null ? [] : [(int) $one->proposed_by];
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $one = self::behind($request);

        if ($one === null || ! CompanyAuthority::holdsForEntity($by, Permissions::ENTERPRISE_SET_AUTHORITY, (int) $request->legal_entity_id)) {
            return ['not_permitted'];
        }

        if ($decision !== Approval::APPROVED) {
            return [];
        }

        if ($one->state !== FabricAuthority::PROPOSED || ! ApprovalDigest::matches(self::asked($one), (string) $request->payload_digest)) {
            return [WaitingChange::MOVED_SINCE];
        }

        // A period may have been closed since it was asked, and a source given to another company.
        return $one instanceof FabricAuthority ? app(Authorities::class)->whyNot(Authorities::said($one)) : [];
    }

    public function decided(Approval $decided, User $by): void
    {
        $one = self::behind($decided, true);

        if ($one === null) {
            return;
        }

        $one->forceFill(['state' => $decided->isApproved() ? FabricAuthority::STANDS : FabricAuthority::REFUSED, 'decided_by' => $by->id, 'decided_at' => now()])->save();
        $this->audit->log(match (true) {
            $one instanceof FabricTrustTarget => $decided->isApproved() ? 'enterprise.trust_target.approved' : 'enterprise.trust_target.refused',
            default => $decided->isApproved() ? 'enterprise.authority.approved' : 'enterprise.authority.refused',
        }, $one, [], self::named($one), $by);

        if ($decided->isApproved()) {
            $this->gate->consume(ApprovalOperation::ENTERPRISE_AUTHORITY_APPROVE, (int) $decided->id, $by, (array) $decided->payload, 'enterprise_'.($one instanceof FabricAuthority ? 'authority' : 'target').':'.$one->id);
            event(new SomebodySpeaks((int) $one->legal_entity_id, $one instanceof FabricAuthority ? $one->fact : null));
        }
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $one = self::behind($request, true);

        if ($one !== null && $one->state === FabricAuthority::PROPOSED) {
            $one->forceFill(['state' => FabricAuthority::WITHDRAWN])->save();
            $this->audit->log($one instanceof FabricAuthority ? 'enterprise.authority.withdrawn' : 'enterprise.trust_target.withdrawn', $one, [], self::named($one), $by);
        }
    }

    public static function behind(Approval $request, bool $lock = false): FabricAuthority|FabricTrustTarget|null
    {
        $model = $request->subject_type === FabricTrustTarget::class ? FabricTrustTarget::query() : FabricAuthority::query();

        return $request->legal_entity_id === null ? null : $model->withoutGlobalScopes()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn ($its) => $its->lockForUpdate())->find($request->subject_id);
    }

    /** @return array<string, mixed> */
    private static function named(FabricAuthority|FabricTrustTarget $one): array
    {
        return $one instanceof FabricAuthority ? ['fact' => $one->fact, 'version' => $one->version] : ['dataset' => $one->dataset, 'version' => $one->version];
    }
}

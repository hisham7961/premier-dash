<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\ToldOnlyToSome;
use App\Models\Approval;
use App\Models\EnterpriseLeak;
use App\Models\User;

/** What follows once a second person said yes or no to letting go of money that is missing. */
final readonly class LetGoByTwo implements DecisionRule, HearsWhenDropped, ToldOnlyToSome
{
    public function __construct(private LeakDesk $desk, private ApprovalGate $gate) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    /** What is missing is an amount of both sides it stands between, and is told to whoever may read both. */
    public function isKeptFrom(Approval $request, User $reader): bool
    {
        $its = self::behind($request);

        return $its !== null && array_any(LeakKinds::needsOf($its->kind), static fn (string $one): bool => ! CompanyAuthority::holdsForEntity($reader, $one, (int) $its->legal_entity_id));
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $its = self::behind($request);

        if ($its === null || ! CompanyAuthority::holdsForEntity($by, P::ENTERPRISE_RECONCILE, (int) $its->legal_entity_id) || $this->isKeptFrom($request, $by)) {
            return ['not_permitted'];
        }

        return $decision !== Approval::APPROVED || self::isWhatWasAsked($its, $request) ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $its = self::behind($decided, true);

        if ($its === null || (int) $its->approval_id !== (int) $decided->id) {
            return;
        }

        if (! $decided->isApproved() || ! self::isWhatWasAsked($its, $decided)) {
            $its->update(['approval_id' => null]);

            return;
        }

        $this->desk->accepted($its, (string) $decided->payload['why'], $by);
        $this->gate->consume(ApprovalOperation::ENTERPRISE_LEAK_ACCEPT, (int) $decided->id, $by, (array) $decided->payload, 'enterprise.leak:'.$its->id);
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $its = self::behind($request, true);
        $its === null || (int) $its->approval_id !== (int) $request->id || $its->update(['approval_id' => null]);
    }

    private static function isWhatWasAsked(EnterpriseLeak $its, Approval $request): bool
    {
        return $its->state === EnterpriseLeak::OPEN && ApprovalDigest::matches(LeakDesk::asked($its, (string) ($request->payload['why'] ?? '')), (string) $request->payload_digest);
    }

    private static function behind(Approval $request, bool $lock = false): ?EnterpriseLeak
    {
        return $request->legal_entity_id === null ? null : EnterpriseLeak::query()->withoutGlobalScopes()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn ($its) => $its->lockForUpdate())->find($request->subject_id);
    }
}

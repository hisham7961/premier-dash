<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Approval;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Models\Approval;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The questions every approval of the center is asked, whichever piece the record belongs to: is it still
 * there, does it still say what was asked about, and is the center on for its company.
 */
final readonly class StrategyDecision implements DecisionRule, HearsWhenDropped, HoldsItsRecord, NamesWhoPrepared
{
    public function __construct(private ApprovedRecords $records, private StrategySwitch $switch) {}

    /** Nobody is named to decide one of these. The permission is the only way in. */
    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    /**
     * The gate turns down a yes from any of these. One person may prepare and approve here, so nobody is named
     * unless the business asked for two people for this kind of request.
     */
    public function preparers(Approval $request): array
    {
        if (! ApprovalOperation::needsASecondPerson((string) $request->operation)) {
            return [];
        }

        [$kind, $record] = $this->of($request);

        return $record === null ? [] : $kind->preparers($record);
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        [$kind, $record] = $this->of($request);

        // Saying no, or taking a request back, says nothing about what the record has become.
        return match (true) {
            $decision !== Approval::APPROVED => [],
            $record === null => ['unknown:record'],
            ! $this->switch->isOnFor((int) $request->legal_entity_id) => [StrategySwitch::OFF],
            ! self::isWhatWasAsked($kind, $record, $request) => ['state_moved'],
            default => $kind->objections($record, $by),
        };
    }

    public function hold(Approval $request): void
    {
        $this->of($request, lock: true);
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        [$kind, $record] = $this->of($request);

        return $act !== Approval::APPROVED || ($record !== null && self::isWhatWasAsked($kind, $record, $request)) ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        [$kind, $record] = $this->of($decided);

        if ($record !== null) {
            $kind->decided($record, $decided, $by);
        }
    }

    public function dropped(Approval $request, ?User $by): void
    {
        [$kind, $record] = $this->of($request);

        if ($record !== null && $kind instanceof HearsItIsNotAskedAnyMore) {
            $kind->notAskedAnyMore($record, $request, $by);
        }
    }

    private static function isWhatWasAsked(ApprovedRecord $kind, Model $record, Approval $request): bool
    {
        return hash_equals((string) $request->payload_digest, ApprovalDigest::of($kind->whatIsApproved($record)->payload()));
    }

    /** @return array{0: ApprovedRecord|null, 1: Model|null} a record of another company is none */
    private function of(Approval $request, bool $lock = false): array
    {
        $kind = $this->records->for((string) $request->operation);
        $record = $kind?->find($request, $lock);

        return $record !== null && (int) $record->getAttribute('legal_entity_id') === (int) $request->legal_entity_id ? [$kind, $record] : [$kind, null];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\ToldOnlyToSome;
use App\Models\Approval;
use App\Models\FabricCase;
use App\Models\FabricCaseRule;
use App\Models\FabricTie;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** What follows once a second person said yes or no to a tie, to a difference that is let stand, or to a tolerance. A yes is given to what was shown: where it moved since, there is none. */
final readonly class SaidByASecond implements DecisionRule, HearsWhenDropped, HoldsItsRecord, ToldOnlyToSome
{
    public const OPERATIONS = [ApprovalOperation::ENTERPRISE_CASE_ACCEPT, ApprovalOperation::ENTERPRISE_TIE_DECIDE, ApprovalOperation::ENTERPRISE_TOLERANCE_CHANGE];

    public function __construct(private ByHand $byHand, private ToleranceDesk $tolerances) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        return $this->isKeptFrom($request, $by) ? ['not_permitted'] : $this->changedSince($request, $by, $decision);
    }

    /** A case and a tie state the money of both of their sides, so a request about one is told to whoever may read both. */
    public function isKeptFrom(Approval $request, User $reader): bool
    {
        $about = $this->about($request);

        return ($about instanceof FabricCase || $about instanceof FabricTie) && ! MayRead::isOpenTo($reader, $about);
    }

    public function hold(Approval $request): void
    {
        OneAtATime::forAPerson((int) $request->legal_entity_id);
        $this->about($request, true);
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        return $act !== Approval::APPROVED || $this->isWhatWasAsked($request) ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $isYes = $decided->status === Approval::APPROVED;
        $about = $this->about($decided);
        $asker = $decided->requester()->withTrashed()->first() ?? $by;
        $why = (string) $decided->payload['why'];

        match (true) {
            $about instanceof FabricCase => $isYes ? $this->byHand->accepted($about, $asker, $why, $decided) : $this->byHand->notGiven($about, $by, $decided->decision_note),
            $about instanceof FabricTie => $isYes ? $this->byHand->said($about, (bool) $decided->payload['is_so'], $asker, $why, $decided) : $this->byHand->letGo($about),
            $about instanceof FabricCaseRule => $this->tolerances->decided($about, $isYes, $by, $decided),
            default => null,
        };
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $about = $this->about($request);

        match (true) {
            $about instanceof FabricTie => $this->byHand->letGo($about),
            $about instanceof FabricCaseRule => $this->tolerances->letGo($about),
            default => null,
        };
    }

    private function isWhatWasAsked(Approval $request): bool
    {
        $about = $this->about($request);
        $now = match (true) {
            $about instanceof FabricCase => in_array($about->state, FabricCase::UNSETTLED, true) ? ByHand::ofACase($about, (string) $request->payload['why']) : null,
            $about instanceof FabricTie => $about->valid_to === null ? ByHand::ofATie($about, (bool) $request->payload['is_so'], (string) $request->payload['why']) : null,
            $about instanceof FabricCaseRule => $about->state === FabricCaseRule::PROPOSED ? ToleranceDesk::whatIsAsked($about) : null,
            default => null,
        };

        return $now !== null && hash_equals((string) $request->payload_digest, ApprovalDigest::of($now));
    }

    private function about(Approval $request, bool $lock = false): ?Model
    {
        $of = match ($request->operation) {
            ApprovalOperation::ENTERPRISE_CASE_ACCEPT => FabricCase::query(), ApprovalOperation::ENTERPRISE_TIE_DECIDE => FabricTie::query(), ApprovalOperation::ENTERPRISE_TOLERANCE_CHANGE => FabricCaseRule::query(),
        };

        return $of->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn ($one) => $one->lockForUpdate())->find($request->subject_id);
    }
}

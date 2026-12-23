<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\DecisionRule;
use App\Models\Approval;
use App\Models\ConsolidationStructure;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What it means to approve, or refuse, something a group rests on.
 *
 * Registered with the shared gate, so the approvals page and the group's own page keep one rule: what
 * is approved is what was put up, and whoever prepared it is not the one who approves it. The gate asks
 * that of whoever put it up. This asks it of whoever wrote it as well, and the owner is asked like
 * anybody else.
 */
final readonly class PaperDecision implements DecisionRule
{
    public function __construct(private Papers $papers) {}

    /** Nobody is named to decide one of these. The permission is the only way in. */
    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $paper = $this->paper($request);

        if ($paper === null) {
            return ['unknown:paper'];
        }

        // Refusing says nothing about what the paper has become, so there is nothing to compare.
        if ($decision !== Approval::APPROVED) {
            return [];
        }

        if ((int) $paper->prepared_by === (int) $by->id) {
            return ['you_prepared_it'];
        }

        if ($paper->group->archived_at !== null) {
            return ['group_is_put_away'];
        }

        $kind = $this->papers->of($paper);
        $stands = $paper->isWaiting()
            && (int) $paper->approval_id === (int) $request->id
            && hash_equals((string) $request->payload_digest, ApprovalDigest::of($kind->payload($paper)));

        return $stands ? $kind->missing($paper) : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $paper = $this->paper($decided);

        // One that was changed after its request was refused elsewhere is another paper by now.
        if ($paper === null || ! $paper->isWaiting() || (int) $paper->approval_id !== (int) $decided->id) {
            return;
        }

        $paper->forceFill([
            'status' => $decided->isApproved() ? ConsolidationStructure::APPROVED : ConsolidationStructure::REFUSED,
            'decided_by' => $by->id,
            'decided_at' => $decided->decided_at ?? now(),
            'digest' => $decided->payload_digest,
        ])->save();
    }

    private function paper(Approval $request): ?Model
    {
        $kind = $this->papers->for((string) $request->operation);

        return $kind !== null && $request->subject_type === $kind->model() && $request->subject_id !== null
            ? $kind->model()::query()->find((int) $request->subject_id)
            : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Models\Approval;
use App\Models\LegalCorrespondence;
use App\Models\User;

/**
 * What it means to approve, or refuse, a letter going to an authority.
 *
 * Registered with the shared gate, so the approvals page and the letter's own page keep one rule: a
 * letter that has changed since it was put up cannot be approved, and one that is approved is an
 * approved letter from that moment.
 */
final class SendDecision implements DecisionRule
{
    public function __construct(
        private readonly CorrespondenceThread $letters,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** Nobody is named on a letter to approve it. The operation's own permission is the only way in. */
    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $letter = $this->letter($request);

        if ($letter === null) {
            return ['unknown:correspondence'];
        }

        if ($this->letters->withheldAmong([$request]) !== []) {
            return ['not_permitted'];
        }

        // Refusing says nothing about what the letter has become, so there is nothing to compare.
        if ($decision !== Approval::APPROVED) {
            return [];
        }

        $stands = in_array((string) $letter->state, [CorrespondenceVocabulary::INTERNAL_DRAFT, CorrespondenceVocabulary::APPROVED], true)
            && hash_equals((string) $request->payload_digest, ApprovalDigest::of($this->letters->payloadFor($letter)));

        // What the decider was shown is still what the request says. The letter is not.
        return $stands ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $letter = $this->letter($decided);

        if ($letter === null) {
            return;
        }

        if ($decided->isApproved()) {
            // One whose approval ran out was already an approved letter, and has its authority back.
            if ($letter->isDraft()) {
                $this->letters->move($letter, CorrespondenceVocabulary::APPROVED, $by);
            }

            return;
        }

        // A refused letter stays a draft, to be changed and put up again.
        $this->audit->log('legal.correspondence.approval_refused', $letter, [], [
            'legal_entity_id' => (int) $letter->legal_entity_id,
            'approval_id' => (int) $decided->id,
            'payload_digest' => (string) $decided->payload_digest,
        ], $by);
    }

    private function letter(Approval $request): ?LegalCorrespondence
    {
        return $request->subject_type === LegalCorrespondence::class && $request->subject_id !== null
            ? LegalCorrespondence::query()->find((int) $request->subject_id)
            : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\ClosingPeriod;

/**
 * The two closing stages and the order they come in — V4 §12 R12.1, R12.11, R12.12.
 *
 * Not an engine. The engine is `ApprovalGate` (in `Domain\Approvals`), which raises, decides,
 * expires and spends every approval in this system and holds the digest comparison §4 asks for.
 * §2 forbids a legal-only workflow engine beside it, so what this class adds is the one thing the
 * shared primitive deliberately does not know: that a closing **approval** may not be raised until a
 * closing **review** is standing.
 *
 * ## Why the ordering lives here and not in the gate
 *
 * `ApprovalOperation` declares four properties per operation — permission, second person, single
 * use, expiry — and ordering is not one of them, on purpose: most operations have no predecessor,
 * and a `depends_on` column on all sixteen to serve one pair would be a shape the other fourteen
 * carry and never use. R12.1 asks for "ordered stages"; this is the order, declared next to the
 * subject it orders.
 *
 * ## What a review and an approval each mean
 *
 * A **review** records that a named person with the obligation-management authority looked at this
 * close as it stood. §33 keeps qualified human review an external prerequisite, so the reviewer's
 * stated standing is recorded as a claim and nothing here presents it as a verified licence.
 *
 * An **approval** records that somebody holding `legal.approve_closing` signed the close off. It is
 * not an audit opinion, not a filing, and not a statement that the figures are right — see
 * {@see ClosingReadiness::disclaimer()}, which travels in every payload for that reason.
 *
 * Both bind to {@see ClosingReadiness::fingerprint()}, which is what makes §12's hardest sentence
 * testable: reopen the period, un-complete an item, raise a blocking entry, or let a figure move
 * under a ledger check, and the digest changes. The approval is then kept and marked as no longer
 * binding the current state — never deleted, which §12 forbids in as many words.
 */
final class ClosingApproval
{
    /** An accountant's review of a close, recorded against the exact state reviewed. */
    public const REVIEW = ApprovalOperation::CLOSING_REVIEW;

    /** The final sign-off, gated by the grant no shipped role carries. */
    public const APPROVE = ApprovalOperation::CLOSING_APPROVE;

    /** @var list<string> */
    public const STAGES = [self::REVIEW, self::APPROVE];

    /**
     * The stage that must be standing before this one may be raised, or null for the first.
     *
     * A map with one entry rather than an `if`, so that a third stage is a line here instead of a
     * condition somewhere in a controller.
     *
     * @var array<string, string|null>
     */
    public const REQUIRES = [
        self::REVIEW => null,
        self::APPROVE => self::REVIEW,
    ];

    public static function isAStage(string $operation): bool
    {
        return in_array($operation, self::STAGES, true);
    }

    /** What must already be approved before `$operation` may be requested. */
    public static function predecessorOf(string $operation): ?string
    {
        return self::REQUIRES[$operation] ?? null;
    }

    /** The request for this stage that nobody has answered yet. */
    public static function waitingOn(ClosingPeriod $period, string $operation): ?Approval
    {
        return Approval::query()
            ->forOperation($operation)
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->pending()
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Whether a stage is approved and still bound to exactly this state.
     *
     * `subject_version` carries the fingerprint the stage was asked for on, so this compares and
     * does not recompute: a review of an earlier state is visibly not a review of this one.
     */
    public static function standsFor(ClosingPeriod $period, string $operation, string $fingerprint): bool
    {
        return Approval::query()
            ->forOperation($operation)
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->approved()
            ->where('subject_version', '=', $fingerprint)
            ->exists();
    }
}

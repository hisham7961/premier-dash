<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\ClosingPeriod;

/**
 * What is decided about a close, in which order, and by how many — V4 §12 R12.1, R12.11, R12.12.
 *
 * Not an engine. The engine is `ApprovalGate` (in `Domain\Approvals`), which raises, decides,
 * expires and spends every approval in this system and holds the digest comparison §4 asks for.
 * §2 forbids a legal-only workflow engine beside it, so what this class adds is what the shared
 * primitive deliberately does not know: that a closing **approval** may not be raised until a
 * closing **review** is standing, and which of these decisions take two approvers.
 *
 * ## Why the ordering lives here and not in the gate
 *
 * `ApprovalOperation` declares four properties per operation — permission, second person, single
 * use, expiry — and ordering is not one of them, on purpose: most operations have no predecessor,
 * and a `depends_on` column on all of them to serve one pair would be a shape the others carry and
 * never use. R12.1 asks for "ordered stages"; this is the order, declared next to the subject it
 * orders.
 *
 * ## What a review and an approval each mean
 *
 * A **review** records that a named person looked at this close as it stood, and that they are not
 * one of those who prepared it. §33 keeps qualified human review an external prerequisite, so the
 * reviewer's stated standing is recorded as a claim and nothing here presents it as a verified
 * licence.
 *
 * An **approval** records that somebody holding `legal.approve_closing` signed the close off, and
 * that they neither prepared nor reviewed it. It is not an audit opinion, not a filing, and not a
 * statement that the figures are right — see {@see ClosingReadiness::disclaimer()}, which travels in
 * every payload for that reason.
 *
 * Both bind to {@see ClosingReadiness::fingerprint()}, which is what makes §12's hardest sentence
 * testable: reopen the period, un-complete an item, raise a blocking entry, or let a figure move
 * under a ledger check, and the digest changes. The approval is then kept and marked as no longer
 * binding the current state — never deleted, which §12 forbids in as many words.
 *
 * ## Two approvers
 *
 * A year, a period that is opened again and something accepted as missing take two. The first yes
 * raises a request for the second and changes nothing else, so there is no moment at which one person
 * alone has closed a year.
 */
final class ClosingApproval
{
    /** Somebody's review of a close, recorded against the exact state reviewed. */
    public const REVIEW = ApprovalOperation::CLOSING_REVIEW;

    /** The final sign-off, gated by the grant no shipped role carries. */
    public const APPROVE = ApprovalOperation::CLOSING_APPROVE;

    /** Another approver's name beside the first. */
    public const COUNTERSIGN = ApprovalOperation::CLOSING_COUNTERSIGN;

    public const REOPEN = ApprovalOperation::CLOSING_REOPEN;

    public const EXCEPTION = ApprovalOperation::CLOSING_EXCEPTION;

    /** How many approvers it takes to close a year, to open a period again and to accept what is missing. */
    public const MOST_APPROVERS = 2;

    /**
     * The two a period is sent through, in their order.
     *
     * @var list<string>
     */
    public const STAGES = [self::REVIEW, self::APPROVE];

    /**
     * Everything that is decided about a close.
     *
     * @var list<string>
     */
    public const DECISIONS = [...self::STAGES, self::COUNTERSIGN, self::REOPEN, self::EXCEPTION];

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

    /**
     * What a decision about a close is called, in both languages.
     *
     * @param  bool  $second  whether it is the second signature on it
     * @return array{0: string, 1: string}
     */
    public static function named(string $operation, bool $second = false): array
    {
        return match (true) {
            $operation === self::REVIEW => ['Review', 'المراجعة'],
            $operation === self::APPROVE => $second ? ['Second approval', 'الاعتماد الثاني'] : ['Final approval', 'الاعتماد النهائي'],
            $operation === self::REOPEN => $second
                ? ['Second agreement to opening it again', 'الموافقة الثانية على إعادة الفتح']
                : ['Opening it again', 'إعادة الفتح'],
            default => $second
                ? ['Second agreement to an exception', 'الموافقة الثانية على الاستثناء']
                : ['An exception', 'استثناء'],
        };
    }

    /** What must already be approved before `$operation` may be requested. */
    public static function predecessorOf(string $operation): ?string
    {
        return self::REQUIRES[$operation] ?? null;
    }

    /** How many approvers it takes to say yes to this. */
    public static function approversFor(string $operation, ClosingPeriod $period): int
    {
        return match ($operation) {
            self::REOPEN, self::EXCEPTION => self::MOST_APPROVERS,
            self::APPROVE => $period->scope === ClosingScope::YEAR ? self::MOST_APPROVERS : 1,
            default => 1,
        };
    }

    /**
     * How many this request says it takes.
     *
     * Read from what was signed and not worked out again: a year that was approved before two were
     * asked for says nothing of it, and stands on the one name it has.
     */
    public static function approversOf(Approval $request): int
    {
        return (int) ($request->payload['approvers'] ?? 1);
    }

    /** What a decision is about, which for a second signature is what the first one was given to. */
    public static function subjectOf(Approval $request): string
    {
        return $request->operation === self::COUNTERSIGN
            ? (string) ($request->payload['signs_operation'] ?? '')
            : (string) $request->operation;
    }

    /** The approval a second signature stands beside. */
    public static function firstOf(Approval $second): ?Approval
    {
        $id = (int) ($second->payload['signs'] ?? 0);

        return $id === 0 ? null : Approval::query()->with('takenBack')->find($id);
    }

    /** The newest second signature asked for beside this approval, decided or not. */
    public static function secondOf(Approval $first): ?Approval
    {
        return Approval::query()
            ->forOperation(self::COUNTERSIGN)
            ->forSubject((string) $first->subject_type, (int) $first->subject_id)
            ->where('payload->signs', '=', (string) $first->id)
            ->with(['decider', 'takenBack'])
            ->orderByDesc('id')
            ->first();
    }

    /** Whether everybody it takes said yes and still stands behind it. */
    public static function isWhole(Approval $first, ?Approval $second): bool
    {
        $stands = static fn (?Approval $given): bool => $given !== null && $given->isApproved() && ! $given->wasTakenBack();

        return $stands($first) && (self::approversOf($first) < 2 || $stands($second));
    }

    /** The request for this decision that nobody has answered yet. */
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
     * Whether a review stands and is still bound to exactly this state.
     *
     * `subject_version` carries the fingerprint the stage was asked for on, so this compares and
     * does not recompute: a review of an earlier state is visibly not a review of this one. One that
     * was taken back is not a review of anything.
     */
    public static function standsFor(ClosingPeriod $period, string $operation, string $fingerprint): bool
    {
        return Approval::query()
            ->forOperation($operation)
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->standing()
            ->where('subject_version', '=', $fingerprint)
            ->exists();
    }
}

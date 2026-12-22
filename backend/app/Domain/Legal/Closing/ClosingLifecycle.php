<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

/**
 * The five states a closing period may be in, and the only moves between them — V4 §12 R12.2.
 *
 * R12.2: "a lifecycle (open, in progress, in review, approved, reopened) in which only declared
 * transitions are accepted." The vocabulary is here and the CHECK constraint on
 * `legal_closing_periods.status` is built from {@see self::ALL}, so the database and the class
 * cannot drift.
 *
 * ## None of these words is `compliant`, `audited` or `filed`
 *
 * R12.17 forbids all three, and §35 adds "a draft is not a filing". `approved` is the strongest
 * state and it means exactly what it says: somebody with the authority to approve this close did
 * so, against a payload whose digest is on the approval. It does not mean the figures are right,
 * that an auditor has seen them, or that anything has been submitted anywhere.
 * {@see ClosingReadiness} carries the sentence that says so, in both languages, in every payload.
 *
 * ## `reopened` is a state, not the absence of one
 *
 * A reopened period does not go back to `open`. R12.13 requires that reopening invalidate the
 * approvals that rested on the period, and a period that returned to `open` would be
 * indistinguishable from one that had never been approved — so the history of "this was signed off
 * and then unpicked" would live only in the audit trail. The state carries it, and
 * {@see self::TRANSITIONS} lets a reopened period go only back into review, never straight to
 * approved: §12 says a reopened period "requires review", not that it may be re-approved by the
 * person who reopened it.
 *
 * ## What this class does not decide
 *
 * Whether a move is *allowed* for this reader, and whether the period is *ready* for it. The first
 * is the permission on the route; the second is {@see ClosingReadiness}, which is computed and not
 * stored. A lifecycle that also knew about blocking items would be two rules in one place, and the
 * one it would get wrong is the one R12.16 cares about — a period whose state said `in_review`
 * while an unanswered blocking entry was open.
 */
final class ClosingLifecycle
{
    /** Opened, and nobody has recorded anything against it yet. */
    public const OPEN = 'open';

    /** At least one checklist item is complete, or at least one blocker has been raised. */
    public const IN_PROGRESS = 'in_progress';

    /** Handed to a reviewer. Nothing blocking is outstanding, or the reviewer was told what is. */
    public const IN_REVIEW = 'in_review';

    /** A final approval is recorded and still valid. Not `audited`, not `filed`. */
    public const APPROVED = 'approved';

    /** Taken back out of approval, by a person or by the figures moving underneath it. */
    public const REOPENED = 'reopened';

    /** @var list<string> */
    public const ALL = [self::OPEN, self::IN_PROGRESS, self::IN_REVIEW, self::APPROVED, self::REOPENED];

    /**
     * Where a signed period goes when its figures move and the approval no longer describes them.
     *
     * Outside {@see self::TRANSITIONS} because nobody may ask for it: a person who wants to change a
     * signed period reopens it and says why. This one follows from what happened to the books.
     */
    public const LAPSED_APPROVAL_RETURNS_TO = self::IN_REVIEW;

    /**
     * From => the states it may move to.
     *
     * `approved` can only be reopened. There is no `approved -> in_review` because re-reviewing
     * an approved close without reopening it would leave the approval standing over a period
     * somebody is working on again.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::OPEN => [self::IN_PROGRESS, self::IN_REVIEW],
        self::IN_PROGRESS => [self::IN_REVIEW],
        self::IN_REVIEW => [self::IN_PROGRESS, self::APPROVED],
        self::APPROVED => [self::REOPENED],
        self::REOPENED => [self::IN_PROGRESS, self::IN_REVIEW],
    ];

    public static function exists(string $state): bool
    {
        return in_array($state, self::ALL, true);
    }

    /**
     * May a period move from one state to another?
     *
     * A move to the state it is already in is refused rather than ignored. A no-op accepted as a
     * transition is how a caller that meant something else gets a success it can act on — and the
     * audit entry would say a period moved when nothing did.
     */
    public static function may(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * The states from which an approval can be sought.
     *
     * Named rather than inlined at the call site, because R12.12's approval is the act §12 guards
     * hardest and a reader looking for "what can be approved" should find one answer.
     *
     * @return list<string>
     */
    public static function approvable(): array
    {
        return [self::IN_REVIEW];
    }

    /**
     * The bilingual name of a state.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function describe(string $state): ?array
    {
        return match ($state) {
            self::OPEN => ['Open', 'مفتوحة'],
            self::IN_PROGRESS => ['In progress', 'قيد العمل'],
            self::IN_REVIEW => ['In review', 'قيد المراجعة'],
            self::APPROVED => ['Approved', 'معتمدة'],
            self::REOPENED => ['Reopened', 'أُعيد فتحها'],
            default => null,
        };
    }
}

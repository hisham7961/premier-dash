<?php

declare(strict_types=1);

namespace App\Domain\Legal\Cases;

/**
 * The words §21's case file is kept in — V4 R21.18.
 *
 * *"Build a legal case file covering disputes, claims, objections, appeals, proceedings and
 * violations, with case type, authority or forum, counterparty, stage, hearing and deadline dates,
 * and links to the risks and penalties it concerns, so an objection records the penalty it
 * contests."*
 *
 * Six types, and the owner names all six, which is the first thing to notice about them: they are
 * not six severities of one thing. A violation is something the business is said to have done; a
 * claim is something it says somebody else owes it; an objection contests a decision already made
 * against it. Collapsing them into "case" with a label would lose the one distinction that decides
 * who is answering whom.
 *
 * ## Stages are per type, not shared
 *
 * A declared vocabulary with declared transitions, like `RiskVocabulary`'s remediation states — and
 * for the same reason: a stage reachable by an undeclared path is a stage that will be reached by
 * one. But the stages genuinely differ between types. An objection is `lodged`, then
 * `under_review`, then `decided`; a court proceeding goes through `pleadings` and a hearing.
 * Sharing one list would either force every type through stages that do not apply to it or flatten
 * them to three words that describe none of them properly.
 *
 * ## What this vocabulary does NOT contain
 *
 * An outcome in the sense of "won" or "lost". A case closes `decided`, `settled`, `withdrawn` or
 * `lapsed`, and what the decision SAID is a document and an amount, not an adjective. The platform
 * records which, and never scores it.
 */
final class CaseVocabulary
{
    // ── The six kinds (R21.18) ──

    /** Something the business is said to have done. The thing a penalty attaches to. */
    public const VIOLATION = 'violation';

    /** A disagreement with a counterparty that is not yet before anybody. */
    public const DISPUTE = 'dispute';

    /** Something the business says is owed to it, or that somebody says is owed by it. */
    public const CLAIM = 'claim';

    /** A contest of a decision an authority has already made. */
    public const OBJECTION = 'objection';

    /** A contest of the decision on an objection, before a higher forum. */
    public const APPEAL = 'appeal';

    /** A matter before a court or tribunal. */
    public const PROCEEDING = 'proceeding';

    /** @var list<string> */
    public const TYPES = [
        self::VIOLATION,
        self::DISPUTE,
        self::CLAIM,
        self::OBJECTION,
        self::APPEAL,
        self::PROCEEDING,
    ];

    /**
     * The types that contest a decision somebody else made, and so must name what they contest.
     *
     * R21.18's own example — *"an objection records the penalty it contests"* — and an appeal is
     * the same shape one step further on. Without this an objection is a case about nothing: a
     * record that the business disagreed, with no record of what with.
     *
     * @var list<string>
     */
    public const CONTESTS_SOMETHING = [self::OBJECTION, self::APPEAL];

    // ── Who the matter is before ──

    /** A government authority: a tax authority, a registrar, a ministry. */
    public const AUTHORITY = 'authority';

    /** A court or tribunal. */
    public const COURT = 'court';

    /** An arbitral tribunal or other agreed forum. */
    public const ARBITRATION = 'arbitration';

    /** Nobody yet: the matter is between the parties. */
    public const BETWEEN_THE_PARTIES = 'between_the_parties';

    /** @var list<string> */
    public const FORUMS = [self::AUTHORITY, self::COURT, self::ARBITRATION, self::BETWEEN_THE_PARTIES];

    // ── Which side the business is on ──

    /** The business brought it. */
    public const BROUGHT_BY_US = 'brought_by_us';

    /** It was brought against the business. */
    public const BROUGHT_AGAINST_US = 'brought_against_us';

    /** @var list<string> */
    public const POSTURES = [self::BROUGHT_BY_US, self::BROUGHT_AGAINST_US];

    // ── Stages ──

    public const DRAFT = 'draft';

    public const LODGED = 'lodged';

    public const UNDER_REVIEW = 'under_review';

    public const PLEADINGS = 'pleadings';

    public const HEARING_SET = 'hearing_set';

    public const AWAITING_DECISION = 'awaiting_decision';

    public const DECIDED = 'decided';

    public const SETTLED = 'settled';

    public const WITHDRAWN = 'withdrawn';

    /** A deadline to act passed and the matter can no longer be pursued. */
    public const LAPSED = 'lapsed';

    /** @var list<string> */
    public const STAGES = [
        self::DRAFT, self::LODGED, self::UNDER_REVIEW, self::PLEADINGS,
        self::HEARING_SET, self::AWAITING_DECISION, self::DECIDED,
        self::SETTLED, self::WITHDRAWN, self::LAPSED,
    ];

    /**
     * The stages in which a case is over.
     *
     * `lapsed` is among them, and it is the one worth naming: a case nobody filed in time is as
     * closed as one that was decided, and a register that left it open would show an objection
     * pending for ever that no authority is going to answer.
     *
     * @var list<string>
     */
    public const CLOSED_STAGES = [self::DECIDED, self::SETTLED, self::WITHDRAWN, self::LAPSED];

    /**
     * The closing stages a case may reach from anywhere, skipping whatever is between.
     *
     * A draft can be withdrawn; a window to object can lapse before anybody files; a matter can be
     * settled during pleadings without passing through a judgment. `decided` is NOT among them, and
     * the omission is the correction: it was, so `draft → decided` was open on every type — skipping
     * `lodged` and with it the filing date `CaseFile::moveStage()` insists on, which let a case
     * record an authority's decision without recording that anything was ever put to one. A
     * decision is reached forward through the type's own list, like the stages it needs.
     *
     * @var list<string>
     */
    public const REACHABLE_FROM_ANYWHERE = [self::SETTLED, self::WITHDRAWN, self::LAPSED];

    /**
     * Which stages each type may be in, in the order a case moves through them.
     *
     * A type's own list, because the stages genuinely differ: an objection is reviewed by the
     * authority that made the decision, a proceeding goes through pleadings and a hearing, and a
     * dispute that nobody has taken anywhere has neither.
     *
     * @var array<string, list<string>>
     */
    public const STAGES_BY_TYPE = [
        self::VIOLATION => [self::DRAFT, self::UNDER_REVIEW, self::DECIDED, self::WITHDRAWN, self::LAPSED],
        self::DISPUTE => [self::DRAFT, self::UNDER_REVIEW, self::SETTLED, self::WITHDRAWN, self::LAPSED],
        self::CLAIM => [self::DRAFT, self::LODGED, self::UNDER_REVIEW, self::DECIDED, self::SETTLED, self::WITHDRAWN, self::LAPSED],
        self::OBJECTION => [self::DRAFT, self::LODGED, self::UNDER_REVIEW, self::AWAITING_DECISION, self::DECIDED, self::WITHDRAWN, self::LAPSED],
        self::APPEAL => [self::DRAFT, self::LODGED, self::UNDER_REVIEW, self::AWAITING_DECISION, self::DECIDED, self::WITHDRAWN, self::LAPSED],
        self::PROCEEDING => [self::DRAFT, self::LODGED, self::PLEADINGS, self::HEARING_SET, self::AWAITING_DECISION, self::DECIDED, self::SETTLED, self::WITHDRAWN, self::LAPSED],
    ];

    /**
     * Whether a case of this type may move from one stage to another.
     *
     * Forward along the type's own list, or to one of {@see self::REACHABLE_FROM_ANYWHERE} — a case
     * can be withdrawn or lapse from anywhere, and a matter settled during pleadings did not pass
     * through a judgment to get there. `decided` is deliberately not among those: an authority
     * cannot decide a matter nobody put to it. Backwards is refused, because a case that went back
     * a stage is a case somebody is rewriting, and a correction belongs in that stage's own note.
     */
    public static function mayMoveTo(string $type, string $from, string $to): bool
    {
        $stages = self::STAGES_BY_TYPE[$type] ?? [];

        if (! in_array($to, $stages, true) || ! in_array($from, $stages, true) || $from === $to) {
            return false;
        }

        if (in_array($from, self::CLOSED_STAGES, true)) {
            // Over is over. A reopened case loses the record of what was decided under the rules of
            // the day, which §9 asks be preserved; a new matter is a new case.
            return false;
        }

        if (in_array($to, self::REACHABLE_FROM_ANYWHERE, true)) {
            return true;
        }

        return array_search($to, $stages, true) > array_search($from, $stages, true);
    }

    /**
     * The stages open from where a case stands, so a screen offers only those.
     *
     * @return list<string>
     */
    public static function nextStagesFor(string $type, string $from): array
    {
        return array_values(array_filter(
            self::STAGES_BY_TYPE[$type] ?? [],
            static fn (string $stage): bool => self::mayMoveTo($type, $from, $stage),
        ));
    }

    // ── How a case relates to a risk ──

    /** The case is about this risk: a violation proceeding about the conduct the risk records. */
    public const CONCERNS = 'concerns';

    /** The case contests this risk's penalty — R21.18's objection. */
    public const CONTESTS_PENALTY = 'contests_penalty';

    /** The risk was found because of this case: a claim that surfaced a compliance gap. */
    public const AROSE_FROM = 'arose_from';

    /** @var list<string> */
    public const RISK_LINKS = [self::CONCERNS, self::CONTESTS_PENALTY, self::AROSE_FROM];
}

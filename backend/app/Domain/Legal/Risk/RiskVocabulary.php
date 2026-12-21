<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

/**
 * The words a legal risk is described in — V4 §21, built once.
 *
 * The matrix is explicit about why this class exists rather than three enums spread across the
 * register, the simulator and the expansion advisor: *"build the vocabulary once and have the
 * simulator read it, not a second severity enum."* A second severity list is not a tidiness
 * problem — it is two screens disagreeing about whether the same risk is critical, and an owner
 * deciding what to do about the difference.
 *
 * ## Two of these words are not this module's, and are held to the module that owns them
 *
 * **Severity** is the Data Quality Center's: critical / high / medium / low / none, as
 * `App\Domain\Quality\Finding` has used since V3. **Penalty basis** is the cash-flow module's
 * `Stratum`: actual / confirmed / expected / assumed. §35 is blunt — *"a potential penalty is not
 * an imposed penalty"* — and `Stratum` already draws exactly that line, with `rank()` and
 * `weakest()` written for the question "what is the weakest thing this total rests on".
 *
 * They are *declared* here rather than imported, because `ARCHITECTURE.md` lets `Legal` depend on
 * `Access`, `Approvals` and `Money` and on nothing else — and the Legal module reaching into the
 * analytics engine for an enum would be a real dependency bought for a word.
 *
 * `RiskVocabularyTest` closes the gap the import would have closed, from outside both modules: it
 * compares these lists against the ones they restate and fails on any drift, in either direction.
 * That is the guarantee the matrix asks for — *"build the vocabulary once"* — and it states the
 * relationship in a place somebody reads, which an import does not.
 *
 * ## The three things that are not reused, and why
 *
 * **Likelihood** is new, because nothing in this codebase measures how likely something is. §21
 * asks for it as its own value and R21.17 for it to be independent of severity: a critical risk
 * that is unlikely is still critical, and a platform that multiplied the two into a single score
 * would be making the owner's judgement for them.
 *
 * **Determination** is new, and is the heart of §21. A risk this platform *suspects*, a finding
 * somebody *established*, and a penalty an authority *determined* are three different claims about
 * the world, and R21.8 refuses to let one become another without evidence and a named reviewer.
 * The AI may reach `possible` and nothing beyond it (§33: "AI reviewer roles are not human legal
 * sign-off").
 *
 * **Remediation state** is new, with declared transitions, because R21.12 asks that a risk cannot
 * reach a resolved or accepted state by an undeclared path.
 */
final class RiskVocabulary
{
    /*
     * ── Severity: how bad this is if it is real ──────────────────────────────────────────────
     *
     * The Data Quality Center's five, restated and held to them by `RiskVocabularyTest`.
     */
    public const CRITICAL = 'critical';

    public const HIGH = 'high';

    public const MEDIUM = 'medium';

    public const LOW = 'low';

    public const NONE = 'none';

    /** @var list<string> Worst first, which is the order a register is read in. */
    public const SEVERITIES = [self::CRITICAL, self::HIGH, self::MEDIUM, self::LOW, self::NONE];

    /*
     * ── Likelihood: how likely it is to be real, or to come about ────────────────────────────
     *
     * Five bands rather than a percentage. A percentage invites arithmetic — multiplying it by an
     * exposure to get an "expected cost" — and §21's exposure figures are already labelled
     * estimates with a named basis. A band says what somebody judged without pretending to a
     * precision nobody has.
     */
    public const ALMOST_CERTAIN = 'almost_certain';

    public const LIKELY = 'likely';

    public const POSSIBLE_LIKELIHOOD = 'possible';

    public const UNLIKELY = 'unlikely';

    public const RARE = 'rare';

    /** @var list<string> Most likely first. */
    public const LIKELIHOODS = [
        self::ALMOST_CERTAIN, self::LIKELY, self::POSSIBLE_LIKELIHOOD, self::UNLIKELY, self::RARE,
    ];

    /*
     * ── Determination: what kind of claim this row is ────────────────────────────────────────
     *
     * R21.8's three record classes. The order is the promotion order, and promotion is the only
     * direction that costs evidence and a reviewer — a determination can be withdrawn by the same
     * authority that made it, and that is a correction rather than a demotion.
     */

    /** This platform suspects it. A rule matched, or a model read a document. Nothing is settled. */
    public const POSSIBLE = 'possible';

    /** Somebody established it: evidence is attached and a named reviewer attested to it. */
    public const ESTABLISHED = 'established';

    /** An authority determined it, with the document that says so. */
    public const DETERMINED = 'determined';

    /** @var list<string> In promotion order: possible → established → determined. */
    public const DETERMINATIONS = [self::POSSIBLE, self::ESTABLISHED, self::DETERMINED];

    /**
     * The determinations a figure may be read as settled from.
     *
     * `possible` is excluded, exactly as `LegalFactKey::AUTHORITATIVE` excludes `ai_proposed` and
     * for the same reason: a suspicion summed into an exposure total is a suspicion presented as a
     * liability. The register still shows it — §4 forbids a clean bill reached by omission — and
     * it is shown as what it is.
     *
     * @var list<string>
     */
    public const SETTLED = [self::ESTABLISHED, self::DETERMINED];

    /*
     * ── Penalty basis: what the money rests on ───────────────────────────────────────────────
     *
     * `Stratum`'s four, restated and held to them by `RiskVocabularyTest`. §35: a potential
     * penalty is not an imposed one, and these are the words that keep the two apart.
     */

    /** An authority has imposed it. `Stratum::ACTUAL`. */
    public const IMPOSED = 'actual';

    /** Agreed with the authority, not yet imposed. `Stratum::CONFIRMED`. */
    public const AGREED = 'confirmed';

    /** An approved rule says it would apply. `Stratum::EXPECTED`. */
    public const ESTIMATED_FROM_A_RULE = 'expected';

    /** Somebody's working assumption. `Stratum::ASSUMED`. */
    public const ASSUMED = 'assumed';

    /** @var list<string> Strongest first, as `Stratum::ALL` is. */
    public const PENALTY_BASES = [self::IMPOSED, self::AGREED, self::ESTIMATED_FROM_A_RULE, self::ASSUMED];

    /**
     * The bases that may be summed into an imposed-penalty total.
     *
     * One value. R21.7's test is that a potential penalty is excluded from an imposed total, and
     * the honest way to make that impossible is for "imposed" to mean one basis rather than a
     * range that somebody later widens.
     *
     * @var list<string>
     */
    public const IMPOSED_BASES = [self::IMPOSED];

    /*
     * ── Remediation: what is being done about it ─────────────────────────────────────────────
     */
    public const OPEN = 'open';

    public const IN_HAND = 'in_hand';

    public const AWAITING_REVIEW = 'awaiting_review';

    public const RESOLVED = 'resolved';

    /** Knowingly not acted on. A decision somebody made, recorded as one. */
    public const ACCEPTED = 'accepted';

    /** It was never a risk. Different from resolved, which means it was and is not any more. */
    public const WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const REMEDIATION_STATES = [
        self::OPEN, self::IN_HAND, self::AWAITING_REVIEW, self::RESOLVED, self::ACCEPTED, self::WITHDRAWN,
    ];

    /** The states that mean nobody need do anything more. */
    public const CLOSED_STATES = [self::RESOLVED, self::ACCEPTED, self::WITHDRAWN];

    /**
     * Which remediation state may follow which — R21.12.
     *
     * Declared rather than implied, so a risk cannot reach a resolved or accepted state by a path
     * nobody wrote down. The two closing moves lead nowhere: reopening is not an edge here because
     * it is a different act with a different name, and letting `resolved → open` through would
     * make the audit trail read as though the risk had never closed.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::OPEN => [self::IN_HAND, self::AWAITING_REVIEW, self::ACCEPTED, self::WITHDRAWN],
        self::IN_HAND => [self::AWAITING_REVIEW, self::OPEN, self::ACCEPTED, self::WITHDRAWN],
        self::AWAITING_REVIEW => [self::RESOLVED, self::IN_HAND, self::OPEN, self::WITHDRAWN],
        self::RESOLVED => [],
        self::ACCEPTED => [],
        self::WITHDRAWN => [],
    ];

    /** Whether one remediation state may follow another. */
    public static function mayMoveTo(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * Whether a determination may be promoted to another.
     *
     * Only upward, and only one step at a time. A risk going straight from `possible` to
     * `determined` would skip the attestation that makes `established` mean anything, and R21.8
     * asks for evidence and a named reviewer at each step rather than at the end.
     */
    public static function mayPromoteTo(string $from, string $to): bool
    {
        $order = array_flip(self::DETERMINATIONS);

        if (! isset($order[$from], $order[$to])) {
            return false;
        }

        return $order[$to] === $order[$from] + 1;
    }

    /**
     * Severity ordered worst-first, for sorting a register.
     *
     * `Finding`'s own ranking, so the Data Quality Center and the risk register put the same two
     * severities in the same order.
     */
    public static function severityRank(string $severity): int
    {
        $rank = array_flip(self::SEVERITIES);

        // An unknown severity sorts last rather than first: a row this platform cannot place is
        // not a row it may present as the most urgent thing on the screen.
        return $rank[$severity] ?? count(self::SEVERITIES);
    }

    /** Likelihood ordered most-likely-first. */
    public static function likelihoodRank(string $likelihood): int
    {
        $rank = array_flip(self::LIKELIHOODS);

        return $rank[$likelihood] ?? count(self::LIKELIHOODS);
    }
}

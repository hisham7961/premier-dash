<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Legal\LegalFactKey;

/**
 * What kinds of governance decision this platform can record, and what each one may say.
 *
 * Shaped like {@see LegalFactKey::catalogue()} so it is read the same way: one entry per kind,
 * declaring whether it is disclosive, which particulars it requires and allows, which facts it may
 * be the cause of, and whether an external registration is normally needed.
 *
 * ## Why this one is a database CHECK and `fact_key` is not
 *
 * The facts table deliberately refuses a CHECK on `fact_key`, for §6's reason: a jurisdiction can
 * require a fact nobody anticipated, and adding a country must not mean changing code. **That
 * argument does not transfer.** The *procedure* for a capital increase differs everywhere; the
 * *act* is a capital increase everywhere. Company-law acts are jurisdiction-independent, so the
 * CHECK costs almost nothing — and what it buys is that `incorporation_completed` cannot be written
 * by somebody in a hurry. {@see self::RESOLUTION_OTHER}, with typed particulars, absorbs the
 * genuinely unanticipated.
 *
 * ## Every kind is gated, and that is not an oversight
 *
 * All of them need `legal.governance_act.record`, including minuting an ordinary board decision.
 * The alternative was considered and rejected: one ungated kind carrying free-form particulars is a
 * complete substitute for every gated one. A dividend run's per-holder amounts recorded under a
 * generic "resolution" would publish in cleartext to every `legal.view` reader while the identical
 * content under {@see self::DIVIDEND_DECLARATION} was masked. The hole closes only by gating
 * everything, and the cost — an approval to minute a routine decision — is the price of there being
 * no way round the mask.
 *
 * ## Sensitivity is declared, not computed
 *
 * It would be tidier to derive it from the fact keys a kind may cause. That gets
 * {@see self::DIVIDEND_DECLARATION} exactly wrong and looks principled doing it: a declared dividend
 * causes no standing fact, and its per-holder distribution discloses the cap table as surely as the
 * cap table does. So it is written down, and a test catches the omission computing was meant to
 * prevent. {@see self::RESOLUTION_OTHER} is sensitive for `LegalFactKey::isSensitive()`'s own
 * reason — *the safe reading of "I do not know whether this discloses the beneficial owners" is
 * that it might* — and the remedy for a kind that reads masked when it need not is to declare it,
 * which is a code change a reviewer sees with the masking question in front of them.
 *
 * ## What is deliberately not a kind
 *
 * Government registrations are `legal_entity_registrations`, named by a
 * {@see self::REGISTRATION_CHANGE} act. Licences and activities are facts. Branches are
 * `legal_entity_establishments`, named by an {@see self::ESTABLISHMENT_CHANGE} act. None of them is
 * duplicated here: §2's rule against a parallel system means the act records *the decision*, and the
 * thing decided keeps living where it already lives.
 */
final class GovernanceActKind
{
    public const COUNTRY_STUDY = 'country_study';

    public const INCORPORATION = 'incorporation';

    /** The lifecycle log itself. `legal_entities.status` cannot move without one of these. */
    public const LIFECYCLE_TRANSITION = 'lifecycle_transition';

    public const CONSTITUTIONAL_AMENDMENT = 'constitutional_amendment';

    public const NAME_CHANGE = 'name_change';

    public const CAPITAL_CHANGE = 'capital_change';

    public const SHARE_ISSUE = 'share_issue';

    public const SHARE_TRANSFER = 'share_transfer';

    public const UBO_CHANGE = 'ubo_change';

    public const OFFICER_CHANGE = 'officer_change';

    public const SIGNATORY_AUTHORITY = 'signatory_authority';

    public const DELEGATION_OF_AUTHORITY = 'delegation_of_authority';

    /** Closes an authority, never opens one. See {@see self::catalogue()}. */
    public const AUTHORITY_REVOCATION = 'authority_revocation';

    public const SHAREHOLDER_MEETING = 'shareholder_meeting';

    public const DIVIDEND_DECLARATION = 'dividend_declaration';

    public const REGISTRATION_CHANGE = 'registration_change';

    public const ESTABLISHMENT_CHANGE = 'establishment_change';

    public const BANK_ACCOUNT_OPENING = 'bank_account_opening';

    public const EXPANSION_DECISION = 'expansion_decision';

    public const REORGANISATION = 'reorganisation';

    public const LIQUIDATION_COMMENCEMENT = 'liquidation_commencement';

    public const DISSOLUTION = 'dissolution';

    public const DEREGISTRATION = 'deregistration';

    public const REGISTER_ATTESTATION = 'register_attestation';

    public const RESOLUTION_OTHER = 'resolution_other';

    /** The three answers a kind can give about whether an authority has to be involved. */
    public const REGISTRATION_REQUIRED = 'required';

    public const REGISTRATION_NOT_REQUIRED = 'not_required';

    public const REGISTRATION_UNKNOWN = 'unknown';

    /** @var list<string> */
    public const REQUIREMENTS = [
        self::REGISTRATION_REQUIRED,
        self::REGISTRATION_NOT_REQUIRED,
        self::REGISTRATION_UNKNOWN,
    ];

    /**
     * Who can decide something, as company law names them.
     *
     * `court` and `authority` are in the list because a court-ordered amendment and an
     * authority-imposed suspension are both decisions this platform has to be able to record, and
     * recording them as a board resolution would be a fiction.
     *
     * @var list<string>
     */
    public const BODIES = [
        'board', 'shareholders_ordinary', 'shareholders_extraordinary', 'sole_owner', 'manager',
        'partners', 'liquidator', 'delegate', 'court', 'authority',
    ];

    /**
     * How the decision was taken.
     *
     * `written_resolution` is ordinary practice everywhere this platform targets — a resolution in
     * lieu of a meeting — and without a word for it a recorded act would have to claim a meeting
     * that never happened. `not_a_decision` is for an act that records something nobody decided: a
     * court order, an authority's own action.
     *
     * @var list<string>
     */
    public const DECISION_MODES = [
        'meeting', 'written_resolution', 'sole_owner_decision', 'delegated_decision', 'not_a_decision',
    ];

    /**
     * What any decision may carry: its own words in each language, who signed it, and the papers
     * behind it, by their place in the entity's documents.
     *
     * Particulars and not columns, so the approval signs them with the rest. A paper added to a
     * decision after it was approved would be a paper nobody approved.
     *
     * @var list<string>
     */
    public const ON_ANY = ['text', 'text_ar', 'signed_by', 'document_ids'];

    /**
     * Every kind, and what it may say.
     *
     * Entry shape: `[sensitive, required particulars, optional particulars, fact keys it may cause,
     * default registration requirement]`.
     *
     * The default requirement is a *default*, not a rule: it is what the act proposes before anybody
     * has looked up the jurisdiction, and `unknown` is the honest answer wherever practice differs
     * enough that guessing would be inventing law.
     *
     * @return array<string, array{0: bool, 1: list<string>, 2: list<string>, 3: list<string>, 4: string}>
     */
    public static function catalogue(): array
    {
        return [
            // Before there is a company. Sensitive: a pre-incorporation study names the intended
            // founders and the percentages they intend to hold.
            self::COUNTRY_STUDY => [true, ['jurisdiction'], ['vehicle', 'findings'], [], self::REGISTRATION_NOT_REQUIRED],

            // Sensitive, because in the jurisdictions this targets the memorandum lists the founding
            // shareholders and their shares. A kind whose particulars can name a person is sensitive
            // whether or not it declares a fact key.
            self::INCORPORATION => [true, ['jurisdiction', 'entity_form'], ['capital', 'currency', 'founders_note'], [], self::REGISTRATION_REQUIRED],

            // Not sensitive: which state the company is in is not a fact about any person. The
            // requirement is `unknown` because only a dissolution always meets a registrar, and the
            // trigger on `legal_entities` asks for that one specifically.
            self::LIFECYCLE_TRANSITION => [false, ['from_status', 'to_status'], ['reason'], [], self::REGISTRATION_UNKNOWN],

            // `changes` names the company's own particulars, what each says and what it is to say.
            // They are applied here on the day an authority registers the amendment, and not before.
            self::CONSTITUTIONAL_AMENDMENT => [true, ['what_changed'], ['changes', 'article', 'previous_text', 'new_text'], [LegalFactKey::REGISTERED_ADDRESS, LegalFactKey::LICENSED_ACTIVITY], self::REGISTRATION_REQUIRED],
            self::NAME_CHANGE => [false, ['previous_name', 'new_name'], ['previous_name_ar', 'new_name_ar'], [], self::REGISTRATION_REQUIRED],

            // `share_capital` is a fact about the company, recorded once and revised over time.
            self::CAPITAL_CHANGE => [true, ['direction', 'currency'], ['previous_amount', 'new_amount', 'method'], [LegalFactKey::SHARE_CAPITAL], self::REGISTRATION_REQUIRED],

            // Refuses a `subscribers` key, as `dividend_declaration` refuses `per_holder`: who
            // subscribed follows from the ownership register, which is already masked and already
            // dated. Recording it twice is recording it in a second place with a second masking rule.
            self::SHARE_ISSUE => [true, ['currency', 'shares_issued'], ['class', 'price_per_share', 'method'], [LegalFactKey::SHARE_CAPITAL, LegalFactKey::SHAREHOLDER], self::REGISTRATION_REQUIRED],

            self::SHARE_TRANSFER => [true, ['shares_transferred'], ['class', 'consideration', 'currency'], [LegalFactKey::SHAREHOLDER, LegalFactKey::ULTIMATE_BENEFICIAL_OWNER], self::REGISTRATION_REQUIRED],
            self::UBO_CHANGE => [true, ['what_changed'], ['basis'], [LegalFactKey::ULTIMATE_BENEFICIAL_OWNER], self::REGISTRATION_UNKNOWN],
            self::OFFICER_CHANGE => [true, ['what_changed'], ['role', 'effective_note'], [LegalFactKey::DIRECTOR], self::REGISTRATION_REQUIRED],

            // A mandate and its limits. The act's own `operative_from`/`operative_to` carry how long
            // it runs, which is why those columns exist and are named for the instrument's term
            // rather than for any effect on the world.
            //
            // Both name who holds it, and by name only. Who may sign for a company in law and who
            // may sign in to this platform are two lists, and neither grants anything in the other.
            self::SIGNATORY_AUTHORITY => [true, ['scope', 'signatory'], ['role', 'signs', 'jointly_with', 'limit_amount', 'limit_currency', 'specimen_reference'], [], self::REGISTRATION_UNKNOWN],
            self::DELEGATION_OF_AUTHORITY => [true, ['scope', 'delegate'], ['delegator', 'limit_amount', 'limit_currency', 'instrument'], [], self::REGISTRATION_UNKNOWN],

            // Closes an authority and never opens one, which is why it declares no fact key: the
            // revocation names the act it revokes through `supersedes_act_id`, and the authority it
            // ends is that act's own `operative_to`.
            self::AUTHORITY_REVOCATION => [true, ['what_was_revoked'], ['reason'], [], self::REGISTRATION_UNKNOWN],

            // Attendance names holdings on the ownership register, so what was represented is read
            // from the register on the day of the meeting and never typed beside it.
            self::SHAREHOLDER_MEETING => [true, ['business'], ['notice_on', 'agenda', 'attendance', 'quorum_note', 'attendance_note'], [], self::REGISTRATION_NOT_REQUIRED],

            // Sensitive though it causes no fact. See this class's docblock: the distribution
            // discloses the cap table as surely as the cap table does, and `per_holder` is refused
            // for the same reason `share_issue` refuses `subscribers`.
            self::DIVIDEND_DECLARATION => [true, ['currency', 'total_amount'], ['record_date', 'payment_date', 'basis'], [], self::REGISTRATION_NOT_REQUIRED],

            self::REGISTRATION_CHANGE => [false, ['what_changed'], ['registration_kind', 'reason'], [], self::REGISTRATION_REQUIRED],
            self::ESTABLISHMENT_CHANGE => [false, ['what_changed'], ['establishment_kind', 'reason'], [], self::REGISTRATION_REQUIRED],
            self::BANK_ACCOUNT_OPENING => [true, ['bank_name'], ['currency', 'purpose'], [LegalFactKey::BANK_ACCOUNT], self::REGISTRATION_NOT_REQUIRED],

            // Not sensitive: a target jurisdiction and a chosen vehicle are what the business does
            // and where, which §5 does not single out for masking.
            // The comparison of countries it rests on is named and not repeated.
            self::EXPANSION_DECISION => [false, ['target_jurisdiction'], ['vehicle', 'rationale', 'study_id'], [], self::REGISTRATION_UNKNOWN],

            self::REORGANISATION => [
                true, ['what_changed'],
                ['structure', 'parties', 'consideration_amount', 'consideration_currency', 'consideration_on', 'conditions', 'counterparty_note', 'method'],
                [LegalFactKey::SHAREHOLDER, LegalFactKey::RELATED_PARTY], self::REGISTRATION_REQUIRED,
            ],
            self::LIQUIDATION_COMMENCEMENT => [false, ['basis'], ['liquidator_note'], [], self::REGISTRATION_REQUIRED],
            self::DISSOLUTION => [false, ['basis'], ['final_accounts_note'], [], self::REGISTRATION_REQUIRED],
            self::DEREGISTRATION => [false, ['what_was_deregistered'], ['reason'], [], self::REGISTRATION_REQUIRED],

            // A person's dated assertion that a register this platform holds is complete as it
            // stands. The seam M5b cut and did not build: `SetCompleteness` has no claim a recorded
            // fact may make, and this is where the claim that would change that will be recorded.
            self::REGISTER_ATTESTATION => [true, ['register'], ['as_at', 'basis'], [], self::REGISTRATION_NOT_REQUIRED],

            // The catch-all, and sensitive because it is one.
            self::RESOLUTION_OTHER => [true, ['business'], ['reason'], [], self::REGISTRATION_UNKNOWN],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    public static function exists(string $kind): bool
    {
        return array_key_exists($kind, self::catalogue());
    }

    /**
     * Whether an act of this kind is masked from a reader without
     * `legal.view_sensitive_parties`.
     *
     * Unknown kinds are sensitive, for the reason `LegalFactKey::isSensitive()` gives: a kind
     * nobody has classified is a kind nobody has asked the masking question about.
     */
    public static function isSensitive(string $kind): bool
    {
        return self::catalogue()[$kind][0] ?? true;
    }

    /** @return list<string> */
    public static function sensitiveKinds(): array
    {
        return array_keys(array_filter(self::catalogue(), static fn (array $spec): bool => $spec[0]));
    }

    /**
     * The fact kinds an act of this kind may be recorded as the cause of.
     *
     * A fact naming a cause outside this list is a fact attributed to a decision that cannot have
     * produced it — a share transfer recorded as the reason somebody's employee count changed.
     *
     * @return list<string>
     */
    public static function mayCause(string $kind): array
    {
        return self::catalogue()[$kind][3] ?? [];
    }

    public static function defaultRequirement(string $kind): string
    {
        return self::catalogue()[$kind][4] ?? self::REGISTRATION_UNKNOWN;
    }

    /**
     * What is wrong with these particulars, or an empty list.
     *
     * The same shape and the same reason as `LegalFactKey::problemsWith()`: every problem at once,
     * so a form shows them together and an import reports every bad row instead of stopping at the
     * first.
     *
     * @param  array<string, mixed>  $particulars
     * @return list<string>
     */
    public static function problemsWith(string $kind, array $particulars): array
    {
        $spec = self::catalogue()[$kind] ?? null;

        if ($spec === null) {
            return ['unknown_act_kind'];
        }

        [, $required, $optional] = $spec;

        $problems = [];

        foreach ($required as $field) {
            // `=== []` as well as `=== ''`: an empty list is present and says nothing, which is the
            // hole the fact catalogue's own check leaves and which this one does not.
            if (! array_key_exists($field, $particulars)
                || $particulars[$field] === null
                || $particulars[$field] === ''
                || $particulars[$field] === []) {
                $problems[] = 'missing:'.$field;
            }
        }

        $known = array_merge($required, $optional, self::ON_ANY);

        foreach (array_keys($particulars) as $field) {
            if (! in_array($field, $known, true)) {
                $problems[] = 'unexpected:'.$field;
            }
        }

        return array_values(array_unique([
            ...$problems,
            ...ActField::problemsWith($kind, array_intersect_key($particulars, array_flip($known))),
        ]));
    }

    /**
     * Every column the freeze protects that a person writes, which is what the approval signs.
     *
     * Three of the twenty columns `premier_governance_act_is_frozen` guards are written BY the
     * recording — `approval_id`, `recorded_by`, `recorded_at` — so they cannot be in a digest
     * signed before it. These are the other seventeen, and `GovernanceDigestCoverageTest` asserts
     * that this list plus those three is exactly the trigger's set, so a column added to the
     * freeze and not to this list fails rather than quietly escaping the signature.
     *
     * @var list<string>
     */
    public const SIGNED_COLUMNS = [
        'legal_entity_id',
        'kind',
        'title',
        'title_ar',
        'particulars',
        'decided_by_body',
        'body_detail',
        'decision_mode',
        'decided_on',
        'decided_on_is_unknown',
        'operative_from',
        'operative_to',
        'minute_reference',
        'subject_type',
        'subject_id',
        'authorising_act_id',
        'supersedes_act_id',
    ];

    /**
     * The digest an approval for this act is bound to.
     *
     * §4's "exact immutable payload hashes" applied to the whole of what gets frozen. Canonicalised
     * by sorting keys, so re-encoding the same decision does not invalidate the approval a reviewer
     * already granted — the judgement `RuleExpression::digest()` makes, for the same reason.
     *
     * ## Why it covers more than the content
     *
     * It used to be kind, title and particulars alone, and the freeze protects twenty columns. So
     * there was a sequence that got a different decision past both triggers: draft an act, raise
     * the approval, then move `decided_on` from this week to last March and `decided_by_body` from
     * the manager to an extraordinary general meeting, then record. Neither column was in the
     * digest, `premier_governance_act_approval_is_real` compares only the digest and the kind, and
     * the approver had signed a different decision from the one now on file — in a table whose
     * whole purpose is that what was decided cannot be rewritten afterwards.
     *
     * One digest over everything a person writes and the freeze then protects. **An approval signs
     * the whole of what gets frozen, or it signs nothing.**
     *
     * A date is normalised to `Y-m-d` and a boolean to a boolean, so the same act digests the same
     * whether its columns arrive from a request body or from a `Model`'s casts.
     *
     * @param  array<string, mixed>  $act  the columns of {@see self::SIGNED_COLUMNS}; absent keys
     *                                     digest as null, which is what the column holds
     */
    public static function digestOf(array $act): string
    {
        $signed = [];

        foreach (self::SIGNED_COLUMNS as $column) {
            $signed[$column] = self::canonical($act[$column] ?? null);
        }

        ksort($signed);

        return hash('sha256', (string) json_encode(
            $signed,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));
    }

    /**
     * One value, in the one form it digests as.
     *
     * A `CarbonImmutable` from a cast and the `'2026-03-04'` a request body carries are the same
     * date and have to hash the same; so are `'1'` and `true` for a flag the database stores as a
     * boolean. Particulars are sorted for the reason the whole payload is.
     */
    private static function canonical(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_array($value)) {
            ksort($value);

            return array_map(static fn (mixed $each): mixed => self::canonical($each), $value);
        }

        if (is_bool($value)) {
            return $value;
        }

        return $value === null ? null : (string) $value;
    }
}

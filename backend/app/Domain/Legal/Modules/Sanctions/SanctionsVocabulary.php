<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Sanctions;

use App\Domain\Legal\Risk\RiskVocabulary;

/**
 * The words a sanctions screening is described in — V4 §24 (R24.10, R24.11).
 *
 * ## There is no word for "clear"
 *
 * That is the whole design. R24.10 says a screening against a list whose update date is unknown
 * *"must be refused or reported stale, never reported clear"*, and the way a platform ends up
 * reporting clear is not by deciding to — it is by having a vocabulary in which `completed` and
 * `no matches` are the same state, and then recording `completed` on a run that never reached a
 * list. {@see self::RUN_OUTCOMES} has three words and none of them means safe.
 *
 * A `completed` run is one that really searched a dated list; whether it found anything is the
 * potential-match count beside it, which is NULL on every other outcome rather than zero.
 *
 * ## The protected characteristics are a list because the prohibition needs enforcing, not stating
 *
 * R24.11 forbids screening or scoring on a protected characteristic. The criteria for a run arrive
 * as JSON from whoever configures it, so the prohibition is a Postgres CHECK over these keys
 * rather than a sentence in a review — a key added to that JSON two releases from now would
 * otherwise pass every review that was not specifically looking for it.
 *
 * The list is of the *characteristics*, not of every word that could encode one. A country of
 * incorporation is a legitimate criterion for an entity screening and a nationality is not, and no
 * key list can tell the difference between the two in every spelling. This refuses the obvious
 * ones at the schema and leaves the judgement where it belongs — with the named human the
 * adjudication requires.
 */
final class SanctionsVocabulary
{
    /*
     * ── What a run amounted to ────────────────────────────────────────────────────────────────
     */

    /** No list could be reached at all: no feed is configured, or the source refused. */
    public const BLOCKED = 'blocked';

    /** A list was reached, but its publication date is unknown or older than the staleness bound. */
    public const STALE = 'stale';

    /** A dated list was really searched. What it found is the count beside this, never this word. */
    public const COMPLETED = 'completed';

    /** @var list<string> */
    public const RUN_OUTCOMES = [self::BLOCKED, self::STALE, self::COMPLETED];

    /** The outcomes that are not a search. A figure may never be drawn from one. */
    public const NOT_A_SEARCH = [self::BLOCKED, self::STALE];

    /**
     * How old a list may be and still be searched against.
     *
     * Thirty days, and it is a judgement rather than a derivation — the major lists publish
     * amendments far more often than that, and a quarter-old list is one a bank would not accept.
     * Declared here so a later session changing it changes one number, and published on every run
     * so a reader can see which bound the run was judged against rather than inferring it.
     */
    public const STALE_AFTER_DAYS = 30;

    /*
     * ── Who or what was screened ──────────────────────────────────────────────────────────────
     *
     * The first four are the entity's own parties, held as dated facts. `counterparty` is anybody
     * else somebody asked about, and `legal_entity` is the company itself.
     */
    public const SUBJECT_SHAREHOLDER = 'shareholder';

    public const SUBJECT_ULTIMATE_BENEFICIAL_OWNER = 'ultimate_beneficial_owner';

    public const SUBJECT_DIRECTOR = 'director';

    public const SUBJECT_BANK = 'bank';

    public const SUBJECT_COUNTERPARTY = 'counterparty';

    public const SUBJECT_LEGAL_ENTITY = 'legal_entity';

    /** @var list<string> */
    public const SUBJECT_KINDS = [
        self::SUBJECT_SHAREHOLDER,
        self::SUBJECT_ULTIMATE_BENEFICIAL_OWNER,
        self::SUBJECT_DIRECTOR,
        self::SUBJECT_BANK,
        self::SUBJECT_COUNTERPARTY,
        self::SUBJECT_LEGAL_ENTITY,
    ];

    /*
     * ── What a human decided about one potential match ────────────────────────────────────────
     */

    /** Nobody has looked at it. The state every match starts and stays in until a person decides. */
    public const PENDING = 'pending';

    /** A named person decided this is the listed party. */
    public const CONFIRMED = 'confirmed';

    /** A named person decided it is not, and said why. */
    public const DISMISSED = 'dismissed';

    /** A named person could not tell, and said so. Not a dismissal, and not a pass. */
    public const INCONCLUSIVE = 'inconclusive';

    /** @var list<string> */
    public const ADJUDICATIONS = [self::PENDING, self::CONFIRMED, self::DISMISSED, self::INCONCLUSIVE];

    /**
     * The adjudications that mean somebody has dealt with this match.
     *
     * `inconclusive` is in it. A person who looked and could not tell has adjudicated the match —
     * what they have not done is clear it, which is why `inconclusive` is not in
     * {@see self::CLEARED}.
     *
     * @var list<string>
     */
    public const DECIDED = [self::CONFIRMED, self::DISMISSED, self::INCONCLUSIVE];

    /**
     * The one adjudication that means this match is not a hit.
     *
     * One value, for the reason {@see RiskVocabulary::IMPOSED_BASES} has
     * one: a "cleared" set that somebody later widens to include `inconclusive` is how an
     * unresolved match ends up inside a clean count.
     *
     * @var list<string>
     */
    public const CLEARED = [self::DISMISSED];

    /**
     * Keys that may never appear among a run's match criteria — R24.11.
     *
     * @var list<string>
     */
    public const PROTECTED_CHARACTERISTICS = [
        'nationality',
        'ethnicity',
        'race',
        'religion',
        'gender',
        'sex',
        'sexual_orientation',
        'political_affiliation',
        'disability',
        'marital_status',
        'tribe',
    ];

    /** @return array<string, array{en: string, ar: string}> */
    public static function outcomeLabels(): array
    {
        return [
            self::COMPLETED => ['en' => 'Compared', 'ar' => 'جرت المقارنة'],
            self::STALE => ['en' => 'The list is too old to rely on', 'ar' => 'القائمة أقدم من أن يُعتمد عليها'],
            self::BLOCKED => ['en' => 'Not compared', 'ar' => 'لم تُجرَ المقارنة'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function subjectLabels(): array
    {
        return [
            self::SUBJECT_SHAREHOLDER => ['en' => 'Shareholder', 'ar' => 'مساهم'],
            self::SUBJECT_ULTIMATE_BENEFICIAL_OWNER => ['en' => 'Beneficial owner', 'ar' => 'مستفيد حقيقي'],
            self::SUBJECT_DIRECTOR => ['en' => 'Director', 'ar' => 'عضو إدارة'],
            self::SUBJECT_BANK => ['en' => 'Bank', 'ar' => 'بنك'],
            self::SUBJECT_COUNTERPARTY => ['en' => 'Customer, supplier or other party', 'ar' => 'عميل أو مورّد أو طرف آخر'],
            self::SUBJECT_LEGAL_ENTITY => ['en' => 'Legal entity', 'ar' => 'كيان قانوني'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> What a person decided about a similar name. */
    public static function adjudicationLabels(): array
    {
        return [
            self::PENDING => ['en' => 'Waiting for a person to decide', 'ar' => 'بانتظار قرار شخص'],
            self::CONFIRMED => ['en' => 'It is the same party', 'ar' => 'هو الطرف نفسه'],
            self::DISMISSED => ['en' => 'It is somebody else', 'ar' => 'هو طرف آخر'],
            self::INCONCLUSIVE => ['en' => 'Cannot be told yet', 'ar' => 'لا يمكن الجزم بعد'],
        ];
    }

    /** Whether a run outcome is one a figure may be drawn from. */
    public static function isASearch(string $outcome): bool
    {
        return $outcome === self::COMPLETED;
    }

    /**
     * The protected characteristics present among a set of criteria keys.
     *
     * Returned rather than asserted, so a caller can name every offending key in one refusal
     * instead of making whoever configured the run discover them one at a time.
     *
     * @param  array<string, mixed>  $criteria
     * @return list<string>
     */
    public static function protectedCharacteristicsIn(array $criteria): array
    {
        $offending = array_values(array_intersect(
            array_map(strval(...), array_keys($criteria)),
            self::PROTECTED_CHARACTERISTICS,
        ));

        sort($offending);

        return $offending;
    }
}

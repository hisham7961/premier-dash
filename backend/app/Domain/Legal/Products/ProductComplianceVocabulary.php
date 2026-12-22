<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

/**
 * The words a product's market compliance file is written in — V4 §16, built once.
 *
 * §16's closing sentence is the owner's own: *"المنتج الواحد قد يكون ملتزماً في دولة وغير مكتمل
 * التسجيل في دولة أخرى"* — one product may be compliant in one country and incompletely registered
 * in another. Every list below exists to keep that sentence sayable, and in particular to keep
 * **three different kinds of nothing** apart, which a single `is_compliant` boolean would merge:
 *
 * - Nobody has researched this product in this market.
 * - Somebody has, and there is no registration.
 * - There is a registration and it is not in force.
 *
 * §35 is explicit that the first of those is not the second — *"unknown is not compliant and
 * missing is not zero — an unresearched product-market must read as unresearched, never as
 * compliant"* — and the first is the one a schema most easily loses, because the absence of a row
 * looks exactly like a researched absence.
 *
 * ## Why this is a vocabulary class and not three enums
 *
 * The same reason `RiskVocabulary` is one: a second list of market
 * statuses in a controller or a client is two screens disagreeing about whether a product may be
 * sold, and an owner deciding what to do about the difference. §16's own prohibition — *"shared
 * engines are reused or extended, never duplicated"* — says it for the engines; it holds for the
 * words as well.
 */
final class ProductComplianceVocabulary
{
    /*
     * ── The commercial role the file is held under (R16.6) ─────────────────────────────────────
     *
     * Part of the profile's key, not a property of it. The same legal person can be the importer in
     * one market and the distributor in another for the same product, and the duties that attach
     * differ: a manufacturer registers a product, an importer holds an import permit, a distributor
     * may hold neither. A file keyed without the role would have to pick one set of duties and
     * present it as the product's position in that market.
     */
    public const MANUFACTURER = 'manufacturer';

    public const IMPORTER = 'importer';

    public const DISTRIBUTOR = 'distributor';

    /** The party a regulator corresponds with where the holder is not established in the market. */
    public const AUTHORISED_REPRESENTATIVE = 'authorised_representative';

    /** @var list<string> */
    public const ROLES = [
        self::MANUFACTURER, self::IMPORTER, self::DISTRIBUTOR, self::AUTHORISED_REPRESENTATIVE,
    ];

    /*
     * ── Whether anybody has looked (R16.2, R16.18) ─────────────────────────────────────────────
     *
     * The column §35's rule rests on. A profile row can exist because somebody opened the screen
     * and because somebody researched the market, and those are not the same claim — so the claim
     * is a column rather than an inference from what else the row holds.
     */
    public const NOT_RESEARCHED = 'not_researched';

    /** Somebody has established what this market requires, and recorded what is held against it. */
    public const RESEARCHED = 'researched';

    /**
     * Researched, and the market needs no registration for this product in this role.
     *
     * Distinct from `researched` because it is the one case where *no registration record* is the
     * complete and correct answer. Without it, a market that genuinely requires nothing is
     * indistinguishable from one nobody has filed in — and the honest reading of the second is not
     * the first.
     */
    public const NO_REGISTRATION_REQUIRED = 'no_registration_required';

    /** @var list<string> */
    public const RESEARCH_STATES = [self::NOT_RESEARCHED, self::RESEARCHED, self::NO_REGISTRATION_REQUIRED];

    /*
     * ── What a recorded compliance document is (R16.2, R16.4, R16.11) ──────────────────────────
     *
     * Three subjects, one table, and the reason is that all three are the same *shape*: a number,
     * an issuing authority, a validity window and a decision. §16 asks that a licence be listed
     * distinctly from a registration, which a kind column answers; what it does not ask is for
     * three tables whose columns would be identical.
     *
     * The site/factory certificate of R16.5 is deliberately NOT here. Its subject is a
     * manufacturing facility and its operator, not the product — it covers every product made on
     * that line — so putting it on a product-market row would duplicate one certificate per
     * product and leave nothing able to answer "which certificate covers this site".
     */
    public const MARKET_REGISTRATION = 'market_registration';

    /** A licence to market, which several markets require *in addition* to the registration. */
    public const HEALTH_LICENCE = 'health_licence';

    /** Conformity against a named standard or technical regulation — CE, GSO, halal. */
    public const CONFORMITY_CERTIFICATE = 'conformity_certificate';

    /** @var list<string> */
    public const RECORD_KINDS = [self::MARKET_REGISTRATION, self::HEALTH_LICENCE, self::CONFORMITY_CERTIFICATE];

    /*
     * ── Where a recorded document stands with the authority (R16.2) ────────────────────────────
     *
     * §16 names six and this is those six. `not_submitted` is a recorded decision not to file, or a
     * file being prepared; it is not the absence of a row, which is what the research state above
     * distinguishes.
     */
    public const NOT_SUBMITTED = 'not_submitted';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const SUSPENDED = 'suspended';

    public const EXPIRED = 'expired';

    public const WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const RECORD_STATUSES = [
        self::NOT_SUBMITTED, self::SUBMITTED, self::APPROVED, self::SUSPENDED, self::EXPIRED, self::WITHDRAWN,
    ];

    /**
     * The one recorded status that can carry a market (R16.18).
     *
     * Named rather than compared inline, because *"no status may read as legally marketable unless
     * an approved registration/licence record with evidence supports it"* is a sentence that has to
     * be true of every reader of this schema, and a second `=== 'approved'` somewhere else is how
     * it stops being.
     */
    public static function isDecidedInFavour(string $status): bool
    {
        return $status === self::APPROVED;
    }

    /*
     * ── What the product's position in a market is (R16.18) ───────────────────────────────────
     *
     * The closed vocabulary {@see MarketStatus} answers in. Read {@see self::permitsMarketing()}
     * before adding one: a status added here and not reasoned about there is a status that reads
     * as neither marketable nor not, which is the right default and still worth knowing about.
     */
    public const STATUS_NOT_RESEARCHED = 'not_researched';

    /** Researched, and nothing is recorded against the market at all. */
    public const STATUS_NO_RECORD_HELD = 'no_record_held';

    /** A registration is with the authority and undecided. Not a refusal and not an approval. */
    public const STATUS_IN_PROGRESS = 'registration_in_progress';

    /**
     * Something is approved and something recorded breaks the chain.
     *
     * The owner's *"غير مكتمل التسجيل"*. It is reached only from recorded facts — a lapsed validity
     * window, or an approval granted against a formulation or label version the product no longer
     * carries. It is never reached by this platform deciding that a market *requires* a document
     * nobody recorded: that would be inventing a legal obligation, which the owner's standing rules
     * forbid outright, and which no approved rule in this installation yet states.
     */
    public const STATUS_INCOMPLETE = 'registration_incomplete';

    public const STATUS_SUSPENDED = 'registration_suspended';

    public const STATUS_WITHDRAWN = 'registration_withdrawn';

    /** An approved, in-force registration against the formulation and label the product carries. */
    public const STATUS_REGISTERED = 'registered';

    /** Researched, and the market requires no registration for this product in this role. */
    public const STATUS_NO_REGISTRATION_REQUIRED = 'no_registration_required';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_NOT_RESEARCHED,
        self::STATUS_NO_RECORD_HELD,
        self::STATUS_IN_PROGRESS,
        self::STATUS_INCOMPLETE,
        self::STATUS_SUSPENDED,
        self::STATUS_WITHDRAWN,
        self::STATUS_REGISTERED,
        self::STATUS_NO_REGISTRATION_REQUIRED,
    ];

    /**
     * Whether this status says the product may lawfully be marketed in this market.
     *
     * Written as a positive test of the two statuses that say so, never as `!== not_researched` or
     * any other negative, for the reason `SetCompleteness::isClosed()`
     * gives at length: a status added later and not reasoned about must fall to the side that
     * withholds the claim, not to the side that makes it.
     *
     * `no_registration_required` is in the list and is the one that deserves a second look. It says
     * a person researched the market and recorded that nothing is needed — a positive finding with
     * an author, not an absence — and withholding marketability from it would make a correctly
     * researched market read the same as an unresearched one, which is §35's complaint in reverse.
     */
    public static function permitsMarketing(string $status): bool
    {
        return in_array($status, [self::STATUS_REGISTERED, self::STATUS_NO_REGISTRATION_REQUIRED], true);
    }

    public static function isAStatus(string $status): bool
    {
        return in_array($status, self::STATUSES, true);
    }

    /*
     * ── A market nobody has opened a file for ─────────────────────────────────────────────────
     *
     * Not one of the statuses above, because those are answers about a file and here there is none.
     * It is the default for every product in every market, and it never permits marketing:
     * {@see self::permitsMarketing()} is a positive test and does not name it.
     */
    public const NOT_RECORDED = 'not_recorded';

    /*
     * ── What a certificate says about a manufacturing site ────────────────────────────────────
     */
    public const GOOD_MANUFACTURING_PRACTICE = 'good_manufacturing_practice';

    public const QUALITY_MANAGEMENT = 'quality_management';

    public const FACTORY_LICENCE = 'factory_licence';

    public const HALAL_SITE = 'halal_site';

    public const OTHER_SITE_CERTIFICATE = 'other';

    /** @var list<string> */
    public const SITE_CERTIFICATE_KINDS = [
        self::GOOD_MANUFACTURING_PRACTICE, self::QUALITY_MANAGEMENT, self::FACTORY_LICENCE,
        self::HALAL_SITE, self::OTHER_SITE_CERTIFICATE,
    ];

    /**
     * What a label can be recorded as showing.
     *
     * Closed, because a rule that requires an element and a person who recorded one have to be
     * using the same word. Free text on both sides would report a missing "expiry date" on a label
     * that shows a "best before".
     *
     * @var list<string>
     */
    public const LABEL_ELEMENTS = [
        'product_name', 'manufacturer', 'importer', 'authorised_representative', 'country_of_origin',
        'ingredients', 'net_quantity', 'batch_number', 'production_date', 'expiry_date',
        'directions_for_use', 'warnings', 'storage_conditions', 'registration_number',
        'conformity_mark', 'nutrition_facts', 'allergens', 'age_limit', 'contact_details',
    ];

    /*
     * ── What a market's rules make of a marketing claim ───────────────────────────────────────
     */
    public const CLAIM_NOT_RESEARCHED = 'not_researched';

    public const CLAIM_PERMITTED = 'permitted';

    public const CLAIM_PROHIBITED = 'prohibited';

    public const CLAIM_REQUIRES_SUBSTANTIATION = 'requires_substantiation';

    /** @var list<string> */
    public const CLAIM_VERDICTS = [
        self::CLAIM_NOT_RESEARCHED, self::CLAIM_PERMITTED, self::CLAIM_PROHIBITED,
        self::CLAIM_REQUIRES_SUBSTANTIATION,
    ];

    /**
     * What stands between a product and a border.
     *
     * @var list<string>
     */
    public const IMPORT_RESTRICTION_KINDS = [
        ProductRequirement::PROHIBITED, ProductRequirement::RESTRICTED,
        ProductRequirement::QUOTA, ProductRequirement::PRE_IMPORT_APPROVAL,
    ];
}

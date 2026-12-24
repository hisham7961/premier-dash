<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

/**
 * The words a cross-border question is asked and answered in.
 *
 * Every question has three possible states and no fourth. `determined` needs an approved rule and
 * the recorded facts it asks for; `undetermined` says a fact or a rule is missing and names it;
 * `review_required` says a person with the standing to do so has to decide. None of them is a
 * liability, and only the first is an answer.
 */
final class CrossBorderVocabulary
{
    /** What is supplied. The mirror knows goods from a service and nothing finer. */
    public const GOODS = 'goods';

    public const SERVICE = 'service';

    public const ELECTRONICALLY_SUPPLIED = 'electronically_supplied';

    /** @var list<string> */
    public const SUPPLY_KINDS = [self::GOODS, self::SERVICE, self::ELECTRONICALLY_SUPPLIED];

    /** A record is about something supplied, or about data that is held in one country and sent to another. */
    public const SUPPLY = 'supply';

    public const DATA_TRANSFER = 'data_transfer';

    /** @var list<string> */
    public const RECORD_KINDS = [self::SUPPLY, self::DATA_TRANSFER];

    /** @var list<string> */
    public const DATA_CATEGORIES = ['personal', 'sensitive_personal', 'not_personal'];

    /** Read from the recorded countries, never from who the customer seems to be. */
    public const IMPORT = 'import';

    public const EXPORT = 'export';

    public const DOMESTIC = 'domestic';

    /** Goods that move, or a service supplied, between two countries neither of which is ours. */
    public const BETWEEN_OTHER_COUNTRIES = 'between_other_countries';

    public const UNDETERMINED_DIRECTION = 'undetermined';

    /** @var list<string> */
    public const DIRECTIONS = [
        self::EXPORT, self::IMPORT, self::DOMESTIC, self::BETWEEN_OTHER_COUNTRIES, self::UNDETERMINED_DIRECTION,
    ];

    /** @var list<string> */
    public const PRESENCE_KINDS = [
        'office', 'warehouse', 'factory', 'retail_outlet', 'project_site', 'personnel', 'agent', 'server',
    ];

    /** @var list<string> */
    public const PAYMENT_KINDS = ['dividend', 'interest', 'royalty', 'service_fee'];

    /** The questions an approved rule may answer. */
    public const PLACE_OF_SUPPLY = 'place_of_supply';

    public const CUSTOMS_AND_ORIGIN = 'customs_and_origin';

    public const PERMANENT_ESTABLISHMENT = 'permanent_establishment';

    public const DATA_TRANSFER_BASIS = 'data_transfer_basis';

    public const TRANSFER_PRICING = 'transfer_pricing';

    /**
     * Whether a sale that falls under a registration in another country is also among those taxed at home.
     *
     * Asked of the law of the entity's own country and of no other, and worked out for a period, so no
     * answer is kept for a document.
     */
    public const SALE_ABROAD = 'sale_under_a_registration_abroad';

    public const STAYS_AT_HOME = 'stays_in_the_home_base';

    public const LEAVES_HOME = 'leaves_the_home_base';

    /**
     * Where an entity stands in a country's tax law. A rule may indicate each of these from what is on
     * record, and none may settle one, in either direction: that is a qualified person's conclusion.
     */
    public const RESIDENCE = 'tax_residence';

    public const ECONOMIC_NEXUS = 'economic_nexus';

    /** Whether a supplier may claim the rate its country's treaty gives. */
    public const TREATY_ENTITLEMENT = 'treaty_entitlement';

    /** @var list<string> */
    public const STANDING = [self::RESIDENCE, self::ECONOMIC_NEXUS, self::TREATY_ENTITLEMENT];

    /**
     * What a rule may answer to each question.
     *
     * A place of supply is answered with *which recorded country it is*, not with a country: the
     * rule states the principle and the record states the fact, so one rule cannot silently name a
     * country the supply never touched.
     *
     * @var array<string, list<string>>
     */
    public const ANSWERS = [
        self::PLACE_OF_SUPPLY => ['supplier_country', 'customer_country', 'dispatch_country', 'destination_country'],
        self::CUSTOMS_AND_ORIGIN => ['document_required', 'restricted', 'prohibited', 'no_formality'],
        self::PERMANENT_ESTABLISHMENT => ['exposure_indicated', 'no_exposure'],
        self::DATA_TRANSFER_BASIS => ['permitted', 'permitted_with_safeguards', 'prohibited'],
        self::TRANSFER_PRICING => ['documentation_required', 'no_documentation_required'],
        self::RESIDENCE => ['residence_indicated', 'no_residence_indicated'],
        self::ECONOMIC_NEXUS => ['nexus_indicated', 'no_nexus_indicated'],
        self::TREATY_ENTITLEMENT => ['entitlement_indicated', 'no_entitlement_indicated'],
        self::SALE_ABROAD => [self::STAYS_AT_HOME, self::LEAVES_HOME],
    ];

    /** @var list<string> */
    public const QUESTIONS = [
        self::PLACE_OF_SUPPLY, self::CUSTOMS_AND_ORIGIN, self::PERMANENT_ESTABLISHMENT,
        self::DATA_TRANSFER_BASIS, self::TRANSFER_PRICING,
        self::RESIDENCE, self::ECONOMIC_NEXUS, self::TREATY_ENTITLEMENT, self::SALE_ABROAD,
    ];

    /** Asked of a rate and a treaty together, so its answer is a figure and not one of the words above. */
    public const WITHHOLDING = 'withholding';

    /** @var list<string> the questions an answer is kept for */
    public const DETERMINED_QUESTIONS = [
        self::PLACE_OF_SUPPLY, self::CUSTOMS_AND_ORIGIN, self::PERMANENT_ESTABLISHMENT,
        self::DATA_TRANSFER_BASIS, self::WITHHOLDING,
        self::RESIDENCE, self::ECONOMIC_NEXUS, self::TREATY_ENTITLEMENT,
    ];

    /** What an answer is about: a document in the books, a class of them, a country, or a payment. */
    public const ABOUT_AN_INVOICE = 'invoice';

    public const ABOUT_A_CROSSING = 'crossing';

    public const ABOUT_A_COUNTRY = 'country';

    public const ABOUT_A_PAYMENT = 'payment';

    /** A supplier in the books, by its row in the mirror. */
    public const ABOUT_A_SUPPLIER = 'supplier';

    /** @var list<string> */
    public const DETERMINED_SUBJECTS = [
        self::ABOUT_AN_INVOICE, self::ABOUT_A_CROSSING, self::ABOUT_A_COUNTRY, self::ABOUT_A_PAYMENT, self::ABOUT_A_SUPPLIER,
    ];

    /** What a qualified person may conclude where the question is theirs to answer. No rule may. */
    public const ESTABLISHED = 'established';

    public const NOT_ESTABLISHED = 'not_established';

    /** @var list<string> */
    public const CONCLUSIONS = [self::ESTABLISHED, self::NOT_ESTABLISHED];

    /** Answers that say nothing until the rule names the document or the safeguard. */
    public const NAMED_ANSWERS = ['document_required', 'permitted_with_safeguards'];

    public const DETERMINED = 'determined';

    public const UNDETERMINED = 'undetermined';

    public const REVIEW_REQUIRED = 'review_required';

    /** @var list<string> */
    public const STATUSES = [self::DETERMINED, self::UNDETERMINED, self::REVIEW_REQUIRED];

    /** On what footing a counterparty is a related party. */
    public const COMMON_OWNERSHIP = 'common_ownership';

    public const CONTROL = 'control';

    public const COMMON_KEY_MANAGEMENT = 'common_key_management';

    public const GROUP_MEMBERSHIP = 'group_membership';

    /** @var list<string> */
    public const RELATED_PARTY_BASES = [
        self::COMMON_OWNERSHIP, self::CONTROL, self::COMMON_KEY_MANAGEMENT, self::GROUP_MEMBERSHIP,
    ];

    /** What two related parties can have agreed between them. */
    public const LOAN = 'loan';

    public const SHARED_EXPENSE = 'shared_expense';

    public const MANAGEMENT_FEE = 'management_fee';

    public const ROYALTY = 'royalty';

    public const DIVIDEND = 'dividend';

    /** @var list<string> */
    public const ARRANGEMENT_KINDS = [
        self::LOAN, self::SHARED_EXPENSE, self::MANAGEMENT_FEE, self::ROYALTY, self::DIVIDEND,
    ];

    /** Which payment each arrangement gives rise to, for the withholding question. */
    public const PAYMENT_OF = [
        self::LOAN => 'interest',
        self::MANAGEMENT_FEE => 'service_fee',
        self::ROYALTY => 'royalty',
        self::DIVIDEND => 'dividend',
    ];

    /** @var list<string> */
    public const ALLOCATION_BASES = ['headcount', 'revenue', 'usage', 'fixed_key'];

    /** What a piece of evidence proves, so that a contract is never mistaken for a benchmark. */
    public const EVIDENCE_CONTRACT = 'contract';

    public const EVIDENCE_RATE_BENCHMARK = 'rate_benchmark';

    public const EVIDENCE_SERVICE_RENDERED = 'service_rendered';

    public const EVIDENCE_ALLOCATION_BASIS = 'allocation_basis';

    public const EVIDENCE_INVOICE = 'invoice';

    public const EVIDENCE_SETTLEMENT = 'settlement';

    public const EVIDENCE_OTHER = 'other';

    /** @var list<string> */
    public const EVIDENCE_PURPOSES = [
        self::EVIDENCE_CONTRACT, self::EVIDENCE_RATE_BENCHMARK, self::EVIDENCE_SERVICE_RENDERED,
        self::EVIDENCE_ALLOCATION_BASIS, self::EVIDENCE_INVOICE, self::EVIDENCE_SETTLEMENT, self::EVIDENCE_OTHER,
    ];

    /** The pricing methods a workpaper may say it used. Which one a country accepts is a rule's to say. */
    public const PRICING_METHODS = [
        'comparable_uncontrolled_price', 'resale_price', 'cost_plus', 'transactional_net_margin',
        'profit_split', 'other',
    ];

    /** A treaty version is drafted, checked against the official text, and then put in force. */
    public const TREATY_DRAFT = 'draft';

    public const TREATY_VERIFIED = 'verified';

    public const TREATY_ACTIVE = 'active';

    public const TREATY_SUPERSEDED = 'superseded';

    public const TREATY_WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const TREATY_STATES = [
        self::TREATY_DRAFT, self::TREATY_VERIFIED, self::TREATY_ACTIVE, self::TREATY_SUPERSEDED, self::TREATY_WITHDRAWN,
    ];

    /** The states a rate may be read in. A superseded version still answers for its own period. */
    public const TREATY_GOVERNS = [self::TREATY_ACTIVE, self::TREATY_SUPERSEDED];

    /** @var list<string> */
    public const RELIEF_METHODS = ['credit', 'exemption'];

    /** What is recorded about the other side because a reduced rate depends on it. */
    public const TAX_RESIDENCY = 'tax_residency';

    public const BENEFICIAL_OWNER = 'beneficial_owner';

    /** @var list<string> */
    public const PARTY_FACTS = [self::TAX_RESIDENCY, self::BENEFICIAL_OWNER];

    /** Two entities may be read side by side only while this is in force. */
    public const RELATIONSHIP_REQUESTED = 'requested';

    public const RELATIONSHIP_IN_FORCE = 'in_force';

    public const RELATIONSHIP_REVOKED = 'revoked';

    /** @var list<string> */
    public const RELATIONSHIP_STATES = [
        self::RELATIONSHIP_REQUESTED, self::RELATIONSHIP_IN_FORCE, self::RELATIONSHIP_REVOKED,
    ];

    /** The side that lends, serves, licenses or distributes, and the side that pays for it. */
    public const PROVIDER = 'provider';

    public const RECEIVER = 'receiver';

    /** @var list<string> */
    public const SIDES = [self::PROVIDER, self::RECEIVER];

    public const OURS = 'ours';

    public const THEIRS = 'theirs';

    /** @var list<string> */
    public const EVIDENCE_SIDES = [self::OURS, self::THEIRS];

    /** @var list<string> how many days a year of interest has, as the agreement states it */
    public const DAY_COUNTS = ['actual_365', 'actual_360', 'thirty_360'];

    /** @var list<string> */
    public const PRICE_BASES = ['fixed', 'cost_plus', 'share_of_revenue', 'share_of_sales'];

    public const DRAW = 'draw';

    public const REPAYMENT = 'repayment';

    public const POOLED_COST = 'pooled_cost';

    /** What the percentage is taken of: the cost behind a fee, or the sales behind a royalty. */
    public const PRICE_BASE = 'price_base';

    /** A fee agreed as an amount. */
    public const FIXED_FEE = 'fixed_fee';

    /** @var list<string> */
    public const ENTRY_KINDS = [self::DRAW, self::REPAYMENT, self::POOLED_COST, self::PRICE_BASE, self::FIXED_FEE];

    /** What may be recorded under each arrangement. A dividend is one event and has no entries. */
    public const ENTRIES_OF = [
        self::LOAN => [self::DRAW, self::REPAYMENT],
        self::SHARED_EXPENSE => [self::POOLED_COST],
        self::MANAGEMENT_FEE => [self::PRICE_BASE, self::FIXED_FEE],
        self::ROYALTY => [self::PRICE_BASE, self::FIXED_FEE],
        self::DIVIDEND => [],
    ];

    /**
     * The paper without which an arrangement is somebody's word.
     *
     * A contract says what was agreed. It does not say that the rate is one a stranger would have
     * paid, that a service was rendered or how a share was counted, and each of those is asked for
     * by name.
     */
    public const EVIDENCE_NEEDED = [
        self::LOAN => [self::EVIDENCE_CONTRACT, self::EVIDENCE_RATE_BENCHMARK],
        self::SHARED_EXPENSE => [self::EVIDENCE_CONTRACT, self::EVIDENCE_ALLOCATION_BASIS],
        self::MANAGEMENT_FEE => [self::EVIDENCE_CONTRACT, self::EVIDENCE_SERVICE_RENDERED],
        self::ROYALTY => [self::EVIDENCE_CONTRACT, self::EVIDENCE_RATE_BENCHMARK],
        self::DIVIDEND => [self::EVIDENCE_CONTRACT],
    ];

    /** Goods and services traded between related parties are priced too, with no arrangement behind them. */
    public const WORKPAPER_CATEGORIES = [
        'goods', 'services', self::LOAN, self::SHARED_EXPENSE, self::MANAGEMENT_FEE, self::ROYALTY,
    ];

    public const WORKPAPER_DRAFT = 'draft';

    public const WORKPAPER_APPROVED = 'approved';

    public const WORKPAPER_SUPERSEDED = 'superseded';

    /** @var list<string> */
    public const WORKPAPER_STATES = [self::WORKPAPER_DRAFT, self::WORKPAPER_APPROVED, self::WORKPAPER_SUPERSEDED];

    /**
     * What is wrong with a rule's answer to one of these questions, or an empty list.
     *
     * @param  array<string, mixed>  $outcome
     * @return list<string>
     */
    public static function problemsWithTreatment(array $outcome): array
    {
        $question = $outcome['question'] ?? null;
        $answer = $outcome['answer'] ?? null;

        if (! is_string($question) || ! isset(self::ANSWERS[$question]) || ! is_string($answer)) {
            return [];
        }

        if (! in_array($answer, self::ANSWERS[$question], true)) {
            return ['an_answer_this_question_does_not_have:'.$question];
        }

        return in_array($answer, self::NAMED_ANSWERS, true) && ($outcome['names'] ?? null) === null
            ? ['needs_a_name:'.$answer]
            : [];
    }
}

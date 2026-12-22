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
    ];

    /** @var list<string> */
    public const QUESTIONS = [
        self::PLACE_OF_SUPPLY, self::CUSTOMS_AND_ORIGIN, self::PERMANENT_ESTABLISHMENT,
        self::DATA_TRANSFER_BASIS, self::TRANSFER_PRICING,
    ];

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

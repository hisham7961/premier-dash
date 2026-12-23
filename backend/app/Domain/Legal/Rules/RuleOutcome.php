<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\LimitCurrency;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Products\ProductRequirement;
use App\Domain\Legal\Tax\DoubleTaxRelief;
use App\Domain\Legal\Tax\ProfitDivision;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use Brick\Math\BigDecimal;

/**
 * What follows when a rule holds, and the shape each kind of rule may say it in.
 *
 * The expression answers *whether*; the outcome says *what* — the threshold amount, the rate, the
 * due date, the retention period. Keeping them apart is what lets §7's engine be deterministic about
 * the first and literal about the second: there is no arithmetic in an expression and no condition in
 * an outcome, so a figure is always something a reviewer approved against a cited text rather than
 * something the engine worked out.
 *
 * ## Every figure is exact, carries a unit, and names its period
 *
 * §7 asks for "exact decimal arithmetic, explicit periods and units", and the handoff for exact
 * decimals rather than floats. So a monetary or proportional figure here is a decimal **string** with
 * a declared unit, a float is refused outright, and a figure measured over time names the period it
 * is measured over. `375000` alone is not an outcome; `375000` in `currency:AED` over
 * `rolling_12_months` is.
 *
 * ## Why the field table is closed
 *
 * An outcome with free-form keys is a place to put a figure nobody validated, and §35 forbids exactly
 * that. Each kind below names the fields it may carry and no others, so an importer or a model
 * proposal that invents `estimated_rate` is refused rather than stored and quietly displayed.
 *
 * A rule that needs a shape this table does not have is a rule this table should grow for, in a
 * commit a reviewer reads — not a rule that smuggles the shape through as a note.
 */
final class RuleOutcome
{
    /**
     * The shape of a rule key, wherever one is written.
     *
     * A readable dotted identifier: `vat.return`, `vat.return.due`. Lives here rather than in
     * `LegalRuleRegistry` because a `dated_by` field holds one and this class validates it, and two
     * regexes for one identifier would eventually disagree about which keys are legal — with the
     * registry accepting a key the outcome then refuses, or the reverse.
     */
    public const KEY_SHAPE = '/^[a-z][a-z0-9_]*(\\.[a-z][a-z0-9_]*){1,5}$/';

    /** The rule kinds, matching `legal_rules_kind_known` in the migration. */
    public const APPLICABILITY = 'applicability';

    public const REGISTRATION_THRESHOLD = 'registration_threshold';

    public const RATE = 'rate';

    public const EXEMPTION = 'exemption';

    public const DUE_DATE = 'due_date';

    public const PENALTY = 'penalty';

    /**
     * A kind of cost a tax on profit may be reduced by, and what has to be shown for it.
     *
     * It makes a cost one that somebody should look at. Whether a cost is deducted is never decided
     * here, so the outcome has no figure that could decide it.
     */
    public const DEDUCTIBLE_COST = 'deductible_cost';

    public const FILING_REQUIREMENT = 'filing_requirement';

    public const RECORD_KEEPING = 'record_keeping';

    /** What a market asks of a product: a document, a label element, a limit on an ingredient. */
    public const PRODUCT_REQUIREMENT = 'product_requirement';

    /** What a country makes of a supply, a presence or a transfer that crosses its border. */
    public const CROSS_BORDER_TREATMENT = 'cross_border_treatment';

    /**
     * How long a loss may be carried, and how much of a later profit it may absorb — V4 §10, R10.17.
     *
     * Both are a law's to state and laws differ on both, so the loss schedule has no default for
     * either. "No expiry, no ceiling" assumed where no rule said so would carry a relief past the
     * year it lapsed and claim it in full, which understates the tax owed. Where no approved rule of
     * this kind is in force the schedule stops and says that.
     */
    public const LOSS_RELIEF = 'loss_relief';

    /**
     * How much of a company has to be represented for its owners to decide anything, and how long
     * before the day they have to be told.
     *
     * A law's to state, and different for an ordinary meeting and an extraordinary one. Without an
     * approved rule of this kind a meeting's quorum is unknown, whoever was in the room.
     */
    public const MEETING_QUORUM = 'meeting_quorum';

    /**
     * One form a company may take in a place, and what the law asks of whoever owns it.
     *
     * A field left out is something the rule does not say. It is never read as "no limit": a place
     * whose ceiling on foreign ownership nobody looked up is not a place without one.
     */
    public const ENTITY_FORM = 'entity_form';

    /** A duty that starts with something happening, and not with a period ending. */
    public const EVENT_DUTY = 'event_duty';

    /** How often a licence is renewed, and how long before or after its last day. */
    public const RENEWAL_CYCLE = 'renewal_cycle';

    /**
     * How much of a profit a place taxes, where the business is in more than one.
     *
     * Two states that each tax a profit divide it by a law, and laws differ. Without an approved
     * rule of this kind no part of a profit is given to either of them.
     */
    public const PROFIT_DIVISION = 'profit_division';

    /**
     * What a place does about a profit that another country has taxed as well: it leaves the profit out,
     * or it takes the tax paid there off its own. A treaty names the way, and a law says how it is
     * worked out. Without an approved rule of this kind nothing here works it out.
     */
    public const DOUBLE_TAX_RELIEF = 'double_tax_relief';

    /** @var list<string> */
    public const KINDS = [
        self::APPLICABILITY, self::REGISTRATION_THRESHOLD, self::RATE, self::EXEMPTION,
        self::DEDUCTIBLE_COST,
        self::DUE_DATE, self::PENALTY, self::FILING_REQUIREMENT, self::RECORD_KEEPING,
        self::PRODUCT_REQUIREMENT, self::CROSS_BORDER_TREATMENT, self::LOSS_RELIEF, self::MEETING_QUORUM,
        self::ENTITY_FORM, self::EVENT_DUTY, self::RENEWAL_CYCLE, self::PROFIT_DIVISION, self::DOUBLE_TAX_RELIEF,
    ];

    /**
     * The periods a figure may be measured over, or a filing may repeat on.
     *
     * A closed vocabulary rather than free text, because "annually" and "yearly" and "per year" in
     * three packs are three strings nothing can group, and a coverage report that cannot group them
     * reports three regimes where there is one.
     *
     * A law that looks back over some other number of months than twelve is written the same way as
     * the one that does: `rolling_6_months`, `rolling_24_months`. One spelling for each length, so
     * two packs that mean the same window still say the same word. {@see self::isPeriod()} knows both.
     *
     * A `quarter` is one of the calendar's and a `fiscal_quarter` one of the company's own financial
     * year. A law that means the one and is written down as the other dates every return wrongly.
     *
     * @var list<string>
     */
    public const PERIODS = [
        'day', 'month', 'quarter', 'half_year', 'year',
        'rolling_12_months', 'calendar_year', 'fiscal_year', 'fiscal_quarter', 'fiscal_half_year', 'since_inception', 'per_transaction',
    ];

    /** The longest a window may look back, in months. A longer one is a mistyped number. */
    public const LONGEST_WINDOW = 120;

    /**
     * What a due date is counted from.
     *
     * A due date with no anchor is a date this platform would have to guess the meaning of, and §9's
     * deadlines are the one place a guess becomes a missed filing.
     *
     * @var list<string>
     */
    public const ANCHORS = [
        'period_end', 'period_start', 'financial_year_end', 'event_date',
        'registration_date', 'notice_date', 'invoice_date', 'incorporation_date', 'fixed_date',
    ];

    /**
     * The kinds of cost a rule may speak about.
     *
     * They are the kinds a company sorts its expense accounts into, because a rule about any other
     * would match nothing it has posted. The business module holds that list and may not be asked
     * from here, so a test holds the two to each other.
     *
     * @var list<string>
     */
    public const COSTS = [
        'operating', 'administrative', 'legal_and_compliance', 'selling_and_marketing', 'payroll', 'hosting_and_software',
        'rent', 'logistics', 'utilities', 'financial', 'direct_costs', 'depreciation', 'other',
    ];

    /** A date that falls on a day off waits for the next day people work. */
    public const NEXT_WORKING_DAY = 'next_working_day';

    /** A date that falls on a day off is brought forward to the last day people work before it. */
    public const PREVIOUS_WORKING_DAY = 'previous_working_day';

    /**
     * What a law does with a date that falls on a day off, where it says.
     *
     * Laws differ, and some say nothing, so an absent field is not one of these: the date then stays
     * where it is and the calendar asks somebody to look.
     *
     * @var list<string>
     */
    public const DAY_OFF_MOVES = [self::NEXT_WORKING_DAY, self::PREVIOUS_WORKING_DAY];

    /** A loss is good for the period it arose in and no other. */
    public const CARRY_NONE = 'none';

    /** A loss may be used for a stated number of years after the one it arose in. */
    public const CARRY_YEARS = 'years';

    /** A loss may be used until there is nothing left of it. */
    public const CARRY_INDEFINITE = 'indefinite';

    /**
     * How a law limits carrying a loss forward.
     *
     * A word and not a number, because "for ever" is an answer some laws give and no number of
     * years says it. A field that could hold only years would be left empty for those, and an empty
     * field is also what a curator who did not know leaves.
     *
     * @var list<string>
     */
    public const CARRY_TERMS = [self::CARRY_NONE, self::CARRY_YEARS, self::CARRY_INDEFINITE];

    /** A period that has begun is charged in full. */
    public const PART_IN_FULL = 'counts_in_full';

    /** A period is charged once it has ended. */
    public const PART_NOT_COUNTED = 'does_not_count';

    /** A part is charged for its days, over the number of days the rule gives a period. */
    public const PART_BY_THE_DAY = 'by_the_day';

    /** @var list<string> */
    public const PART_PERIODS = [self::PART_IN_FULL, self::PART_NOT_COUNTED, self::PART_BY_THE_DAY];

    /** A return that was handed in after its day, or not at all. */
    public const LATE_FILING = 'late_filing';

    /** A tax that was paid after its day, or not at all. Interest is one of these. */
    public const LATE_PAYMENT = 'late_payment';

    /** @var list<string> What a penalty on a tax may be for. A law charges the two apart. */
    public const BREACHES = [self::LATE_FILING, self::LATE_PAYMENT];

    /**
     * The periods a part of which can be measured from two dates.
     *
     * @var list<string>
     */
    public const DATED_PERIODS = ['month', 'quarter', 'half_year', 'year'];

    /**
     * The most years a rule may state. Past a century the word is `indefinite`, and a mistyped
     * year is refused here instead of becoming a date nothing can compute.
     */
    private const MOST_YEARS = 100;

    /**
     * kind => field => [type, required]
     *
     * Types: `decimal` (exact string or int, never a float), `integer`, `text` (a short label),
     * `cost_kind` (one of `COSTS`),
     * `unit` (as `RuleInputs::problemsWithUnit()` defines it), `tax_type` (one of `TaxType`'s),
     * `period`, `anchor`, `day_off` (one of `DAY_OFF_MOVES`), `boolean`, `carry_term` (one of
     * `CARRY_TERMS`), `years` (0 to a century),
     * `product_subject` and `product_requirement` (one of `ProductRequirement`'s),
     * `cross_border_question` (one of `CrossBorderVocabulary`'s), `month` (1-12), `day` (1-28, so a
     * date exists in every month of every year), `part_period` (one of `PART_PERIODS`),
     * `breach` (one of `BREACHES`), `period_days` (1-366), `currency` (three capital letters),
     * `price_treatment`, `taxable_base` and `conversion_basis` (one of `RateTerms`'),
     * `relief_treatment` (one of `TaxRelief`'s), `body` (who met, as a recorded decision names them),
     * `form_code` (what a register calls a form of company), `duty_event` (one of `DutyEvent`'s),
     * `renewable` (one of `DutyEvent::RENEWABLE`), `division` and `division_moment` (one of
     * `ProfitDivision`'s), `relief_method`, `credit_limit`, `income_counted` and `limited_for` (one of
     * `DoubleTaxRelief`'s), `rate_share` and `penalty_share` (what a percentage is taken of, in the words
     * of `ShareOf`; others are well formed, and `LegalRuleRegistry` refuses them where a percentage is
     * newly written).
     *
     * @var array<string, array<string, array{0: string, 1: bool}>>
     */
    private const FIELDS = [
        // Nothing. An applicability rule's outcome *is* its answer, and a field here would be a figure
        // riding along on a yes/no — which is how a rate comes to be displayed without ever having
        // been approved as a rate.
        self::APPLICABILITY => [],

        self::DEDUCTIBLE_COST => [
            'tax' => ['tax_type', true],
            // One kind to a rule, so that each is cited and approved on its own.
            'scope' => ['cost_kind', true],
            // What the law wants to see. Required, because a rule that left it out would read as
            // one that asks for nothing. In both languages, because a reader is shown these words.
            'evidence' => ['text', true],
            'evidence_ar' => ['text', true],
            // What it is held to, where the law sets a limit: a share of the cost, or of the profit.
            // Words and not a figure, because nothing here works out what may be deducted.
            'restriction' => ['text', false],
            'restriction_ar' => ['text', false],
        ],

        self::REGISTRATION_THRESHOLD => [
            'amount' => ['decimal', true],
            'unit' => ['unit', true],
            'measured_over' => ['period', true],
            'basis' => ['text', false],
            // Which of this platform's computed figures the threshold is tested against, by its
            // `DerivedFigure` key. Optional: thresholds were storable before that catalogue
            // existed, and a required field would make those rows invalid rather than
            // incomplete. Where it is absent the comparison falls back to the single derived
            // input the rule's own expression reads, and says so — a figure the curator named
            // in the rule is not a guess, but two of them are, and then nothing is compared.
            //
            // Named here rather than inferred from the threshold's unit or its wording, for the
            // reason `dated_by` is named rather than matched on a convention: the first pack
            // whose threshold means taxable supplies while the platform measured total turnover
            // would register a business that does not have to be registered.
            'measures' => ['derived_key', false],
            // At which exchange rate a figure of books kept in another currency is brought into the
            // limit's own, and for which day where the law names one. Left out, the two are not
            // compared: a limit is passed at one day's rate and not at another's.
            'conversion_basis' => ['limit_conversion', false],
            'conversion_day' => ['date', false],
            // Which tax it is a limit of, so that a business near two of them is told which is which.
            // Read off the rule's own name where it is left out.
            'tax' => ['tax_type', false],
            // The `due_date` rule in this pack that says how long there is to register once the
            // limit is passed, named for the reason a filing names its own below. Without one the
            // limit is known and the time allowed is not, which is what a reader is told.
            'dated_by' => ['rule_key', false],
            // Whether a business that passed the limit and fell back under it before it registered has
            // nothing to register for any more. Left out, the rule does not say, and nobody else does.
            'ends_when_below' => ['boolean', false],
        ],

        self::LOSS_RELIEF => [
            // Required, where a rate's is optional. No rule of this kind was written before the
            // field existed, and a relief that does not say which tax it relieves could be read as
            // relieving any of them.
            'tax' => ['tax_type', true],

            // How long it may be carried forward, and for how many years where the answer is years.
            // The two are held together by `problemsWithCombination()`.
            'carry_forward' => ['carry_term', true],
            'carry_forward_years' => ['years', false],

            // Against an *earlier* period's profit. Absent means the law does not allow it.
            'carry_back_years' => ['years', false],

            // The most of a period's profit a carried loss may absorb, as a percentage of it, where
            // 100 is a law that sets no ceiling. Required, and that is the point of the 100: a rule
            // that said nothing would have to be read as unlimited relief, which is the reading
            // that lowers the tax.
            'cap' => ['decimal', true],
            'unit' => ['unit', true],

            'basis' => ['text', false],
        ],

        self::RATE => [
            'rate' => ['decimal', true],
            'unit' => ['unit', true],
            'basis' => ['rate_share', false],
            'applies_per' => ['period', false],
            // Which tax this rate is for, as `TaxType` names them. Optional, because rules
            // already in force were written before this field existed and must not become
            // invalid — `TaxType::of()` recovers the answer from their key, which is where the
            // curator had already said it (`vat.standard`, `withholding.services`).
            //
            // Declared here rather than left to the key for the reason `measures` is declared
            // above: a convention holds until the first pack that does not follow it, and the
            // cost of that one is a withholding rate applied to the sale base — an estimate
            // simply larger than the law asks for, with every rule version cited correctly
            // underneath it.
            'tax' => ['tax_type', false],
            // What the rate is a share of, whether the price already holds the tax, and the
            // currency the tax is worked out in with the day whose exchange rate brings an amount
            // into it. All optional for the reason `tax` is. Where a rule does not say, the
            // ordinary reading is used and the working says that the rule did not.
            'taxable_base' => ['taxable_base', false],
            'price_treatment' => ['price_treatment', false],
            'tax_currency' => ['currency', false],
            'conversion_basis' => ['conversion_basis', false],
        ],

        self::EXEMPTION => [
            'scope' => ['text', true],
            'full' => ['boolean', false],
            'rate' => ['decimal', false],
            'unit' => ['unit', false],
            // Which tax it relieves, and what it does to a sale it covers. An exempt sale and one
            // taxed at nought both bear no tax, and only the second is still a taxable sale: which
            // of the two it is decides what a registration limit counts and what tax on purchases
            // may be recovered, so it is for the rule to say. An exemption that names no treatment
            // may be from a duty and not from a charge.
            'tax' => ['tax_type', false],
            'treatment' => ['relief_treatment', false],
        ],

        self::DUE_DATE => [
            'anchor' => ['anchor', true],
            'offset_days' => ['integer', false],
            'offset_months' => ['integer', false],
            'day_of_month' => ['day', false],
            // The 30th of April and the 31st of May are both this one. In place of a day, never beside one.
            'last_day_of_month' => ['boolean', false],
            'month_of_year' => ['month', false],
            'on_a_day_off' => ['day_off', false],
            'recurs' => ['period', false],
        ],

        self::PENALTY => [
            'amount' => ['decimal', false],
            'rate' => ['decimal', false],
            'unit' => ['unit', false],
            'per' => ['period', false],
            'cap' => ['decimal', false],
            'basis' => ['penalty_share', false],
            // What a part of a period costs, for a charge counted in months or longer: all of one,
            // nothing, or by the day over the number of days stated beside it. Without this the
            // law's answer is not on record, and an estimate is the range between the first two.
            'part_period' => ['part_period', false],
            'period_days' => ['period_days', false],
            // Which tax it is on, and whether it is for filing late or for paying late. A penalty
            // that says neither is shown in its own words and is put against no return.
            'tax' => ['tax_type', false],
            'breach' => ['breach', false],
        ],

        self::FILING_REQUIREMENT => [
            'form' => ['text', true],
            'frequency' => ['period', true],
            // The tax the return is of. With it, what is owed for a period has the day it is due.
            // An annual information return is of none and leaves it out.
            'tax' => ['tax_type', false],
            'channel' => ['text', false],
            'first_period_after_registration' => ['boolean', false],
            // The `due_date` rule in this pack that dates this filing, by its key. Optional: most
            // filing requirements in a pack that has not reached its deadlines yet state none, and a
            // filing with no dating rule is an obligation with no deadline — which is honest.
            //
            // Named here rather than inferred, because the alternative is a convention like
            // "<key>_due" matched at runtime, and the first pack that names a rule `vat_return_due`
            // meaning something else dates every VAT return in the system wrongly. A reviewer
            // approving this filing requirement approves the link with it.
            //
            // The *rule* is named, not a version of it. A deadline moves without the filing
            // requirement changing, so the engine takes whichever version of the named rule is active
            // and in force on the day it runs, and records that version on the obligation.
            'dated_by' => ['rule_key', false],
        ],

        self::MEETING_QUORUM => [
            // Of the whole company, as a percentage.
            'share' => ['decimal', true],
            'unit' => ['unit', true],
            // Left out where the law says one thing for every meeting.
            'body' => ['body', false],
            'notice_days' => ['integer', false],
            'basis' => ['text', false],
        ],

        self::RECORD_KEEPING => [
            'years' => ['integer', false],
            'months' => ['integer', false],
            'from' => ['anchor', false],
            'scope' => ['text', false],
        ],

        self::PRODUCT_REQUIREMENT => [
            'subject' => ['product_subject', true],
            'requirement' => ['product_requirement', true],
            // Which one: the standard, the element, the ingredient, the claim. Not needed where the
            // subject is already the whole of it, as a registration is.
            'names' => ['text', false],
            'limit' => ['decimal', false],
            'unit' => ['unit', false],
        ],

        self::CROSS_BORDER_TREATMENT => [
            'question' => ['cross_border_question', true],
            'answer' => ['text', true],
            // The document required or the safeguard that makes a transfer lawful.
            'names' => ['text', false],
        ],

        self::ENTITY_FORM => [
            // Short and in capitals or small letters as the register writes it, so that the same
            // form in two versions of a pack is the same form.
            'form' => ['form_code', true],
            'called' => ['text', true],
            'called_ar' => ['text', true],
            'least_capital' => ['decimal', false],
            // The currency the capital is stated in.
            'unit' => ['unit', false],
            // The most that people and companies from outside may hold between them, as a percentage.
            'most_held_from_abroad' => ['decimal', false],
            'needs_a_local_partner' => ['boolean', false],
            'needs_a_resident_manager' => ['boolean', false],
            'least_owners' => ['integer', false],
            'most_owners' => ['integer', false],
            // What has to be held before the company may be registered, in the words of the text.
            'licence_first' => ['text', false],
            'licence_first_ar' => ['text', false],
        ],

        self::EVENT_DUTY => [
            'form' => ['text', true],
            'on_event' => ['duty_event', true],
            // For something that is still to come, such as a licence ending: how many days before it
            // the duty is put in front of somebody.
            'notice_days' => ['integer', false],
            // The `due_date` rule that counts the time allowed, from the day it happened.
            'dated_by' => ['rule_key', false],
            'tax' => ['tax_type', false],
            // Whom it goes to, as the text names them, in both languages.
            'authority' => ['text', false],
            'authority_ar' => ['text', false],
            // Whether the text speaks of what happened in other countries too, as a law at home may
            // of harm done abroad. Left out, only what happened in the place itself is asked about.
            'abroad_too' => ['boolean', false],
            'channel' => ['text', false],
        ],

        self::RENEWAL_CYCLE => [
            'renews' => ['renewable', true],
            // Which one, as it is written on the company's own record. Left out where the text
            // speaks of every licence of the place.
            'names' => ['text', false],
            'every_months' => ['integer', true],
            'notice_days' => ['integer', true],
            // The last day to renew, counted back from the end or on from it. Neither is the end itself.
            'days_before_end' => ['integer', false],
            'days_after_end' => ['integer', false],
            'on_a_day_off' => ['day_off', false],
            'channel' => ['text', false],
        ],

        self::PROFIT_DIVISION => [
            'tax' => ['tax_type', true],
            'divided_by' => ['division', true],
            // Whole numbers beside each other and not percentages: a law that counts three things
            // alike gives each a third, and no decimal is a third.
            'sales_parts' => ['integer', false],
            'wages_parts' => ['integer', false],
            'property_parts' => ['integer', false],
            'people_parts' => ['integer', false],
            'divided_when' => ['division_moment', false],
            // Which sales, wages or property the text means, for whoever records the figures.
            'what_counts' => ['text', false],
            'what_counts_ar' => ['text', false],
            // Whether it is about the taxes of the parts of the place, as a law of a country is that
            // divides a profit between its states. Left out, it is about the tax of the place itself.
            'for_its_parts' => ['boolean', false],
        ],

        self::DOUBLE_TAX_RELIEF => [
            'tax' => ['tax_type', true],
            'relief_method' => ['relief_method', true],
            // Of a profit earned in the other country, how much of it stays out of the profit taxed here.
            'left_out_percent' => ['decimal', false],
            // Whether a loss made there stays out as well. Laws differ, so a rule that does not say it
            // settles nothing for a year with one.
            'losses_too' => ['boolean', false],
            'credit_limit' => ['credit_limit', false],
            'income_counted' => ['income_counted', false],
            'limited_for' => ['limited_for', false],
            // Whether it also applies where a treaty names the other way. Left out, the two are not settled.
            'over_a_treaty' => ['boolean', false],
        ],
    ];

    /** What a register calls a form of company: `llc`, `free_zone_company`. */
    private const FORM_CODE = '/^[a-z][a-z0-9_]{1,47}$/';

    /**
     * What is wrong with this outcome for a rule of this kind, or an empty list.
     *
     * @return list<string>
     */
    public static function problemsWith(string $kind, mixed $outcome): array
    {
        if (! in_array($kind, self::KINDS, true)) {
            return ['unknown_kind:'.$kind];
        }

        if (! is_array($outcome)) {
            return ['not_an_outcome:'.$kind];
        }

        if ($outcome !== [] && array_is_list($outcome)) {
            return ['not_keyed_by_field:'.$kind];
        }

        $fields = self::FIELDS[$kind];
        $problems = [];

        foreach (array_diff(array_keys($outcome), array_keys($fields)) as $unknown) {
            $problems[] = 'unknown_field:'.(is_string($unknown) ? $unknown : 'field');
        }

        foreach ($fields as $field => [$type, $required]) {
            if (! array_key_exists($field, $outcome) || $outcome[$field] === null) {
                if ($required) {
                    $problems[] = 'missing:'.$field;
                }

                continue;
            }

            $problems = array_merge($problems, self::problemsWithField($field, $type, $outcome[$field]));
        }

        // Only the fields this kind actually declares. Otherwise a stray `rate` on an applicability
        // rule is reported twice — once as an unknown field and again as a field needing a unit —
        // and the second complaint is about a field that does not exist here.
        $problems = array_merge($problems, self::problemsWithCombination(
            $kind,
            array_intersect_key($outcome, $fields),
        ));

        return array_values(array_unique($problems));
    }

    /** @return list<string> */
    private static function problemsWithField(string $field, string $type, mixed $value): array
    {
        $wrong = ['malformed:'.$field];

        return match ($type) {
            'decimal' => RuleInputs::problemsWithValue(RuleInputs::DECIMAL, $value, $field),
            'integer' => is_int($value) && $value >= 0 ? [] : $wrong,
            'cost_kind' => is_string($value) && in_array($value, self::COSTS, true) ? [] : $wrong,
            'text', 'rate_share', 'penalty_share' => is_string($value) && $value !== '' && mb_strlen($value) <= 120 ? [] : $wrong,
            'unit' => is_string($value) && RuleInputs::problemsWithUnit($value) === [] ? [] : $wrong,
            'period' => self::isPeriod($value) ? [] : $wrong,
            'anchor' => is_string($value) && in_array($value, self::ANCHORS, true) ? [] : $wrong,
            'day_off' => is_string($value) && in_array($value, self::DAY_OFF_MOVES, true) ? [] : $wrong,
            'boolean' => is_bool($value) ? [] : $wrong,
            // A tax this platform knows. An unknown name is refused rather than stored: a rate
            // filed under a tax nobody reads is a rate that silently applies to nothing.
            'tax_type' => is_string($value) && in_array($value, TaxType::ALL, true) ? [] : $wrong,
            'carry_term' => is_string($value) && in_array($value, self::CARRY_TERMS, true) ? [] : $wrong,
            'part_period' => is_string($value) && in_array($value, self::PART_PERIODS, true) ? [] : $wrong,
            'breach' => is_string($value) && in_array($value, self::BREACHES, true) ? [] : $wrong,
            'period_days' => is_int($value) && $value >= 1 && $value <= 366 ? [] : $wrong,
            'years' => is_int($value) && $value >= 0 && $value <= self::MOST_YEARS ? [] : $wrong,
            'body' => is_string($value) && in_array($value, GovernanceActKind::BODIES, true) ? [] : $wrong,
            'month' => is_int($value) && $value >= 1 && $value <= 12 ? [] : $wrong,
            // Capped at 28 so the date exists in every month of every year. The last day of a month is
            // said as `last_day_of_month`, and never as `31`.
            'day' => is_int($value) && $value >= 1 && $value <= 28 ? [] : $wrong,
            // Shape only. Whether the key names a rule that exists, in this pack, of kind
            // `due_date`, is a question about other rows, and `LegalRuleRegistry` asks it — this
            // class is pure so that a pack importer can validate an outcome with no database.
            'rule_key' => is_string($value) && mb_strlen($value) <= 96 && preg_match(self::KEY_SHAPE, $value) === 1 ? [] : $wrong,
            // The catalogue is closed and pure, so this one is checked for real rather than for
            // shape: a figure nothing computes is a threshold nothing can test.
            'derived_key' => is_string($value) && (DerivedFigure::exists($value) || DealingFigure::isALimit($value)) ? [] : $wrong,
            'product_subject' => in_array($value, ProductRequirement::SUBJECTS, true) ? [] : $wrong,
            'product_requirement' => in_array($value, ProductRequirement::REQUIREMENTS, true) ? [] : $wrong,
            'cross_border_question' => in_array($value, CrossBorderVocabulary::QUESTIONS, true) ? [] : $wrong,
            'currency' => is_string($value) && preg_match('/^[A-Z]{3}$/', $value) === 1 ? [] : $wrong,
            'price_treatment' => in_array($value, RateTerms::PRICE_TREATMENTS, true) ? [] : $wrong,
            'taxable_base' => is_string($value) && array_key_exists($value, RateTerms::BASES) ? [] : $wrong,
            'conversion_basis' => in_array($value, RateTerms::CONVERSIONS, true) ? [] : $wrong,
            'limit_conversion' => in_array($value, LimitCurrency::CONVERSIONS, true) ? [] : $wrong,
            'date' => RuleInputs::problemsWithValue(RuleInputs::DATE, $value, $field),
            'relief_treatment' => in_array($value, TaxRelief::TREATMENTS, true) ? [] : $wrong,
            'form_code' => is_string($value) && preg_match(self::FORM_CODE, $value) === 1 ? [] : $wrong,
            'duty_event' => in_array($value, DutyEvent::ALL, true) ? [] : $wrong,
            'renewable' => in_array($value, DutyEvent::RENEWABLE, true) ? [] : $wrong,
            'division' => in_array($value, ProfitDivision::WAYS, true) ? [] : $wrong,
            'division_moment' => in_array($value, ProfitDivision::MOMENTS, true) ? [] : $wrong,
            'relief_method' => in_array($value, DoubleTaxRelief::METHODS, true) ? [] : $wrong,
            'credit_limit' => in_array($value, DoubleTaxRelief::LIMITS, true) ? [] : $wrong,
            'income_counted' => in_array($value, DoubleTaxRelief::INCOMES, true) ? [] : $wrong,
            'limited_for' => in_array($value, DoubleTaxRelief::REACHES, true) ? [] : $wrong,
            default => ['unknown_field_type:'.$field],
        };
    }

    /**
     * The rules that are about more than one field at once.
     *
     * @param  array<string, mixed>  $outcome
     * @return list<string>
     */
    private static function problemsWithCombination(string $kind, array $outcome): array
    {
        $problems = [];
        $has = static fn (string $field): bool => array_key_exists($field, $outcome) && $outcome[$field] !== null;

        // A figure with no unit is a number whose meaning depends on the reader.
        foreach (['amount', 'rate', 'cap', 'limit', 'least_capital'] as $figure) {
            if ($has($figure) && ! $has('unit')) {
                $problems[] = 'needs_a_unit:'.$figure;
            }
        }

        if ($kind === self::REGISTRATION_THRESHOLD && is_string($outcome['measures'] ?? null) && is_string($outcome['unit'] ?? null)
            && ($outcome['unit'] === 'count' ? ! DealingFigure::isANumber($outcome['measures']) : DealingFigure::isANumber($outcome['measures']) || ! str_starts_with($outcome['unit'], 'currency:'))) {
            // Two hundred sales and two hundred dollars are different limits, and no figure could be
            // held against one written in the other's unit.
            $problems[] = 'the_unit_is_not_what_is_measured:registration_threshold';
        }

        if ($kind === self::REGISTRATION_THRESHOLD) {
            $namesADay = in_array($outcome['conversion_basis'] ?? null, LimitCurrency::OF_A_NAMED_DAY, true);

            // Either without the other is half an exchange rate.
            if ($has('conversion_day') !== $namesADay) {
                $problems[] = ($namesADay ? 'a_named_day_needs_its_date' : 'a_date_is_for_a_named_day').':registration_threshold';
            }

            if ($has('conversion_basis') && ($outcome['unit'] ?? null) === 'count') {
                $problems[] = 'a_number_has_no_exchange_rate:registration_threshold';
            }
        }

        if ($kind === self::PENALTY && ! $has('amount') && ! $has('rate')) {
            // A penalty that names neither is a penalty this platform would have to describe as "some
            // penalty applies", which §35 treats as a fabricated obligation rather than a known one.
            $problems[] = 'needs_an_amount_or_a_rate:penalty';
        }

        if ($kind === self::PENALTY && $has('cap') && ! $has('per')) {
            // A cap only means something on something that accrues.
            $problems[] = 'a_cap_needs_a_period:penalty';
        }

        if ($kind === self::PRODUCT_REQUIREMENT) {
            $problems = array_merge($problems, ProductRequirement::problemsWith($outcome));
        }

        if ($kind === self::CROSS_BORDER_TREATMENT) {
            $problems = array_merge($problems, CrossBorderVocabulary::problemsWithTreatment($outcome));
        }

        if ($kind === self::PENALTY) {
            if ($has('part_period') && ! in_array($outcome['per'] ?? null, self::DATED_PERIODS, true)) {
                $problems[] = 'a_part_needs_a_period_of_months:penalty';
            }

            // Either without the other is half a day count.
            if ($has('period_days') !== (($outcome['part_period'] ?? null) === self::PART_BY_THE_DAY)) {
                $problems[] = 'by_the_day_needs_the_days_in_a_period:penalty';
            }
        }

        if ($kind === self::LOSS_RELIEF) {
            $tax = $outcome['tax'] ?? null;

            if (is_string($tax) && in_array($tax, TaxType::ALL, true) && ! TaxType::bearsLosses($tax)) {
                $problems[] = 'this_tax_bears_no_losses:loss_relief';
            }

            // Years where the term is years, and nowhere else. `none` beside a five would be two
            // answers to one question, and whichever was read would be a relief nobody approved.
            $inYears = ($outcome['carry_forward'] ?? null) === self::CARRY_YEARS;

            if ($inYears && (! $has('carry_forward_years') || $outcome['carry_forward_years'] === 0)) {
                $problems[] = 'needs_a_number_of_years:loss_relief';
            }

            if (! $inYears && $has('carry_forward_years')) {
                $problems[] = 'years_are_for_a_term_in_years:loss_relief';
            }

            if ($has('unit') && $outcome['unit'] !== 'percent') {
                $problems[] = 'a_ceiling_is_a_percentage:loss_relief';
            }

            if ($has('cap') && ! self::isAShareOfAWhole($outcome['cap'])) {
                $problems[] = 'a_ceiling_is_between_0_and_100:loss_relief';
            }
        }

        if ($kind === self::RATE) {
            $problems = array_merge($problems, RateTerms::problemsWith($outcome));
        }

        if ($kind === self::EXEMPTION) {
            $problems = array_merge($problems, TaxRelief::problemsWith($outcome));
        }

        if ($kind === self::MEETING_QUORUM) {
            if ($has('unit') && $outcome['unit'] !== 'percent') {
                $problems[] = 'a_quorum_is_a_percentage:meeting_quorum';
            }

            if ($has('share') && ! self::isAShareOfAWhole($outcome['share'])) {
                $problems[] = 'a_quorum_is_between_0_and_100:meeting_quorum';
            }
        }

        if ($kind === self::ENTITY_FORM) {
            array_push($problems, ...self::problemsWithAForm($outcome, $has));
        }

        if ($kind === self::EVENT_DUTY && $has('notice_days') && ! in_array($outcome['on_event'] ?? null, DutyEvent::STILL_TO_COME, true)) {
            // Nobody can be told thirty days before a thing that is only known once it has happened.
            $problems[] = 'notice_is_for_something_still_to_come:event_duty';
        }

        if ($kind === self::EVENT_DUTY && $has('authority') !== $has('authority_ar')) {
            $problems[] = 'needs_both_languages:authority';
        }

        if ($kind === self::PROFIT_DIVISION) {
            $problems = array_merge($problems, ProfitDivision::problemsWith($outcome));
        }

        if ($kind === self::DOUBLE_TAX_RELIEF) {
            $problems = array_merge($problems, DoubleTaxRelief::problemsWith($outcome));
        }

        if ($kind === self::RENEWAL_CYCLE) {
            if (($outcome['every_months'] ?? null) === 0) {
                $problems[] = 'a_cycle_is_at_least_a_month:renewal_cycle';
            }

            if ($has('days_before_end') && $has('days_after_end')) {
                $problems[] = 'before_the_end_or_after_it:renewal_cycle';
            }

            if (is_int($outcome['notice_days'] ?? null) && is_int($outcome['days_before_end'] ?? null)
                && $outcome['notice_days'] <= $outcome['days_before_end']) {
                $problems[] = 'the_notice_comes_before_the_last_day:renewal_cycle';
            }
        }

        if ($kind === self::EXEMPTION && ($outcome['full'] ?? null) === true && $has('rate')) {
            $problems[] = 'a_full_exemption_has_no_rate:exemption';
        }

        if ($kind === self::RECORD_KEEPING) {
            if ($has('years') && $has('months')) {
                $problems[] = 'one_period_only:record_keeping';
            }

            if (! $has('years') && ! $has('months')) {
                $problems[] = 'needs_a_period:record_keeping';
            }
        }

        if ($kind === self::DUE_DATE) {
            $isTheLastDay = ($outcome['last_day_of_month'] ?? null) === true;
            $parts = ['offset_days', 'offset_months', 'day_of_month', 'month_of_year'];
            $named = [...array_filter($parts, $has), ...($isTheLastDay ? ['last_day_of_month'] : [])];

            if ($named === []) {
                // `['anchor' => 'period_end']` alone says a filing is due at some point after the
                // period, which is not a deadline anybody can meet.
                $problems[] = 'needs_an_offset_or_a_date:due_date';
            }

            if (($outcome['anchor'] ?? null) === 'fixed_date' && ! $has('day_of_month') && ! $isTheLastDay) {
                $problems[] = 'a_fixed_date_needs_a_day:due_date';
            }

            if ($isTheLastDay && $has('day_of_month')) {
                $problems[] = 'the_last_day_is_not_beside_another:due_date';
            }
        }

        if ($kind === self::DEDUCTIBLE_COST) {
            $tax = $outcome['tax'] ?? null;

            // Only a tax charged on a result is lowered by a cost.
            if (is_string($tax) && in_array($tax, TaxType::ALL, true) && ! TaxType::bearsLosses($tax)) {
                $problems[] = 'this_tax_is_not_on_a_profit:deductible_cost';
            }

            if ($has('restriction') !== $has('restriction_ar')) {
                $problems[] = 'needs_both_languages:restriction';
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @param  \Closure(string): bool  $has
     * @return list<string>
     */
    private static function problemsWithAForm(array $outcome, \Closure $has): array
    {
        $problems = [];

        if ($has('unit') && ! (is_string($outcome['unit']) && str_starts_with($outcome['unit'], 'currency:'))) {
            $problems[] = 'a_capital_is_in_a_currency:entity_form';
        }

        if ($has('unit') && ! $has('least_capital')) {
            $problems[] = 'a_unit_needs_its_figure:entity_form';
        }

        if ($has('most_held_from_abroad') && ! self::isAShareOfAWhole($outcome['most_held_from_abroad'])) {
            $problems[] = 'a_holding_is_between_0_and_100:entity_form';
        }

        if (is_int($outcome['least_owners'] ?? null) && is_int($outcome['most_owners'] ?? null)
            && $outcome['least_owners'] > $outcome['most_owners']) {
            $problems[] = 'the_least_is_more_than_the_most:entity_form';
        }

        if ($has('licence_first') !== $has('licence_first_ar')) {
            $problems[] = 'needs_both_languages:licence_first';
        }

        return $problems;
    }

    /** Whether a rule may state this as the period something is measured over or repeats on. */
    public static function isPeriod(mixed $value): bool
    {
        return is_string($value) && (in_array($value, self::PERIODS, true) || self::rollingMonths($value) !== null);
    }

    /** How many months a rolling window looks back over, or null for a period that is not one. */
    public static function rollingMonths(string $period): ?int
    {
        return preg_match('/^rolling_([1-9][0-9]{0,2})_months$/', $period, $found) === 1 && (int) $found[1] <= self::LONGEST_WINDOW
            ? (int) $found[1]
            : null;
    }

    /**
     * Whether a percentage is one a part of something can be. A value that is no decimal at all is
     * already reported as that, so it is not reported a second time as being out of range.
     */
    private static function isAShareOfAWhole(mixed $value): bool
    {
        if (RuleInputs::problemsWithValue(RuleInputs::DECIMAL, $value, 'share') !== []) {
            return true;
        }

        $share = BigDecimal::of($value);

        return $share->isGreaterThanOrEqualTo(0) && $share->isLessThanOrEqualTo(100);
    }

    /**
     * The fields a kind may carry, for the Country Builder's form and for the API's documentation.
     *
     * @return array<string, array{type: string, required: bool}>
     */
    public static function fieldsFor(string $kind): array
    {
        $fields = [];

        foreach (self::FIELDS[$kind] ?? [] as $field => [$type, $required]) {
            $fields[$field] = ['type' => $type, 'required' => $required];
        }

        return $fields;
    }
}

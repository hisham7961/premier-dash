<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Products\ProductRequirement;
use App\Domain\Legal\Tax\TaxType;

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

    public const FILING_REQUIREMENT = 'filing_requirement';

    public const RECORD_KEEPING = 'record_keeping';

    /** What a market asks of a product: a document, a label element, a limit on an ingredient. */
    public const PRODUCT_REQUIREMENT = 'product_requirement';

    /** What a country makes of a supply, a presence or a transfer that crosses its border. */
    public const CROSS_BORDER_TREATMENT = 'cross_border_treatment';

    /** @var list<string> */
    public const KINDS = [
        self::APPLICABILITY, self::REGISTRATION_THRESHOLD, self::RATE, self::EXEMPTION,
        self::DUE_DATE, self::PENALTY, self::FILING_REQUIREMENT, self::RECORD_KEEPING,
        self::PRODUCT_REQUIREMENT, self::CROSS_BORDER_TREATMENT,
    ];

    /**
     * The periods a figure may be measured over, or a filing may repeat on.
     *
     * A closed vocabulary rather than free text, because "annually" and "yearly" and "per year" in
     * three packs are three strings nothing can group, and a coverage report that cannot group them
     * reports three regimes where there is one.
     *
     * @var list<string>
     */
    public const PERIODS = [
        'day', 'month', 'quarter', 'half_year', 'year',
        'rolling_12_months', 'calendar_year', 'fiscal_year', 'since_inception', 'per_transaction',
    ];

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
     * kind => field => [type, required]
     *
     * Types: `decimal` (exact string or int, never a float), `integer`, `text` (a short label),
     * `unit` (as `RuleInputs::problemsWithUnit()` defines it), `tax_type` (one of `TaxType`'s),
     * `period`, `anchor`, `boolean`, `product_subject` and `product_requirement` (one of
     * `ProductRequirement`'s), `cross_border_question` (one of `CrossBorderVocabulary`'s),
     * `month` (1-12), `day` (1-28, so a date exists in every month of every year).
     *
     * @var array<string, array<string, array{0: string, 1: bool}>>
     */
    private const FIELDS = [
        // Nothing. An applicability rule's outcome *is* its answer, and a field here would be a figure
        // riding along on a yes/no — which is how a rate comes to be displayed without ever having
        // been approved as a rate.
        self::APPLICABILITY => [],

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
        ],

        self::RATE => [
            'rate' => ['decimal', true],
            'unit' => ['unit', true],
            'basis' => ['text', false],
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
        ],

        self::EXEMPTION => [
            'scope' => ['text', true],
            'full' => ['boolean', false],
            'rate' => ['decimal', false],
            'unit' => ['unit', false],
        ],

        self::DUE_DATE => [
            'anchor' => ['anchor', true],
            'offset_days' => ['integer', false],
            'offset_months' => ['integer', false],
            'day_of_month' => ['day', false],
            'month_of_year' => ['month', false],
            'recurs' => ['period', false],
        ],

        self::PENALTY => [
            'amount' => ['decimal', false],
            'rate' => ['decimal', false],
            'unit' => ['unit', false],
            'per' => ['period', false],
            'cap' => ['decimal', false],
            'basis' => ['text', false],
        ],

        self::FILING_REQUIREMENT => [
            'form' => ['text', true],
            'frequency' => ['period', true],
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
    ];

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
            'text' => is_string($value) && $value !== '' && mb_strlen($value) <= 120 ? [] : $wrong,
            'unit' => is_string($value) && RuleInputs::problemsWithUnit($value) === [] ? [] : $wrong,
            'period' => is_string($value) && in_array($value, self::PERIODS, true) ? [] : $wrong,
            'anchor' => is_string($value) && in_array($value, self::ANCHORS, true) ? [] : $wrong,
            'boolean' => is_bool($value) ? [] : $wrong,
            // A tax this platform knows. An unknown name is refused rather than stored: a rate
            // filed under a tax nobody reads is a rate that silently applies to nothing.
            'tax_type' => is_string($value) && in_array($value, TaxType::ALL, true) ? [] : $wrong,
            'month' => is_int($value) && $value >= 1 && $value <= 12 ? [] : $wrong,
            // Capped at 28 so the date exists in every month of every year. A statutory "last day of
            // the month" is an anchor with an offset, not a day number, and saying it as `31` is how
            // a February deadline becomes a date that does not exist.
            'day' => is_int($value) && $value >= 1 && $value <= 28 ? [] : $wrong,
            // Shape only. Whether the key names a rule that exists, in this pack, of kind
            // `due_date`, is a question about other rows, and `LegalRuleRegistry` asks it — this
            // class is pure so that a pack importer can validate an outcome with no database.
            'rule_key' => is_string($value) && mb_strlen($value) <= 96 && preg_match(self::KEY_SHAPE, $value) === 1 ? [] : $wrong,
            // The catalogue is closed and pure, so this one is checked for real rather than for
            // shape: a figure nothing computes is a threshold nothing can test.
            'derived_key' => is_string($value) && DerivedFigure::exists($value) ? [] : $wrong,
            'product_subject' => in_array($value, ProductRequirement::SUBJECTS, true) ? [] : $wrong,
            'product_requirement' => in_array($value, ProductRequirement::REQUIREMENTS, true) ? [] : $wrong,
            'cross_border_question' => in_array($value, CrossBorderVocabulary::QUESTIONS, true) ? [] : $wrong,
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
        foreach (['amount', 'rate', 'cap', 'limit'] as $figure) {
            if ($has($figure) && ! $has('unit')) {
                $problems[] = 'needs_a_unit:'.$figure;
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
            $parts = ['offset_days', 'offset_months', 'day_of_month', 'month_of_year'];
            $named = array_filter($parts, $has);

            if ($named === []) {
                // `['anchor' => 'period_end']` alone says a filing is due at some point after the
                // period, which is not a deadline anybody can meet.
                $problems[] = 'needs_an_offset_or_a_date:due_date';
            }

            if (($outcome['anchor'] ?? null) === 'fixed_date' && ! $has('day_of_month')) {
                $problems[] = 'a_fixed_date_needs_a_day:due_date';
            }
        }

        return $problems;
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

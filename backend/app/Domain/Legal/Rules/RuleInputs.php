<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\OwnershipFigure;
use App\Domain\Legal\Derived\PartOfTrade;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Tax\SaleAttribute;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * The typed evidence a rule may read, and what counts as a value of each type.
 *
 * §7: "The deterministic engine executes reviewed rules on typed evidence with exact decimal
 * arithmetic, explicit periods and units." Three separate promises, and each needs a declaration
 * rather than a convention:
 *
 * - **Typed**, so that `revenue > "a lot"` is refused when the rule is written and not when it is
 *   run. A rule that validates must be safe to evaluate.
 * - **Exact decimal**, so that a threshold is `'375000.00'` and never `375000.0`. A float cannot
 *   represent 0.1 and a VAT rate of 0.1 is not an unusual thing to legislate, so the type refuses
 *   PHP floats outright rather than accepting and rounding them.
 * - **Explicit units**, so that a threshold in dirhams cannot be compared against a figure in
 *   dinars. A currency unit is declared on the input and the evaluator refuses a mismatch.
 *
 * ## An input declares where its evidence comes from
 *
 * A rule asks about a company, about one of its sales or about one record somebody keeps here, and
 * the answer comes from one of six places. `fact` reads a dated row in `legal_entity_facts` under
 * a declared `LegalFactKey`. `derived` is computed from recorded figures — turnover over a rolling twelve months, say — by
 * `DerivedFigures`, naming which figure it means with a `derived_key` from that catalogue, which
 * window with a `period` and, for a figure that is of one country or of one state, which with a `country`
 * or a `state`. One of what was sold or bought may be kept to goods, to services or to a category of
 * products with `of` ({@see PartOfTrade}). `supplied` is given by the caller, which
 * is what a simulator does. `sale` is a property of the sale being taxed, read off the mirror
 * under a declared `SaleAttribute`, which is how a rate rule asks what was sold. `record` is a
 * field of one recorded row - a product's file in a market, a supply that crosses a border - under
 * a declared {@see RecordAttribute}. `entity` is what the company itself is: its form, the day it was
 * formed, what it is registered for and the places it keeps, under a declared {@see EntityAttribute}.
 *
 * The source matters to §7's trace: "missing inputs" reads very differently depending on whether
 * nobody recorded the fact, nobody computed the figure, nobody passed it in, or Odoo holds nothing
 * under that attribute for these goods.
 *
 * ## Why a declared input is not the same as a `LegalFactKey`
 *
 * A fact key is what this platform may *know* about an entity. A rule input is what a rule may
 * *ask*. They overlap, and keeping them separate is what lets a rule ask "turnover over the last
 * four quarters" — which is not a fact anybody records — without inventing a fact key for it, and
 * lets a fact key exist that no rule reads. `fact_key` on an input of source `fact` is the join, and
 * `LegalBoundaryTest::every_fact_key_in_the_codebase_is_declared` keeps it honest.
 */
final class RuleInputs
{
    /** An exact decimal. Stored and compared as a string; never a float. */
    public const DECIMAL = 'decimal';

    /** A whole count — employees, days, filings. */
    public const INTEGER = 'integer';

    /** A value from a declared vocabulary: an entity form, an activity code. */
    public const STRING = 'string';

    /** An ISO-8601 date on the legal clock. */
    public const DATE = 'date';

    public const BOOLEAN = 'boolean';

    /** ISO-3166 alpha-2. Separate from `string` so a rule cannot compare it with `>`. */
    public const COUNTRY_CODE = 'country_code';

    /** @var list<string> */
    public const TYPES = [
        self::DECIMAL, self::INTEGER, self::STRING, self::DATE, self::BOOLEAN, self::COUNTRY_CODE,
    ];

    /** Types an ordered comparison means something on. */
    private const ORDERED = [self::DECIMAL, self::INTEGER, self::DATE];

    /** What a figure can be counted in, beside a currency (`currency:USD`). */
    public const UNITS = ['percent', 'days', 'months', 'years', 'count'];

    /** Where an input's evidence comes from. */
    public const FROM_FACT = 'fact';

    public const FROM_DERIVED = 'derived';

    public const FROM_SUPPLIED = 'supplied';

    /**
     * A property of the sale being taxed, read off the mirror under a declared
     * {@see SaleAttribute}.
     *
     * Separate from `supplied` because the trace has to tell them apart. A rate rule reading
     * "nobody supplied it" and one reading "Odoo records no category for this product" are
     * different findings with different remedies, and folding the second into the first leaves a
     * curator with a pack that answers `unknown` and no way to see why.
     */
    public const FROM_SALE = 'sale';

    /**
     * A field of one record somebody keeps here, under a declared {@see RecordAttribute}.
     *
     * Not `fact`: a fact is about the entity and holds for all of it, while the destination of one
     * shipment or the class of one product is true of that row alone.
     */
    public const FROM_RECORD = 'record';

    /**
     * What the company itself is, under a declared {@see EntityAttribute}.
     *
     * Not `fact` either: its form, its registrations and its places are records of their own, with
     * their own history, and none of them is a row a kind of fact names.
     */
    public const FROM_ENTITY = 'entity';

    /** @var list<string> */
    public const SOURCES = [
        self::FROM_FACT, self::FROM_DERIVED, self::FROM_SUPPLIED, self::FROM_SALE, self::FROM_RECORD, self::FROM_ENTITY,
    ];

    /**
     * How many values an input holds: one, or a set of them.
     *
     * **Optional, and absent means `one`.** That is forced rather than chosen, and the freeze
     * trigger is only half the reason. `RuleEvaluator::evaluate()` re-runs `problemsWith()` on
     * every evaluation and throws on any problem — so anything newly *required* turns every stored
     * rule into an uncaught exception instead of an answer, and
     * `premier_rule_version_is_immutable()` refuses an UPDATE to `inputs` once a version is
     * active, which leaves no remedy. It is the same reason `derived_key` is optional.
     *
     * A set is restricted to `string` and `country_code`. The honest reason is not that the other
     * types have no set story — `FIELD_UNITS` fixes a unit per field, so a set of shareholdings
     * would carry one unit as cleanly as the scalar read does, and five multi-row kinds record a
     * date. It is that membership against a list of literals is an **equality** question, and what
     * the dates and the decimals are actually asked is a threshold or an expiry, which wants an
     * ordered quantifier this grammar does not have yet. Restricting to the two types that already
     * carry a declared `values` vocabulary leaves that door open rather than half-building it. A
     * set of booleans is `in` with extra steps, and `integer` is the count read.
     */
    public const READS_ONE = 'one';

    public const READS_SET = 'set';

    /**
     * A set whose members each carry the figure they are ordered by.
     *
     * The door {@see self::READS_SET}'s note left open. A set read answers an **equality** question
     * — is any of these in that list — and the question a statute actually puts to shareholdings
     * and expiries is a rank: the three largest, the earliest. That needs a figure per member and a
     * stated end to order from, which is what this reading declares and {@see OrderedSet} carries.
     *
     * The members are still `string` or `country_code`, for the reason below: they are identities
     * and the question asked of them is membership. The **position** is always a decimal with a
     * declared `order_unit`, because a set of shareholders ordered by percentage and the same set
     * ordered by paid-up capital are different orders over the same members — so the order is not
     * stated until the unit is.
     */
    public const READS_ORDERED_SET = 'ordered_set';

    /** @var list<string> */
    public const READINGS = [self::READS_ONE, self::READS_SET, self::READS_ORDERED_SET];

    /** @var list<string> */
    public const SET_READINGS = [self::READS_SET, self::READS_ORDERED_SET];

    /** The two types a set may be read in. See {@see self::READS_SET}. */
    private const SETTABLE_TYPES = [self::STRING, self::COUNTRY_CODE];

    /**
     * Whether an input declared this way holds several values rather than one.
     *
     * Asked wherever the old `=== READS_SET` test stood, so that a reading added later is refused
     * a scalar read by the same line that refuses the existing one. The alternative — each call
     * site naming the readings it accepts — is how `compare` came to need the same check twice.
     */
    public static function isASetReading(string $reads): bool
    {
        return in_array($reads, self::SET_READINGS, true);
    }

    /** An input name is referenced from the expression, so it is a readable identifier or nothing. */
    private const NAME_SHAPE = '/^[a-z][a-z0-9_]{1,62}$/';

    /**
     * What is wrong with a declared input list, or an empty list.
     *
     * @param  mixed  $inputs  the decoded `inputs` column, exactly as stored
     * @return list<string>
     */
    public static function problemsWith(mixed $inputs): array
    {
        if (! is_array($inputs)) {
            return ['not_a_list:inputs'];
        }

        if ($inputs === []) {
            // A rule that reads nothing is either `['always' => true]`, which declares no inputs and
            // is handled by the caller, or a rule whose conditions reference undeclared inputs. Both
            // are caught elsewhere; an empty list is not itself wrong.
            return [];
        }

        if (array_is_list($inputs)) {
            // Keyed by name, because the expression references inputs by name. A list would make the
            // reference positional, and a rule whose meaning depends on declaration order is a rule
            // that changes meaning when somebody tidies it.
            return ['not_keyed_by_name:inputs'];
        }

        $problems = [];
        $subjects = [];

        foreach ($inputs as $name => $spec) {
            if (! is_string($name) || preg_match(self::NAME_SHAPE, $name) !== 1) {
                $problems[] = 'malformed_name:'.(is_string($name) ? $name : 'input');

                continue;
            }

            $problems = array_merge($problems, self::problemsWithSpec($name, $spec));

            if (is_array($spec) && is_string($spec['record_key'] ?? null)) {
                $subjects[] = RecordAttribute::subjectOf($spec['record_key']);
            }
        }

        // One rule asks about one record. No row is both a product's file and a shipment, so a rule
        // mixing the two could never be answered and would read `unknown` for ever.
        if (count(array_unique(array_filter($subjects))) > 1) {
            $problems[] = 'a_rule_asks_about_one_kind_of_record:inputs';
        }

        return array_values(array_unique($problems));
    }

    /**
     * @return list<string>
     */
    private static function problemsWithSpec(string $name, mixed $spec): array
    {
        if (! is_array($spec)) {
            return ['not_a_spec:'.$name];
        }

        $problems = [];
        $known = [
            'type', 'source', 'unit', 'fact_key', 'sale_key', 'record_key', 'derived_key', 'entity_key', 'registration', 'where',
            'country', 'state', 'of', 'category', 'period', 'values', 'label', 'label_ar', 'reads', 'order_unit',
        ];

        if (array_diff(array_keys($spec), $known) !== []) {
            $problems[] = 'unknown_keys:'.$name;
        }

        $type = $spec['type'] ?? null;

        if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
            $problems[] = 'unknown_type:'.$name;

            return $problems;
        }

        $source = $spec['source'] ?? null;

        if (! is_string($source) || ! in_array($source, self::SOURCES, true)) {
            $problems[] = 'unknown_source:'.$name;
        }

        if ($source === self::FROM_FACT) {
            $key = $spec['fact_key'] ?? null;

            if (! is_string($key) || ! LegalFactKey::exists($key)) {
                // An input sourced from a fact key nobody declared can never be supplied, so the rule
                // would read `unknown` for ever and nothing would say why.
                $problems[] = 'unknown_fact_key:'.$name;
            }
        } elseif (array_key_exists('fact_key', $spec)) {
            $problems[] = 'fact_key_without_a_fact_source:'.$name;
        }

        if ($source === self::FROM_SALE) {
            $key = $spec['sale_key'] ?? null;

            if (! is_string($key) || ! SaleAttribute::exists($key)) {
                // An attribute nobody declared can never be read off a sale, so the rule would
                // answer `unknown` for ever with nothing to say why. Refused when it is written.
                $problems[] = 'unknown_sale_key:'.$name;
            } elseif (! SaleAttribute::answersType($key, $type)) {
                // One attribute answers one type. A `decimal` input declaring `product_category`
                // would compare a category path with `>`, and a typed DSL exists to refuse that
                // at authoring time rather than to discover it in a trace.
                $problems[] = 'sale_key_does_not_answer_this_type:'.$name;
            }
        } elseif (array_key_exists('sale_key', $spec)) {
            $problems[] = 'sale_key_without_a_sale_source:'.$name;
        }

        if ($source === self::FROM_RECORD) {
            $key = $spec['record_key'] ?? null;

            if (! is_string($key) || ! RecordAttribute::exists($key)) {
                $problems[] = 'unknown_record_key:'.$name;
            } elseif (! RecordAttribute::answersType($key, $type)) {
                $problems[] = 'record_key_does_not_answer_this_type:'.$name;
            } elseif ($type === self::DECIMAL && ($spec['unit'] ?? null) !== RecordAttribute::unitOf($key)) {
                // The field's own meaning fixes the unit, so a rule stating another one could never
                // be compared with it.
                $problems[] = 'record_key_is_recorded_in_another_unit:'.$name;
            }
        } elseif (array_key_exists('record_key', $spec)) {
            $problems[] = 'record_key_without_a_record_source:'.$name;
        }

        if ($source === self::FROM_ENTITY) {
            $problems = array_merge($problems, EntityAttribute::problemsWith($name, $spec));
        } elseif (array_intersect_key($spec, ['entity_key' => true, 'registration' => true, 'where' => true]) !== []) {
            $problems[] = 'entity_key_without_an_entity_source:'.$name;
        }

        // §7's "explicit ... units". A decimal with no unit is a number whose meaning depends on who
        // is reading it, and a threshold is the one number that must not.
        if ($type === self::DECIMAL) {
            $unit = $spec['unit'] ?? null;

            if (! is_string($unit) || self::problemsWithUnit($unit) !== []) {
                $problems[] = 'malformed_unit:'.$name;
            }
        } elseif (array_key_exists('unit', $spec)) {
            $problems[] = 'unit_on_a_type_that_has_none:'.$name;
        }

        if (array_key_exists('values', $spec)) {
            $values = $spec['values'];

            if ($type !== self::STRING && $type !== self::COUNTRY_CODE) {
                $problems[] = 'vocabulary_on_a_type_that_has_none:'.$name;
            } elseif (! is_array($values) || ! array_is_list($values) || $values === []) {
                $problems[] = 'malformed_vocabulary:'.$name;
            } else {
                foreach ($values as $value) {
                    if (! is_string($value) || $value === '') {
                        $problems[] = 'malformed_vocabulary:'.$name;
                    }
                }
            }
        }

        if ($source === self::FROM_DERIVED) {
            $key = $spec['derived_key'] ?? null;

            // Optional, and that is deliberate. Rules were storable before the catalogue existed,
            // and a validator that newly rejects what it previously stored makes those rows throw
            // rather than answer — which `RuleEvaluator` documents as meaning "changed outside the
            // registry". One without a key is answered with a named gap instead.
            if ($key !== null && (! is_string($key) || ! (DerivedFigure::exists($key) || OwnershipFigure::exists($key) || DealingFigure::exists($key)))) {
                $problems[] = 'unknown_derived_key:'.$name;
            } elseif (is_string($key) && OwnershipFigure::exists($key) && ($type !== self::DECIMAL || ($spec['unit'] ?? null) !== OwnershipFigure::UNIT)) {
                // A share of an entity is a percentage, and a rule comparing it with anything else
                // could never be answered.
                $problems[] = 'an_ownership_figure_is_a_percentage:'.$name;
            } elseif (is_string($key) && DealingFigure::isANumber($key) && ($type !== self::DECIMAL || ($spec['unit'] ?? null) !== 'count')) {
                // The same for how many sales there were: a sum of money is never compared with it.
                $problems[] = 'a_number_of_sales_is_counted:'.$name;
            }

            if (is_string($key) && DealingFigure::isOfADay($key) && array_key_exists('period', $spec)) {
                // Taken by its author for the days it is counted over, and nothing would.
                $problems[] = 'it_is_counted_as_it_stands_on_a_day:'.$name;
            }
        } elseif (array_key_exists('derived_key', $spec)) {
            $problems[] = 'derived_key_without_a_derived_source:'.$name;
        }

        $problems = array_merge($problems, self::problemsWithPlace($name, $spec, (string) $source), PartOfTrade::problemsWith($name, $spec));

        $problems = array_merge($problems, self::problemsWithReading($name, $spec, $type, (string) $source));

        if (array_key_exists('period', $spec)) {
            if (! is_string($spec['period'])) {
                $problems[] = 'malformed_period:'.$name;
            } elseif (! RuleOutcome::isPeriod($spec['period'])) {
                // The same closed vocabulary the outcome side uses. "annually" and "yearly" and
                // "per year" in three packs are three strings nothing can group, and a window
                // nothing can group is a threshold nothing can compare.
                $problems[] = 'unknown_period:'.$name;
            }
        }

        return $problems;
    }

    /**
     * Whether what is of one country or of one state says which, and nothing else names one.
     *
     * On any other input a place would be taken by its author to narrow it, and nothing would. Whether
     * a state is on the register is asked where a rule is written, which can look it up.
     *
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    private static function problemsWithPlace(string $name, array $spec, string $source): array
    {
        $key = $source === self::FROM_DERIVED && is_string($spec['derived_key'] ?? null) ? $spec['derived_key'] : '';
        $where = $source === self::FROM_ENTITY ? ($spec['where'] ?? null) : null;
        $problems = [];

        foreach ([
            'country' => [DealingFigure::namesACountry($key) || $where === EntityAttribute::IN_A_COUNTRY, '/^[A-Z]{2}$/', 'not_a_country_code'],
            'state' => [DealingFigure::namesAState($key) || $where === EntityAttribute::IN_A_STATE, '/^[A-Z0-9][A-Z0-9._-]{0,47}$/', 'not_a_state_on_the_register'],
        ] as $field => [$isNeeded, $shape, $problem]) {
            $given = $spec[$field] ?? null;

            if (! $isNeeded && array_key_exists($field, $spec)) {
                $problems[] = 'unknown_keys:'.$name;
            } elseif ($isNeeded && (! is_string($given) || preg_match($shape, $given) !== 1)) {
                $problems[] = $problem.':'.$name;
            }
        }

        return $problems;
    }

    /**
     * Whether this input may be read as a set, and from what.
     *
     * Every one of these is an **authoring-time** refusal, caught where
     * `LegalRuleRegistry::versionProblemsWith()` is the only gate, rather than a run-time gap.
     * That is not a preference: `RuleEvaluator::evaluate()` revalidates and *throws*, and
     * `ObligationEngine` has no catch around it, so a declaration that is wrong in a way only the
     * engine notices does not degrade one obligation to unknown — it aborts an entity's whole
     * evaluation.
     *
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    private static function problemsWithReading(string $name, array $spec, string $type, string $source): array
    {
        $reads = $spec['reads'] ?? self::READS_ONE;

        if (! is_string($reads) || ! in_array($reads, self::READINGS, true)) {
            return ['malformed_reads:'.$name];
        }

        $problems = [];

        if ($reads === self::READS_ORDERED_SET) {
            $orderUnit = $spec['order_unit'] ?? null;

            // Required, and never defaulted. The position is the figure the order is taken on, and
            // a figure whose unit is implied is a figure whose order is implied — the one thing an
            // ordered quantifier exists to make explicit.
            if (! is_string($orderUnit) || self::problemsWithUnit($orderUnit) !== []) {
                $problems[] = 'the_unit_of_the_order_is_not_stated:'.$name;
            }
        } elseif (array_key_exists('order_unit', $spec)) {
            // Nothing but an ordered set has positions to carry a unit for, so the key on anything
            // else is a curator believing they declared an order — on an input whose evidence will
            // arrive with no positions at all. Said rather than ignored, and checked for a `reads`
            // that is absent as well as one that is present, because `reads: one` is the default
            // and `order_unit` with no `reads` is the likeliest way to write this mistake.
            $problems[] = 'order_unit_without_an_ordered_set:'.$name;
        }

        if (! self::isASetReading($reads)) {
            return $problems;
        }

        if ($source === self::FROM_DERIVED) {
            // Every figure in the catalogue is one money sum over one window, and `FactEvidence`
            // already refuses any non-decimal derived input.
            $problems[] = 'a_derived_figure_is_not_a_set:'.$name;
        }

        if ($source === self::FROM_SALE) {
            // One line has one category. `RateDecision` groups lines *by* the attribute's value, so
            // a set read has no meaning inside that grouping.
            $problems[] = 'a_sale_attribute_is_not_a_set:'.$name;
        }

        if ($source === self::FROM_RECORD) {
            // One row holds one value of each field.
            $problems[] = 'a_recorded_field_is_not_a_set:'.$name;
        }

        if ($source === self::FROM_ENTITY) {
            // One form, one day it was formed, and how many places there are is a number.
            $problems[] = 'the_company_has_one_of_it:'.$name;
        }

        if (! in_array($type, self::SETTABLE_TYPES, true)) {
            $problems[] = 'a_set_of_this_type_is_not_defined:'.$name;
        }

        if ($source === self::FROM_FACT) {
            $key = $spec['fact_key'] ?? null;

            if (is_string($key) && LegalFactKey::exists($key)) {
                if (LegalFactKey::recordsOneStateOverTime($key)) {
                    // Three kinds record one state over time, and their rows are revisions rather
                    // than things. A set of them would be a set of corrections.
                    $problems[] = 'a_set_is_not_recorded_for_this_kind:'.$name;
                }

                if (LegalFactKey::isSensitive($key)) {
                    // §5's protected kinds. A set read puts the matched count into a trace that
                    // `ObligationEngine` persists into `applicability_reason`, and a count beside a
                    // one-element list of literals names the member exactly — so the masking line
                    // is held here, mechanically, rather than by a convention about trace contents
                    // that a singleton list breaks.
                    $problems[] = 'a_set_is_not_read_from_a_sensitive_kind:'.$name;
                }
            }
        }

        return $problems;
    }

    /**
     * A unit is `currency:AED`, `percent`, `days`, `months`, `years` or `count`.
     *
     * @return list<string>
     */
    public static function problemsWithUnit(string $unit): array
    {
        if (in_array($unit, self::UNITS, true)) {
            return [];
        }

        if (preg_match('/^currency:[A-Z]{3}$/', $unit) === 1) {
            return [];
        }

        return ['malformed_unit'];
    }

    public static function isOrdered(string $type): bool
    {
        return in_array($type, self::ORDERED, true);
    }

    /**
     * What is wrong with a literal of this type, or an empty list.
     *
     * Shared by the expression validator (which checks the literals a rule compares against) and the
     * evaluator (which checks the evidence it is handed), so a rule and its evidence are held to one
     * definition of what a value of each type is.
     *
     * @return list<string>
     */
    public static function problemsWithValue(string $type, mixed $value, string $name): array
    {
        // A float never passes, whatever the type. §7 asks for exact decimal arithmetic, and the
        // moment a rate arrives as a float the exactness is already gone — rounding it here would
        // hide that rather than fix it. Integers are accepted and widened, because an integer is
        // exact.
        if (is_float($value)) {
            return ['float_is_not_exact:'.$name];
        }

        return match ($type) {
            self::DECIMAL => self::problemsWithDecimal($value, $name),
            self::INTEGER => is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1)
                ? []
                : ['not_an_integer:'.$name],
            self::STRING => is_string($value) && $value !== '' ? [] : ['not_a_string:'.$name],
            self::DATE => is_string($value) && self::isDate($value) ? [] : ['not_a_date:'.$name],
            self::BOOLEAN => is_bool($value) ? [] : ['not_a_boolean:'.$name],
            self::COUNTRY_CODE => is_string($value) && preg_match('/^[A-Za-z]{2}$/', $value) === 1
                ? []
                : ['not_a_country_code:'.$name],
            default => ['unknown_type:'.$name],
        };
    }

    /** @return list<string> */
    private static function problemsWithDecimal(mixed $value, string $name): array
    {
        if (is_int($value)) {
            return [];
        }

        if (! is_string($value) || $value === '') {
            return ['not_a_decimal:'.$name];
        }

        try {
            BigDecimal::of($value);
        } catch (MathException) {
            return ['not_a_decimal:'.$name];
        }

        return [];
    }

    /** A real calendar date, not merely something shaped like one. */
    private static function isDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) !== 1) {
            return false;
        }

        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]);
    }
}

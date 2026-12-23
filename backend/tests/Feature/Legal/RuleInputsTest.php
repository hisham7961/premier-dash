<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Tax\SaleAttribute;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The typed evidence a rule may read.
 *
 * No database: a declaration is validated before anything is stored, and a validator that needed a
 * connection would be a validator somebody skipped during an import.
 */
final class RuleInputsTest extends TestCase
{
    #[Test]
    public function a_well_formed_declaration_has_no_problems(): void
    {
        self::assertSame([], RuleInputs::problemsWith([
            'turnover_12m' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:AED',
                'period' => 'rolling_12_months',
                'label' => 'Taxable turnover, last 12 months',
                'label_ar' => 'الإيرادات الخاضعة للضريبة خلال 12 شهراً',
            ],
            'employees' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
            'market' => [
                'type' => RuleInputs::COUNTRY_CODE,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::MARKET,
                'values' => ['AE', 'SA', 'KW'],
            ],
        ]));
    }

    #[Test]
    public function an_empty_declaration_is_not_itself_wrong(): void
    {
        // `['always' => true]` reads nothing, and a rule that reads nothing but references an input is
        // caught by the expression validator instead. Two validators, one problem each.
        self::assertSame([], RuleInputs::problemsWith([]));
    }

    #[Test]
    public function a_positional_list_is_refused_because_a_reference_is_by_name(): void
    {
        self::assertSame(
            ['not_keyed_by_name:inputs'],
            RuleInputs::problemsWith([['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_SUPPLIED]]),
        );
    }

    #[Test]
    public function something_that_is_not_a_list_at_all_is_refused(): void
    {
        self::assertSame(['not_a_list:inputs'], RuleInputs::problemsWith('turnover'));
        self::assertSame(['not_a_list:inputs'], RuleInputs::problemsWith(null));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function malformedNames(): iterable
    {
        yield 'starts with a digit' => ['1turnover', 'malformed_name:1turnover'];
        yield 'upper case' => ['Turnover', 'malformed_name:Turnover'];
        yield 'a dot' => ['vat.turnover', 'malformed_name:vat.turnover'];
        yield 'a single letter' => ['t', 'malformed_name:t'];
        yield 'empty' => ['', 'malformed_name:'];
    }

    #[Test]
    #[DataProvider('malformedNames')]
    public function an_input_name_is_a_readable_identifier_or_nothing(string $name, string $problem): void
    {
        $problems = RuleInputs::problemsWith([
            $name => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_SUPPLIED],
        ]);

        self::assertContains($problem, $problems);
    }

    #[Test]
    public function a_type_outside_the_closed_list_is_refused(): void
    {
        self::assertSame(
            ['unknown_type:turnover'],
            RuleInputs::problemsWith(['turnover' => ['type' => 'money', 'source' => RuleInputs::FROM_SUPPLIED]]),
        );
    }

    #[Test]
    public function an_unknown_source_is_refused(): void
    {
        self::assertContains(
            'unknown_source:turnover',
            RuleInputs::problemsWith(['turnover' => [
                'type' => RuleInputs::INTEGER,
                'source' => 'guessed',
            ]]),
        );
    }

    #[Test]
    public function a_fact_source_must_name_a_declared_fact_key(): void
    {
        // An input bound to a key nobody declared can never be supplied, so the rule would read
        // `unknown` for ever and the trace would not say why.
        //
        // Assembled at run time rather than written as a `'fact_key' => '...'` literal:
        // `LegalBoundaryTest` greps the tree for that shape to catch a typo in a real key, and this is
        // a negative case rather than a typo. Asserting it is undeclared keeps the test honest — if
        // somebody ever adds this key to the catalogue, this fails instead of quietly passing.
        $undeclared = 'number_of'.'_people';
        self::assertFalse(LegalFactKey::exists($undeclared), 'this case needs a key nobody declared');

        self::assertContains(
            'unknown_fact_key:headcount',
            RuleInputs::problemsWith(['headcount' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => $undeclared,
            ]]),
        );

        self::assertContains(
            'unknown_fact_key:headcount',
            RuleInputs::problemsWith(['headcount' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
            ]]),
        );
    }

    #[Test]
    public function a_fact_key_on_an_input_that_is_not_from_a_fact_is_refused(): void
    {
        // It would read as provenance the input does not have: a derived figure is computed, and
        // naming a fact key beside it suggests somebody recorded it.
        self::assertContains(
            'fact_key_without_a_fact_source:turnover',
            RuleInputs::problemsWith(['turnover' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_DERIVED,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ]]),
        );
    }

    #[Test]
    public function a_derived_input_naming_a_figure_nothing_computes_is_refused(): void
    {
        self::assertContains(
            'unknown_derived_key:turnover_12m',
            RuleInputs::problemsWith(['turnover_12m' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:AED',
                'period' => 'rolling_12_months',
                'derived_key' => 'gross_profit',
            ]]),
        );
    }

    #[Test]
    public function a_derived_input_with_no_figure_named_is_accepted_and_answered_with_a_gap(): void
    {
        // Deliberately not refused. Rules were storable before the catalogue existed, and a
        // validator that newly rejects what it previously stored makes those rows throw rather
        // than answer — which `RuleEvaluator` documents as meaning "changed outside the
        // registry". `FactEvidenceTest` holds the other half: the gap says what is missing.
        self::assertSame(
            [],
            RuleInputs::problemsWith(['turnover_12m' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:AED',
                'period' => 'rolling_12_months',
            ]]),
        );
    }

    #[Test]
    public function a_derived_key_on_an_input_that_is_not_derived_is_refused(): void
    {
        self::assertContains(
            'derived_key_without_a_derived_source:turnover_12m',
            RuleInputs::problemsWith(['turnover_12m' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_SUPPLIED,
                'unit' => 'currency:AED',
                'derived_key' => DerivedFigure::TURNOVER,
            ]]),
        );
    }

    #[Test]
    public function a_window_outside_the_closed_vocabulary_is_refused(): void
    {
        // "annually" and "yearly" and "per year" in three packs are three strings nothing can
        // group, and a window nothing can group is a threshold nothing can compare.
        self::assertContains(
            'unknown_period:turnover_12m',
            RuleInputs::problemsWith(['turnover_12m' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:AED',
                'period' => 'the last twelve months',
                'derived_key' => DerivedFigure::TURNOVER,
            ]]),
        );
    }

    #[Test]
    public function a_sale_input_must_name_an_attribute_the_platform_declares(): void
    {
        // An attribute nobody declared can never be read off a sale, so the rule would answer
        // `unknown` for ever with nothing to say why. Refused when the rule is written.
        self::assertContains(
            'unknown_sale_key:goods',
            RuleInputs::problemsWith(['goods' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_SALE,
                'sale_key' => 'whatever_the_product_is_called',
            ]]),
        );
    }

    #[Test]
    public function a_sale_input_with_no_attribute_at_all_is_refused(): void
    {
        self::assertContains(
            'unknown_sale_key:goods',
            RuleInputs::problemsWith(['goods' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_SALE,
            ]]),
        );
    }

    #[Test]
    public function a_sale_attribute_that_does_not_answer_the_declared_type_is_refused(): void
    {
        // A category path compared with `>` is the comparison a typed DSL exists to refuse, and
        // refusing it at authoring time is the whole point of declaring the type.
        self::assertContains(
            'sale_key_does_not_answer_this_type:goods',
            RuleInputs::problemsWith(['goods' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_SALE,
                'unit' => 'percent',
                'sale_key' => SaleAttribute::PRODUCT_CATEGORY,
            ]]),
        );
    }

    #[Test]
    public function a_sale_key_on_an_input_that_is_not_from_a_sale_is_refused(): void
    {
        // The same reason a fact key is refused on a derived input: it would read as provenance
        // the input does not have.
        self::assertContains(
            'sale_key_without_a_sale_source:goods',
            RuleInputs::problemsWith(['goods' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_SUPPLIED,
                'sale_key' => SaleAttribute::PRODUCT_CATEGORY,
            ]]),
        );
    }

    #[Test]
    public function a_sale_input_naming_a_declared_attribute_of_the_right_type_is_accepted(): void
    {
        self::assertSame(
            [],
            RuleInputs::problemsWith(['goods' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_SALE,
                'sale_key' => SaleAttribute::PRODUCT_CATEGORY,
            ]]),
        );
    }

    #[Test]
    public function a_decimal_without_a_unit_is_refused(): void
    {
        self::assertContains(
            'malformed_unit:turnover',
            RuleInputs::problemsWith(['turnover' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
            ]]),
        );
    }

    #[Test]
    public function a_unit_on_a_type_that_has_none_is_refused(): void
    {
        self::assertContains(
            'unit_on_a_type_that_has_none:resident',
            RuleInputs::problemsWith(['resident' => [
                'type' => RuleInputs::BOOLEAN,
                'source' => RuleInputs::FROM_SUPPLIED,
                'unit' => 'percent',
            ]]),
        );
    }

    /** @return iterable<string, array{string, bool}> */
    public static function units(): iterable
    {
        yield 'a currency' => ['currency:AED', true];
        yield 'percent' => ['percent', true];
        yield 'days' => ['days', true];
        yield 'count' => ['count', true];
        yield 'lower case currency' => ['currency:aed', false];
        yield 'a currency with no code' => ['currency:', false];
        yield 'four letters' => ['currency:AEDX', false];
        yield 'free text' => ['dirhams', false];
        yield 'empty' => ['', false];
    }

    #[Test]
    #[DataProvider('units')]
    public function a_unit_is_a_currency_code_or_one_of_the_named_measures(string $unit, bool $valid): void
    {
        self::assertSame($valid, RuleInputs::problemsWithUnit($unit) === []);
    }

    #[Test]
    public function a_vocabulary_belongs_only_to_the_types_that_can_have_one(): void
    {
        self::assertContains(
            'vocabulary_on_a_type_that_has_none:turnover',
            RuleInputs::problemsWith(['turnover' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:AED',
                'values' => ['high', 'low'],
            ]]),
        );

        foreach ([[], ['', 'b'], 'activity', [['nested']]] as $malformed) {
            self::assertContains(
                'malformed_vocabulary:activity',
                RuleInputs::problemsWith(['activity' => [
                    'type' => RuleInputs::STRING,
                    'source' => RuleInputs::FROM_SUPPLIED,
                    'values' => $malformed,
                ]]),
            );
        }
    }

    #[Test]
    public function an_unknown_key_in_a_specification_is_refused(): void
    {
        // Free keys are where an unvalidated figure would live. §35 forbids presenting one, and the
        // cheapest way to keep that promise is to refuse the place it would be written.
        self::assertContains(
            'unknown_keys:turnover',
            RuleInputs::problemsWith(['turnover' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:AED',
                'default' => '0',
            ]]),
        );
    }

    #[Test]
    public function only_the_three_measurable_types_are_ordered(): void
    {
        self::assertTrue(RuleInputs::isOrdered(RuleInputs::DECIMAL));
        self::assertTrue(RuleInputs::isOrdered(RuleInputs::INTEGER));
        self::assertTrue(RuleInputs::isOrdered(RuleInputs::DATE));

        // `>` on a country code is a question with no answer, and an engine that answered it would be
        // inventing an ordering nobody legislated.
        self::assertFalse(RuleInputs::isOrdered(RuleInputs::COUNTRY_CODE));
        self::assertFalse(RuleInputs::isOrdered(RuleInputs::STRING));
        self::assertFalse(RuleInputs::isOrdered(RuleInputs::BOOLEAN));
        self::assertFalse(RuleInputs::isOrdered('money'));
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function floats(): iterable
    {
        foreach (RuleInputs::TYPES as $type) {
            yield $type.' from a float' => [$type, 0.1];
            yield $type.' from a whole float' => [$type, 375000.0];
        }
    }

    #[Test]
    #[DataProvider('floats')]
    public function a_float_is_refused_whatever_the_type_says(string $type, mixed $value): void
    {
        // The handoff requires exact decimals rather than floats, and a float that reaches a threshold
        // test has already lost the exactness — rounding it here would hide that rather than fix it.
        self::assertSame(
            ['float_is_not_exact:x'],
            RuleInputs::problemsWithValue($type, $value, 'x'),
        );
    }

    #[Test]
    public function a_decimal_value_is_an_exact_string_or_an_integer(): void
    {
        foreach (['375000', '375000.00', '0', '-12.5', 375000, 0, -3] as $good) {
            self::assertSame([], RuleInputs::problemsWithValue(RuleInputs::DECIMAL, $good, 'x'), var_export($good, true));
        }

        foreach (['', 'a lot', '1,000', '12.5.1', true, [], null] as $bad) {
            self::assertSame(['not_a_decimal:x'], RuleInputs::problemsWithValue(RuleInputs::DECIMAL, $bad, 'x'), var_export($bad, true));
        }
    }

    #[Test]
    public function an_integer_value_may_arrive_as_a_digit_string(): void
    {
        foreach ([5, 0, -2, '5', '-2'] as $good) {
            self::assertSame([], RuleInputs::problemsWithValue(RuleInputs::INTEGER, $good, 'x'), var_export($good, true));
        }

        foreach (['5.0', '', 'five', true, null] as $bad) {
            self::assertSame(['not_an_integer:x'], RuleInputs::problemsWithValue(RuleInputs::INTEGER, $bad, 'x'), var_export($bad, true));
        }
    }

    #[Test]
    public function a_date_must_be_a_day_that_exists(): void
    {
        self::assertSame([], RuleInputs::problemsWithValue(RuleInputs::DATE, '2026-02-28', 'x'));
        self::assertSame([], RuleInputs::problemsWithValue(RuleInputs::DATE, '2028-02-29', 'x'));

        // Shaped like a date and not a date. A deadline on it would be a deadline nobody can meet.
        self::assertSame(['not_a_date:x'], RuleInputs::problemsWithValue(RuleInputs::DATE, '2026-02-30', 'x'));
        self::assertSame(['not_a_date:x'], RuleInputs::problemsWithValue(RuleInputs::DATE, '2026-13-01', 'x'));
        self::assertSame(['not_a_date:x'], RuleInputs::problemsWithValue(RuleInputs::DATE, '2026-1-1', 'x'));
        self::assertSame(['not_a_date:x'], RuleInputs::problemsWithValue(RuleInputs::DATE, '2026-02-28T00:00:00Z', 'x'));
    }

    #[Test]
    public function the_remaining_types_check_what_they_say_they_check(): void
    {
        self::assertSame([], RuleInputs::problemsWithValue(RuleInputs::BOOLEAN, false, 'x'));
        self::assertSame(['not_a_boolean:x'], RuleInputs::problemsWithValue(RuleInputs::BOOLEAN, 'false', 'x'));

        self::assertSame([], RuleInputs::problemsWithValue(RuleInputs::STRING, 'free_zone', 'x'));
        self::assertSame(['not_a_string:x'], RuleInputs::problemsWithValue(RuleInputs::STRING, '', 'x'));

        self::assertSame([], RuleInputs::problemsWithValue(RuleInputs::COUNTRY_CODE, 'ae', 'x'));
        self::assertSame(['not_a_country_code:x'], RuleInputs::problemsWithValue(RuleInputs::COUNTRY_CODE, 'ARE', 'x'));

        self::assertSame(['unknown_type:x'], RuleInputs::problemsWithValue('money', '1', 'x'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Ai\Research\RulesInBrief;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Legal\Rules\OutcomeWords;
use App\Domain\Legal\Rules\RuleOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a rule may say follows when it holds.
 *
 * Every figure a reader eventually sees passes through here, so this suite is mostly about the two
 * ways a figure goes wrong: arriving inexact, and arriving without saying what it measures.
 */
final class RuleOutcomeTest extends TestCase
{
    /** What a model is told of the rules is read out of the database. */
    use RefreshDatabase;

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function wellFormed(): iterable
    {
        yield 'applicability carries nothing' => [RuleOutcome::APPLICABILITY, []];

        yield 'a registration threshold' => [RuleOutcome::REGISTRATION_THRESHOLD, [
            'amount' => '375000',
            'unit' => 'currency:AED',
            'measured_over' => 'rolling_12_months',
            'basis' => 'Taxable supplies and imports',
        ]];

        // R10.17's relief, once for each thing a law may say about carrying a loss forward. The
        // numbers are fixtures and belong to no country.
        yield 'a loss relief for a number of years' => [RuleOutcome::LOSS_RELIEF, self::relief()];

        yield 'a loss relief with no end' => [RuleOutcome::LOSS_RELIEF, self::relief([
            'carry_forward' => 'indefinite',
            'carry_forward_years' => null,
            'cap' => '100',
        ])];

        yield 'a loss relief that only reaches back' => [RuleOutcome::LOSS_RELIEF, self::relief([
            'carry_forward' => 'none',
            'carry_forward_years' => null,
            'carry_back_years' => 1,
            'cap' => 0,
        ])];

        yield 'a deductible cost with no limit stated' => [RuleOutcome::DEDUCTIBLE_COST, self::cost()];

        yield 'a deductible cost the law limits' => [RuleOutcome::DEDUCTIBLE_COST, self::cost([
            'restriction' => 'Half of it, by an invented law',
            'restriction_ar' => 'نصفها، بموجب قانون مُختلَق',
        ])];

        yield 'a rate' => [RuleOutcome::RATE, [
            'rate' => '5',
            'unit' => 'percent',
            'basis' => 'Taxable supplies',
        ]];

        yield 'a full exemption' => [RuleOutcome::EXEMPTION, [
            'scope' => 'Bare land',
            'full' => true,
        ]];

        yield 'a partial exemption' => [RuleOutcome::EXEMPTION, [
            'scope' => 'Residential, first supply',
            'full' => false,
            'rate' => '0',
            'unit' => 'percent',
        ]];

        yield 'a due date as an offset' => [RuleOutcome::DUE_DATE, [
            'anchor' => 'period_end',
            'offset_days' => 28,
            'recurs' => 'quarter',
        ]];

        yield 'a due date as a calendar day' => [RuleOutcome::DUE_DATE, [
            'anchor' => 'financial_year_end',
            'offset_months' => 9,
            'day_of_month' => 28,
            'on_a_day_off' => RuleOutcome::NEXT_WORKING_DAY,
        ]];

        yield 'a daily penalty with a cap' => [RuleOutcome::PENALTY, [
            'amount' => '500',
            'unit' => 'currency:AED',
            'per' => 'day',
            'cap' => '10000',
        ]];

        yield 'a proportional penalty' => [RuleOutcome::PENALTY, [
            'rate' => '2',
            'unit' => 'percent',
            'per' => 'month',
            'basis' => 'Unpaid tax',
        ]];

        yield 'a filing requirement' => [RuleOutcome::FILING_REQUIREMENT, [
            'form' => 'VAT 201',
            'frequency' => 'quarter',
            'channel' => 'EmaraTax',
            'first_period_after_registration' => true,
        ]];

        yield 'record keeping' => [RuleOutcome::RECORD_KEEPING, [
            'years' => 5,
            'from' => 'period_end',
            'scope' => 'Tax invoices and credit notes',
        ]];

        yield 'a document a market requires' => [RuleOutcome::PRODUCT_REQUIREMENT, [
            'subject' => 'registration',
            'requirement' => 'required',
        ]];

        yield 'an ingredient with a limit' => [RuleOutcome::PRODUCT_REQUIREMENT, [
            'subject' => 'ingredient',
            'requirement' => 'restricted',
            'names' => 'Invented preservative',
            'limit' => '0.5',
            'unit' => 'percent',
        ]];

        yield 'where a supply takes place' => [RuleOutcome::CROSS_BORDER_TREATMENT, [
            'question' => 'place_of_supply',
            'answer' => 'destination_country',
        ]];

        yield 'a document a border requires' => [RuleOutcome::CROSS_BORDER_TREATMENT, [
            'question' => 'customs_and_origin',
            'answer' => 'document_required',
            'names' => 'Invented certificate of origin',
        ]];

        yield 'a quorum for one kind of meeting' => [RuleOutcome::MEETING_QUORUM, [
            'share' => '50.5', 'unit' => 'percent', 'body' => 'shareholders_ordinary', 'notice_days' => 21,
        ]];

        yield 'a form of company and what it asks' => [RuleOutcome::ENTITY_FORM, [
            'form' => 'invented_closed_company',
            'called' => 'Invented closed company',
            'called_ar' => 'شركة مغلقة مُختلَقة',
            'least_capital' => '1000.50',
            'unit' => 'currency:XTS',
            'most_held_from_abroad' => '40.5',
            'needs_a_local_partner' => true,
            'least_owners' => 2,
            'most_owners' => 9,
        ]];

        yield 'a duty an event gives rise to' => [RuleOutcome::EVENT_DUTY, [
            'form' => 'Invented notice of a transfer of shares',
            'on_event' => 'share_transfer',
        ]];

        yield 'a licence that runs for a year' => [RuleOutcome::RENEWAL_CYCLE, [
            'renews' => 'licence',
            'every_months' => 12,
            'notice_days' => 45,
            'days_before_end' => 5,
        ]];

        yield 'a profit nothing divides' => [RuleOutcome::PROFIT_DIVISION, ['tax' => 'corporate_income', 'divided_by' => 'whole_profit']];

        yield 'a profit divided by the accounts of the place' => [RuleOutcome::PROFIT_DIVISION, [
            'tax' => 'corporate_income',
            'divided_by' => 'own_result',
            'what_counts' => 'The profit of the branch by its own accounts, in an invented law',
            'what_counts_ar' => 'ربح الفرع بحسب حساباته، في قانون مُختلَق',
        ]];

        yield 'a profit divided by shares' => [RuleOutcome::PROFIT_DIVISION, self::division(['for_its_parts' => true])];

        yield 'a profit from abroad that is left out' => [RuleOutcome::DOUBLE_TAX_RELIEF, [
            'tax' => 'corporate_income', 'relief_method' => 'exemption', 'left_out_percent' => '95', 'losses_too' => false,
        ]];

        yield 'tax paid abroad that comes off without a limit' => [RuleOutcome::DOUBLE_TAX_RELIEF, [
            'tax' => 'corporate_income', 'relief_method' => 'credit', 'credit_limit' => 'none', 'over_a_treaty' => true,
        ]];

        yield 'tax paid abroad that comes off up to a limit' => [RuleOutcome::DOUBLE_TAX_RELIEF, self::creditAbroad()];
    }

    /**
     * A credit for tax paid abroad that says everything it has to, by an invented law.
     *
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function creditAbroad(array $with = []): array
    {
        return [
            'tax' => 'corporate_income',
            'relief_method' => 'credit',
            'credit_limit' => 'share_of_the_tax',
            'income_counted' => 'after_costs',
            'limited_for' => 'each_country',
            ...$with,
        ];
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function division(array $with = []): array
    {
        return [
            'tax' => 'corporate_income',
            'divided_by' => 'shares',
            'sales_parts' => 2,
            'wages_parts' => 1,
            'divided_when' => 'after_adjustments',
            ...$with,
        ];
    }

    /**
     * A loss relief that says everything it has to, for a case to change one thing about.
     *
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function relief(array $with = []): array
    {
        return [
            'tax' => 'corporate_income',
            'carry_forward' => 'years',
            'carry_forward_years' => 4,
            'cap' => '60.5',
            'unit' => 'percent',
            'basis' => 'A fixture, and the law of nowhere',
            ...$with,
        ];
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function cost(array $with = []): array
    {
        return [
            'tax' => 'corporate_income',
            'scope' => 'rent',
            'evidence' => 'An invented lease in the company\'s name',
            'evidence_ar' => 'عقد إيجار مُختلَق باسم الشركة',
            ...$with,
        ];
    }

    #[Test]
    #[DataProvider('wellFormed')]
    public function a_well_formed_outcome_has_no_problems(string $kind, array $outcome): void
    {
        self::assertSame([], RuleOutcome::problemsWith($kind, $outcome));
    }

    #[Test]
    public function every_kind_is_covered_by_a_case_above(): void
    {
        $covered = [];

        foreach (self::wellFormed() as [$kind, $outcome]) {
            $covered[$kind] = true;
        }

        // Adding a kind without a case would otherwise leave its field table asserted by nothing.
        self::assertSame([], array_values(array_diff(RuleOutcome::KINDS, array_keys($covered))));
    }

    /** @return iterable<string, array{string, array<string, mixed>, list<string>}> */
    public static function saysNothingUsable(): iterable
    {
        $product = RuleOutcome::PRODUCT_REQUIREMENT;
        $crossing = RuleOutcome::CROSS_BORDER_TREATMENT;

        yield 'a subject nobody declared' => [$product, ['subject' => 'price', 'requirement' => 'required'], ['malformed:subject']];

        yield 'a phrase that is required' => [
            $product,
            ['subject' => 'label_phrase', 'requirement' => 'required', 'names' => 'Cures everything'],
            ['a_requirement_this_subject_cannot_carry:label_phrase'],
        ];

        yield 'a safety document with no name' => [
            $product, ['subject' => 'safety_document', 'requirement' => 'required'], ['needs_a_name:safety_document'],
        ];

        yield 'a label element no label record can hold' => [
            $product,
            ['subject' => 'label_element', 'requirement' => 'required', 'names' => 'mood'],
            ['a_name_no_record_can_hold:label_element'],
        ];

        yield 'a restriction with no limit' => [
            $product,
            ['subject' => 'ingredient', 'requirement' => 'restricted', 'names' => 'Invented preservative'],
            ['needs_a_limit:ingredient'],
        ];

        yield 'a limit with no unit' => [
            $product,
            ['subject' => 'ingredient', 'requirement' => 'restricted', 'names' => 'Invented preservative', 'limit' => '1'],
            ['needs_a_unit:limit'],
        ];

        yield 'a limit on a registration' => [
            $product,
            ['subject' => 'registration', 'requirement' => 'required', 'limit' => '1', 'unit' => 'percent'],
            ['a_limit_on_a_subject_that_has_none:registration'],
        ];

        yield 'an answer from another question' => [
            $crossing,
            ['question' => 'place_of_supply', 'answer' => 'no_exposure'],
            ['an_answer_this_question_does_not_have:place_of_supply'],
        ];

        yield 'a country for an answer' => [
            $crossing,
            ['question' => 'place_of_supply', 'answer' => 'KW'],
            ['an_answer_this_question_does_not_have:place_of_supply'],
        ];

        yield 'a document with no name' => [
            $crossing,
            ['question' => 'customs_and_origin', 'answer' => 'document_required'],
            ['needs_a_name:document_required'],
        ];

        yield 'a capital in no currency' => [
            RuleOutcome::ENTITY_FORM,
            ['form' => 'invented_company', 'called' => 'Invented', 'called_ar' => 'مُختلَقة', 'least_capital' => '1000', 'unit' => 'percent'],
            ['a_capital_is_in_a_currency:entity_form'],
        ];

        yield 'more than the whole held from abroad' => [
            RuleOutcome::ENTITY_FORM,
            ['form' => 'invented_company', 'called' => 'Invented', 'called_ar' => 'مُختلَقة', 'most_held_from_abroad' => '120'],
            ['a_holding_is_between_0_and_100:entity_form'],
        ];

        yield 'notice of a thing nobody can see coming' => [
            RuleOutcome::EVENT_DUTY,
            ['form' => 'Invented notice', 'on_event' => 'share_transfer', 'notice_days' => 30],
            ['notice_is_for_something_still_to_come:event_duty'],
        ];

        yield 'a renewal somebody hears of after its last day' => [
            RuleOutcome::RENEWAL_CYCLE,
            ['renews' => 'licence', 'every_months' => 12, 'notice_days' => 5, 'days_before_end' => 10],
            ['the_notice_comes_before_the_last_day:renewal_cycle'],
        ];
    }

    /** @param  list<string>  $problems */
    #[Test]
    #[DataProvider('saysNothingUsable')]
    public function a_requirement_or_a_treatment_nobody_could_act_on_is_refused(string $kind, array $outcome, array $problems): void
    {
        self::assertSame($problems, RuleOutcome::problemsWith($kind, $outcome));
    }

    #[Test]
    public function a_kind_nobody_declared_is_refused(): void
    {
        self::assertSame(['unknown_kind:estimate'], RuleOutcome::problemsWith('estimate', []));
    }

    #[Test]
    public function an_outcome_that_is_not_a_field_map_is_refused(): void
    {
        self::assertSame(['not_an_outcome:rate'], RuleOutcome::problemsWith(RuleOutcome::RATE, '5%'));
        self::assertSame(['not_an_outcome:rate'], RuleOutcome::problemsWith(RuleOutcome::RATE, null));
        self::assertSame(['not_keyed_by_field:rate'], RuleOutcome::problemsWith(RuleOutcome::RATE, ['5', 'percent']));
    }

    #[Test]
    public function an_applicability_rule_may_not_smuggle_a_figure(): void
    {
        // A rate riding along on a yes/no is a rate nobody approved as a rate — and it would still be
        // displayed.
        self::assertSame(
            ['unknown_field:rate'],
            RuleOutcome::problemsWith(RuleOutcome::APPLICABILITY, ['rate' => '5']),
        );
    }

    #[Test]
    public function a_field_outside_the_table_is_refused(): void
    {
        self::assertContains(
            'unknown_field:estimated_rate',
            RuleOutcome::problemsWith(RuleOutcome::RATE, [
                'rate' => '5',
                'unit' => 'percent',
                'estimated_rate' => '5.5',
            ]),
        );
    }

    #[Test]
    public function a_required_field_that_is_absent_or_null_is_reported(): void
    {
        self::assertSame(
            ['missing:form'],
            RuleOutcome::problemsWith(RuleOutcome::FILING_REQUIREMENT, ['frequency' => 'year']),
        );

        self::assertSame(
            ['missing:form'],
            RuleOutcome::problemsWith(RuleOutcome::FILING_REQUIREMENT, ['form' => null, 'frequency' => 'year']),
        );
    }

    #[Test]
    public function a_figure_is_an_exact_decimal_and_never_a_float(): void
    {
        self::assertSame(
            ['float_is_not_exact:rate'],
            RuleOutcome::problemsWith(RuleOutcome::RATE, ['rate' => 5.0, 'unit' => 'percent']),
        );

        self::assertSame(
            ['not_a_decimal:amount'],
            RuleOutcome::problemsWith(RuleOutcome::REGISTRATION_THRESHOLD, [
                'amount' => '375,000',
                'unit' => 'currency:AED',
                'measured_over' => 'year',
            ]),
        );
    }

    #[Test]
    public function a_figure_without_a_unit_is_refused(): void
    {
        self::assertContains(
            'needs_a_unit:rate',
            RuleOutcome::problemsWith(RuleOutcome::PENALTY, ['rate' => '2', 'per' => 'month']),
        );

        self::assertContains(
            'needs_a_unit:cap',
            RuleOutcome::problemsWith(RuleOutcome::PENALTY, ['cap' => '10000', 'per' => 'day', 'amount' => null]),
        );
    }

    #[Test]
    public function a_period_and_an_anchor_come_from_their_vocabularies(): void
    {
        // "Annually" and "yearly" and "per year" in three packs are three strings nothing can group.
        self::assertContains(
            'malformed:frequency',
            RuleOutcome::problemsWith(RuleOutcome::FILING_REQUIREMENT, ['form' => 'VAT 201', 'frequency' => 'annually']),
        );

        self::assertContains(
            'malformed:anchor',
            RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, ['anchor' => 'whenever', 'offset_days' => 28]),
        );

        // What a day off does to a date is one of two things a law can say, and never a guess.
        self::assertContains(
            'malformed:on_a_day_off',
            RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 28, 'on_a_day_off' => 'nearest_working_day']),
        );
    }

    #[Test]
    public function a_day_of_the_month_stops_at_twenty_eight(): void
    {
        // A statutory "last day of the month" is an anchor with an offset, not a day number, and
        // writing it as 31 is how a February deadline becomes a date that does not exist.
        self::assertSame([], RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, [
            'anchor' => 'fixed_date',
            'day_of_month' => 28,
            'month_of_year' => 3,
        ]));

        self::assertContains('malformed:day_of_month', RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, [
            'anchor' => 'fixed_date',
            'day_of_month' => 31,
        ]));

        self::assertContains('malformed:month_of_year', RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, [
            'anchor' => 'fixed_date',
            'day_of_month' => 1,
            'month_of_year' => 13,
        ]));
    }

    #[Test]
    public function a_due_date_that_names_no_date_is_refused(): void
    {
        // "Due at some point after the period" is not a deadline anybody can meet, and §1 forbids
        // inventing the one it probably meant.
        self::assertContains(
            'needs_an_offset_or_a_date:due_date',
            RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, ['anchor' => 'period_end']),
        );

        self::assertContains(
            'a_fixed_date_needs_a_day:due_date',
            RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, ['anchor' => 'fixed_date', 'offset_days' => 5]),
        );
    }

    #[Test]
    public function what_a_rule_across_a_border_answers_is_said_in_words(): void
    {
        $said = OutcomeWords::of(RuleOutcome::CROSS_BORDER_TREATMENT, ['question' => 'tax_residence', 'answer' => 'residence_indicated']);

        self::assertStringContainsString('It points to residence', (string) $said['en']);
        self::assertStringContainsString('يشير إلى الإقامة', (string) $said['ar']);
    }

    #[Test]
    public function an_amount_is_told_in_its_currency_and_never_in_the_code_a_rule_keeps_it_in(): void
    {
        $said = OutcomeWords::of(RuleOutcome::REGISTRATION_THRESHOLD, ['amount' => '20000.000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months']);

        self::assertSame('20,000 KWD', OutcomeWords::figure('20000.000', 'currency:KWD'));
        self::assertStringNotContainsString('currency:', $said['en'].$said['ar']);
    }

    /** Of any month, and so said as itself and never as a number of a day. */
    #[Test]
    public function a_last_day_may_be_the_end_of_a_month_and_is_said_as_that(): void
    {
        $ends = ['anchor' => 'period_end', 'offset_months' => 5, 'last_day_of_month' => true];

        self::assertSame([], RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, $ends));
        self::assertSame([], RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, ['anchor' => 'fixed_date', 'month_of_year' => 2, 'last_day_of_month' => true]));
        self::assertSame(['the_last_day_is_not_beside_another:due_date'], RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, [...$ends, 'day_of_month' => 28]));
        self::assertSame(['needs_an_offset_or_a_date:due_date'], RuleOutcome::problemsWith(RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'last_day_of_month' => false]));

        $said = OutcomeWords::of(RuleOutcome::DUE_DATE, [...$ends, 'offset_days' => 3]);
        self::assertStringStartsWith('5 months, the last day of that month, 3 days', $said['en']);
        self::assertStringStartsWith('5 أشهر، آخر يوم من ذلك الشهر، 3 أيام', $said['ar']);
        // What a model may propose is what the form takes.
        self::assertStringContainsString('last_day_of_month', RulesInBrief::said());
    }

    #[Test]
    public function a_penalty_must_say_what_it_costs(): void
    {
        // Otherwise this platform would be describing "some penalty applies", which §35 treats as a
        // fabricated obligation rather than a known one.
        self::assertContains(
            'needs_an_amount_or_a_rate:penalty',
            RuleOutcome::problemsWith(RuleOutcome::PENALTY, ['basis' => 'Late filing']),
        );

        // A cap only means something on something that accrues.
        self::assertContains(
            'a_cap_needs_a_period:penalty',
            RuleOutcome::problemsWith(RuleOutcome::PENALTY, [
                'amount' => '500',
                'unit' => 'currency:AED',
                'cap' => '10000',
            ]),
        );
    }

    #[Test]
    public function a_part_of_a_period_is_charged_the_way_the_rule_says_or_not_at_all_stated(): void
    {
        $monthly = ['rate' => '2', 'unit' => 'percent', 'per' => 'month'];

        foreach ([[], ['part_period' => RuleOutcome::PART_IN_FULL], ['part_period' => RuleOutcome::PART_BY_THE_DAY, 'period_days' => 30]] as $stated) {
            self::assertSame([], RuleOutcome::problemsWith(RuleOutcome::PENALTY, [...$monthly, ...$stated]));
        }

        // Half a day count, either half.
        foreach ([['part_period' => RuleOutcome::PART_BY_THE_DAY], ['part_period' => RuleOutcome::PART_IN_FULL, 'period_days' => 30], ['period_days' => 365]] as $half) {
            self::assertContains(
                'by_the_day_needs_the_days_in_a_period:penalty',
                RuleOutcome::problemsWith(RuleOutcome::PENALTY, [...$monthly, ...$half]),
            );
        }

        // A day has no part, and neither does a charge made once.
        foreach ([['per' => 'day'], ['per' => null]] as $per) {
            self::assertContains(
                'a_part_needs_a_period_of_months:penalty',
                RuleOutcome::problemsWith(RuleOutcome::PENALTY, [...$monthly, ...$per, 'part_period' => RuleOutcome::PART_IN_FULL]),
            );
        }
    }

    #[Test]
    public function a_full_exemption_has_no_rate_beside_it(): void
    {
        self::assertContains(
            'a_full_exemption_has_no_rate:exemption',
            RuleOutcome::problemsWith(RuleOutcome::EXEMPTION, [
                'scope' => 'Bare land',
                'full' => true,
                'rate' => '5',
                'unit' => 'percent',
            ]),
        );
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function reliefsThatSayTooLittleOrTooMuch(): iterable
    {
        // The four things nothing may be assumed about. Read as silence, each would be a larger
        // relief than anybody approved, and a smaller tax.
        yield 'no tax' => [['tax' => null], ['missing:tax']];
        yield 'no word on carrying forward' => [
            ['carry_forward' => null, 'carry_forward_years' => null],
            ['missing:carry_forward'],
        ];
        yield 'no ceiling' => [['cap' => null], ['missing:cap']];
        yield 'a ceiling with no unit' => [['unit' => null], ['missing:unit', 'needs_a_unit:cap']];

        // A tax with no losses to carry.
        yield 'the sales tax' => [['tax' => 'vat'], ['this_tax_bears_no_losses:loss_relief']];
        yield 'a tax nobody knows' => [['tax' => 'window_tax'], ['malformed:tax']];

        // The word and the number are one answer.
        yield 'years, and no number' => [['carry_forward_years' => null], ['needs_a_number_of_years:loss_relief']];
        yield 'nought years' => [['carry_forward_years' => 0], ['needs_a_number_of_years:loss_relief']];
        yield 'never, for four years' => [['carry_forward' => 'none'], ['years_are_for_a_term_in_years:loss_relief']];
        yield 'for ever, for four years' => [['carry_forward' => 'indefinite'], ['years_are_for_a_term_in_years:loss_relief']];
        yield 'a word nobody declared' => [
            ['carry_forward' => 'unlimited', 'carry_forward_years' => null],
            ['malformed:carry_forward'],
        ];
        yield 'years as text' => [['carry_forward_years' => '4'], ['malformed:carry_forward_years']];
        yield 'fewer than nought' => [['carry_back_years' => -1], ['malformed:carry_back_years']];
        yield 'a mistyped year' => [['carry_forward_years' => 2026], ['malformed:carry_forward_years']];

        // A share of a profit, exactly.
        yield 'an amount for a ceiling' => [['unit' => 'currency:AED'], ['a_ceiling_is_a_percentage:loss_relief']];
        yield 'more than all of it' => [['cap' => '100.01'], ['a_ceiling_is_between_0_and_100:loss_relief']];
        yield 'less than none of it' => [['cap' => '-1'], ['a_ceiling_is_between_0_and_100:loss_relief']];
        yield 'a float' => [['cap' => 60.5], ['float_is_not_exact:cap']];
        yield 'words' => [['cap' => 'most of it'], ['not_a_decimal:cap']];
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('reliefsThatSayTooLittleOrTooMuch')]
    public function a_loss_relief_says_exactly_what_it_allows(array $with, array $problems): void
    {
        self::assertSame($problems, RuleOutcome::problemsWith(RuleOutcome::LOSS_RELIEF, self::relief($with)));
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function quorumsThatSayTooLittleOrTooMuch(): iterable
    {
        yield 'no share' => [['share' => null], ['missing:share']];
        yield 'an amount of money' => [['unit' => 'currency:AED'], ['a_quorum_is_a_percentage:meeting_quorum']];
        yield 'more than everybody' => [['share' => '100.01'], ['a_quorum_is_between_0_and_100:meeting_quorum']];
        yield 'a float' => [['share' => 50.5], ['float_is_not_exact:share']];
        yield 'a meeting nobody holds' => [['body' => 'the_neighbours'], ['malformed:body']];
        yield 'notice in words' => [['notice_days' => 'three weeks'], ['malformed:notice_days']];
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('quorumsThatSayTooLittleOrTooMuch')]
    public function a_quorum_says_how_much_of_the_company_and_of_which_meeting(array $with, array $problems): void
    {
        self::assertSame($problems, RuleOutcome::problemsWith(RuleOutcome::MEETING_QUORUM, [...['share' => '50', 'unit' => 'percent'], ...$with]));
    }

    #[Test]
    public function a_retention_period_is_named_once_and_only_once(): void
    {
        self::assertContains(
            'needs_a_period:record_keeping',
            RuleOutcome::problemsWith(RuleOutcome::RECORD_KEEPING, ['scope' => 'Invoices']),
        );

        self::assertContains(
            'one_period_only:record_keeping',
            RuleOutcome::problemsWith(RuleOutcome::RECORD_KEEPING, ['years' => 5, 'months' => 60]),
        );
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function costsThatSayTooLittleOrTooMuch(): iterable
    {
        yield 'no tax' => [['tax' => null], ['missing:tax']];
        yield 'a tax on what is sold' => [['tax' => 'vat'], ['this_tax_is_not_on_a_profit:deductible_cost']];
        yield 'no kind of cost' => [['scope' => null], ['missing:scope']];
        yield 'a kind no account is ever given' => [['scope' => 'entertainment'], ['malformed:scope']];

        // A rule that asks for nothing would read as a cost already allowed.
        yield 'no word on what to show for it' => [['evidence' => null], ['missing:evidence']];
        yield 'what to show for it in one language' => [['evidence_ar' => null], ['missing:evidence_ar']];
        yield 'a limit in one language' => [['restriction' => 'Half of it'], ['needs_both_languages:restriction']];

        // Nothing here may work out how much is deducted.
        yield 'an amount' => [['amount' => '500'], ['unknown_field:amount']];
        yield 'a verdict' => [['deductible' => true], ['unknown_field:deductible']];
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('costsThatSayTooLittleOrTooMuch')]
    public function a_deductible_cost_says_what_to_look_at_and_never_what_is_allowed(array $with, array $problems): void
    {
        self::assertSame($problems, RuleOutcome::problemsWith(RuleOutcome::DEDUCTIBLE_COST, self::cost($with)));
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function divisionsThatSayTooLittleOrTooMuch(): iterable
    {
        $without = ['sales_parts' => null, 'wages_parts' => null];

        yield 'no tax' => [['tax' => null], ['missing:tax']];
        yield 'a tax on what is sold' => [['tax' => 'vat'], ['only_a_tax_on_a_profit_is_divided:profit_division']];
        yield 'no word on how' => [
            ['divided_by' => null],
            ['missing:divided_by', 'a_weight_is_for_a_share:profit_division', 'a_moment_is_for_a_share:profit_division'],
        ];

        // A share of nothing would tax nothing, and nobody approved that.
        yield 'a share of nothing' => [$without, ['a_share_needs_a_weight:profit_division']];
        yield 'a share with a weight of nought' => [['sales_parts' => 0, 'wages_parts' => 0], ['a_share_needs_a_weight:profit_division']];
        yield 'a third written as a decimal' => [['sales_parts' => '33.33'], ['malformed:sales_parts']];
        yield 'a weight below nought' => [['sales_parts' => -1], ['malformed:sales_parts']];

        // Dividing first and adjusting first come to different taxes.
        yield 'no word on when' => [['divided_when' => null], ['a_share_needs_its_moment:profit_division']];
        yield 'the whole of it, by sales' => [
            ['divided_by' => 'whole_profit', 'divided_when' => null],
            ['a_weight_is_for_a_share:profit_division'],
        ];
        yield 'what was earned there, after the adjustments' => [[...$without, 'divided_by' => 'own_result'], ['a_moment_is_for_a_share:profit_division']];

        yield 'what counts, in one language' => [['what_counts' => 'Invented sales'], ['needs_both_languages:what_counts']];
        // The share is worked out from what was recorded, and a rule never states the answer.
        yield 'the share itself' => [['share' => '40'], ['unknown_field:share']];
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('divisionsThatSayTooLittleOrTooMuch')]
    public function a_division_of_a_profit_says_by_what_and_when(array $with, array $problems): void
    {
        self::assertSame($problems, RuleOutcome::problemsWith(RuleOutcome::PROFIT_DIVISION, self::division($with)));
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function reliefsFromDoubleTaxationSaidWrongly(): iterable
    {
        $unlimited = ['income_counted' => null, 'limited_for' => null];
        $exemption = [...$unlimited, 'relief_method' => 'exemption', 'credit_limit' => null];

        yield 'no tax' => [['tax' => null], ['missing:tax']];
        yield 'a tax on what is sold' => [['tax' => 'vat'], ['only_a_tax_on_a_profit_is_relieved:double_tax_relief']];
        yield 'no word on which way' => [['relief_method' => null], ['missing:relief_method']];

        // Every term is one somebody would otherwise have to assume.
        yield 'a credit that is silent about a limit' => [[...$unlimited, 'credit_limit' => null], ['a_credit_says_its_limit:double_tax_relief']];
        yield 'a limit nobody can measure' => [$unlimited, ['a_limit_says_how_it_is_measured:double_tax_relief']];
        yield 'a limit measured by half' => [['limited_for' => null], ['a_limit_says_how_it_is_measured:double_tax_relief']];
        yield 'no limit, and how it is measured' => [['credit_limit' => 'none'], ['a_limit_says_how_it_is_measured:double_tax_relief']];
        yield 'a credit that leaves something out' => [['left_out_percent' => '50'], ['this_is_asked_of_an_exemption:double_tax_relief']];

        yield 'an exemption of nobody knows how much' => [$exemption, ['an_exemption_says_how_much:double_tax_relief']];
        yield 'more than the whole of it' => [[...$exemption, 'left_out_percent' => '101'], ['a_part_left_out_is_up_to_a_hundred:double_tax_relief']];
        yield 'an exemption with the limit of a credit' => [
            [...$exemption, 'left_out_percent' => '100', 'credit_limit' => 'none'], ['this_is_asked_of_a_credit:double_tax_relief'],
        ];

        // What comes off is worked out from what was recorded, and a rule never states the answer.
        yield 'the credit itself' => [['amount' => '500'], ['unknown_field:amount']];
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('reliefsFromDoubleTaxationSaidWrongly')]
    public function a_relief_from_double_taxation_says_every_term_it_is_worked_out_by(array $with, array $problems): void
    {
        self::assertSame($problems, RuleOutcome::problemsWith(RuleOutcome::DOUBLE_TAX_RELIEF, self::creditAbroad($with)));
    }

    /** A rule about a kind no company can give an account would match nothing, and say so nowhere. */
    #[Test]
    public function the_costs_a_rule_may_name_are_the_kinds_an_account_is_sorted_into(): void
    {
        self::assertEqualsCanonicalizing(ExpenseCategory::all(), RuleOutcome::COSTS);
    }

    #[Test]
    public function a_count_is_a_whole_number_and_not_negative(): void
    {
        self::assertContains(
            'malformed:years',
            RuleOutcome::problemsWith(RuleOutcome::RECORD_KEEPING, ['years' => -1]),
        );

        self::assertContains(
            'malformed:years',
            RuleOutcome::problemsWith(RuleOutcome::RECORD_KEEPING, ['years' => '5']),
        );
    }

    #[Test]
    public function text_is_a_label_rather_than_a_document(): void
    {
        self::assertContains(
            'malformed:scope',
            RuleOutcome::problemsWith(RuleOutcome::RECORD_KEEPING, ['years' => 5, 'scope' => str_repeat('a', 121)]),
        );

        self::assertContains(
            'malformed:form',
            RuleOutcome::problemsWith(RuleOutcome::FILING_REQUIREMENT, ['form' => '', 'frequency' => 'year']),
        );
    }

    #[Test]
    public function the_field_table_is_what_the_builder_is_offered(): void
    {
        // One table, so what a curator is shown and what the validator accepts cannot drift.
        $fields = RuleOutcome::fieldsFor(RuleOutcome::REGISTRATION_THRESHOLD);

        self::assertSame(['amount', 'unit', 'measured_over', 'basis', 'measures', 'conversion_basis', 'conversion_day', 'tax', 'dated_by', 'ends_when_below'], array_keys($fields));
        self::assertSame(['type' => 'decimal', 'required' => true], $fields['amount']);
        self::assertSame(['type' => 'text', 'required' => false], $fields['basis']);

        self::assertSame([], RuleOutcome::fieldsFor(RuleOutcome::APPLICABILITY));
        self::assertSame([], RuleOutcome::fieldsFor('estimate'));
    }
}

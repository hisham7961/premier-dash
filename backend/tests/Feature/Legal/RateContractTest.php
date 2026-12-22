<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Obligations\ObligationPeriod;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\TaxWorking;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * What an approved rate says about itself, and which version of it governs which day.
 */
final class RateContractTest extends TestCase
{
    use BuildsASale, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBooks();
    }

    // What a rule may say.

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<string>}> */
    public static function termsOfARate(): iterable
    {
        yield 'none of it, as every rule before this said' => [[], []];
        yield 'all of it' => [[
            'taxable_base' => RateTerms::SALE_PRICE, 'price_treatment' => RateTerms::INCLUSIVE,
            'tax_currency' => 'AED', 'conversion_basis' => RateTerms::PUBLISHED,
        ], []];
        yield 'a base that belongs to another tax' => [
            ['taxable_base' => RateTerms::WAGES], ['this_tax_is_not_charged_on_that:taxable_base'],
        ];
        yield 'a base nobody has heard of' => [
            ['taxable_base' => 'whatever is left'], ['malformed:taxable_base'],
        ];
        yield 'a currency that is not a code' => [
            ['tax_currency' => 'dirhams'], ['malformed:tax_currency'],
        ];
        yield 'a share of the input tax, which is a base already' => [
            ['basis' => 'input_tax', 'taxable_base' => RateTerms::SALE_PRICE],
            ['this_rate_already_says_what_it_is_a_share_of:taxable_base'],
        ];
        yield 'an amount and not a percentage, in a currency of its own' => [
            ['unit' => 'currency:AED', 'tax_currency' => 'AED'], ['a_tax_currency_is_for_a_percentage:tax_currency'],
        ];
    }

    /**
     * @param  array<string, mixed>  $says
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('termsOfARate')]
    public function a_rate_may_say_what_it_is_charged_on_and_how(array $says, array $problems): void
    {
        self::assertSame($problems, RuleOutcome::problemsWith(RuleOutcome::RATE, [
            'rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT, ...$says,
        ]));
    }

    #[Test]
    public function only_a_tax_on_sales_can_be_inside_the_price(): void
    {
        self::assertSame(
            ['only_a_tax_on_sales_can_be_in_the_price:price_treatment'],
            RuleOutcome::problemsWith(RuleOutcome::RATE, [
                'rate' => '20', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, 'price_treatment' => RateTerms::INCLUSIVE,
            ]),
        );
    }

    #[Test]
    public function every_base_belongs_to_a_tax_and_has_a_name_in_both_languages(): void
    {
        foreach (RateTerms::BASES as $base => $taxes) {
            self::assertNotSame([], $taxes, $base);
            [$name, $nameAr] = RateTerms::nameOf($base);
            self::assertStringNotContainsString('_', $name, $base);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $nameAr);
        }

        foreach (TaxType::ESTIMABLE as $tax) {
            self::assertContains($tax, RateTerms::BASES[RateTerms::usualBase($tax)], $tax);
        }
    }

    // How long a window is.

    #[Test]
    public function a_rule_measures_over_as_many_months_as_its_law_does_and_writes_it_one_way(): void
    {
        foreach (['rolling_1_months', 'rolling_6_months', 'rolling_12_months', 'rolling_24_months', 'rolling_120_months'] as $window) {
            self::assertSame([], $this->threshold($window), $window);
            self::assertTrue(DerivedFigure::isWindow($window), $window);
        }

        foreach (['rolling_0_months', 'rolling_06_months', 'rolling_121_months', 'rolling_-1_months', 'rolling_six_months', 'rolling_6_month', 'last_6_months'] as $window) {
            self::assertNotSame([], $this->threshold($window), $window);
            self::assertFalse(DerivedFigure::isWindow($window), $window);
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function daysAWindowStarts(): iterable
    {
        yield 'six whole months to the end of June' => ['rolling_6_months', '2026-06-30', '2026-01-01'];
        yield 'six months to the middle of June' => ['rolling_6_months', '2026-06-15', '2025-12-16'];
        yield 'a year to the end of February' => ['rolling_12_months', '2026-02-28', '2025-03-01'];
        yield 'a year to a leap day' => ['rolling_12_months', '2024-02-29', '2023-03-01'];
        yield 'a year to the day before a leap day' => ['rolling_12_months', '2024-02-28', '2023-03-01'];
        yield 'two years to a leap day' => ['rolling_24_months', '2024-02-29', '2022-03-01'];
        yield 'one month to the end of March' => ['rolling_1_months', '2026-03-31', '2026-03-01'];
        yield 'three months to the end of a short month' => ['rolling_3_months', '2026-04-30', '2026-02-01'];
        yield 'three months to a day a short month does not have' => ['rolling_3_months', '2026-05-30', '2026-03-01'];
    }

    #[Test]
    #[DataProvider('daysAWindowStarts')]
    public function a_window_of_any_length_starts_on_the_day_that_makes_it_that_long(string $window, string $on, string $starts): void
    {
        [$from, $why] = (new DerivedFigures)->windowStartOn($this->entity, $window, CarbonImmutable::parse($on));

        self::assertNull($why);
        self::assertSame($starts, $from?->toDateString());
    }

    #[Test]
    public function a_window_of_any_length_is_measured_and_is_not_a_period_somebody_files_for(): void
    {
        foreach (['rolling_6_months', 'rolling_12_months', 'rolling_24_months'] as $window) {
            self::assertSame('rolling_threshold', ObligationPeriod::recurrenceFor($window), $window);
        }
    }

    // Which version governs which day.

    #[Test]
    public function a_rate_that_was_repealed_charges_nothing_after_its_last_day_and_the_gap_is_said(): void
    {
        $this->sold('1000.000', on: '2026-02-28');
        $this->sold('300.000', on: '2026-03-01');
        $this->vatRate('5', more: ['effectiveTo' => '2026-02-28']);

        $position = $this->position();
        [$before, $after] = $position['classification']['shapes'];

        self::assertSame([RateDecision::DECIDED, '50.000'], [$before['state'], $before['tax']->decimal()]);
        self::assertSame(RateDecision::NO_RULE_APPLIES, $after['state']);
        self::assertFalse($after['tax']->isAvailable(), 'A tax that ended is not a tax of nought.');
        self::assertSame('300.000', $position['figures']['base_without_a_decided_rate']->decimal());
        self::assertFalse($position['figures']['tax_estimated']->meta['covers_the_whole_period']);
    }

    #[Test]
    public function the_old_period_is_worked_out_by_the_old_law_after_the_law_changes(): void
    {
        $this->sold('1000.000', on: '2026-02-10');
        $this->sold('1000.000', on: '2026-12-05');
        $old = $this->vatRate('5');

        self::assertSame('50.000', $this->position()['figures']['tax_estimated']->decimal());

        $new = $this->supersedeApprovedRule($old, ['rate' => '15', 'unit' => 'percent'], effectiveFrom: '2026-12-01');

        $then = $this->position();
        $now = $this->position('2026-10-01', '2026-12-31');

        // What was worked out for the first quarter is worked out again, to the digit and by the
        // version that said so.
        self::assertSame('50.000', $then['figures']['tax_estimated']->decimal());
        self::assertSame([(int) $old->id], array_column($then['figures']['tax_estimated']->meta['rates'], 'rule_version_id'));
        self::assertSame('150.000', $now['figures']['tax_estimated']->decimal());
        self::assertSame([(int) $new->id], array_column($now['figures']['tax_estimated']->meta['rates'], 'rule_version_id'));
    }

    #[Test]
    public function a_correction_of_the_law_as_it_always_was_moves_the_old_period_and_the_old_working_still_stands(): void
    {
        $this->sold('1000.000', on: '2026-02-10');
        $old = $this->vatRate('5');
        $kept = $this->vatReturn(naming: true)->line('sales:0')->working->steps;

        $new = $this->supersedeApprovedRule($old, ['rate' => '15', 'unit' => 'percent'], effectiveFrom: '2026-01-01');
        $line = $this->vatReturn()->line('sales:0');

        self::assertSame(['150.000', (int) $new->id], [$line->amount->decimal(), $line->ruleVersionId]);
        self::assertSame(['50.000', (int) $old->id], [
            TaxWorking::again($kept)->tax->toResponseString(), $kept['rule']['rule_version_id'],
        ]);
    }

    #[Test]
    public function the_terms_change_with_the_version_that_states_them(): void
    {
        $this->sold('105.000', on: '2026-01-20');
        $this->sold('105.000', on: '2026-03-20');
        $rule = $this->vatRate('5', ['price_treatment' => RateTerms::EXCLUSIVE], more: ['publish' => false, 'effectiveTo' => '2026-02-28']);
        $this->vatRate('5', ['price_treatment' => RateTerms::INCLUSIVE], key: 'vat.later', more: ['effectiveFrom' => '2026-03-01']);

        [$first, $second] = $this->position()['classification']['shapes'];

        self::assertSame(['5.250', (int) $rule->id], [$first['tax']->decimal(), $first['rule_version_id']]);
        self::assertSame('5.000', $second['tax']->decimal());
    }

    #[Test]
    public function with_no_rate_for_the_day_there_is_no_working_and_no_nought(): void
    {
        $this->sold('1000.000');
        $figures = $this->position()['figures'];

        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $figures['tax_estimated']->reason);
        self::assertNull($figures['tax_estimated']->money());
        self::assertNull($this->position()['classification']['shapes'][0]['working']);
    }

    /** @return list<string> */
    private function threshold(string $window): array
    {
        return RuleOutcome::problemsWith(RuleOutcome::REGISTRATION_THRESHOLD, [
            'amount' => '375000', 'unit' => 'currency:AED', 'measured_over' => $window,
        ]);
    }
}

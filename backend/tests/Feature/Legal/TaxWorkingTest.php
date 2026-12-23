<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\TaxCurrency;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\TaxWorking;
use App\Models\CurrencyRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * How a modelled amount was reached, and that it can be reached again.
 *
 * Every expected figure here was worked out by hand from the amounts in the test. Reading them back
 * from the code that made them would only show that it agrees with itself.
 */
final class TaxWorkingTest extends TestCase
{
    use BuildsASale, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBooks();
    }

    #[Test]
    public function a_working_says_what_was_read_which_rule_and_every_step_to_the_figure(): void
    {
        $sale = $this->sold('1000.000', tax: '50.000');
        $credited = $this->sold('200.000', on: '2026-03-01', type: 'out_refund');
        $rule = $this->vatRate('5');

        $line = $this->vatReturn(naming: true)->line('sales:0');
        $steps = $line->working->steps;

        // 1000 less the 200 credited, at five per cent.
        self::assertSame('40.000', $line->amount->decimal());
        self::assertSame(['800.000', '800.000', '40.000'], [$steps['price'], $steps['base'], $steps['tax']]);
        self::assertSame('5', $steps['rate']);
        self::assertSame(['places' => 3, 'mode' => 'half_up'], $steps['rounding']);
        self::assertSame([(int) $rule->id, 'vat.standard', '2026.01'], [
            $steps['rule']['rule_version_id'], $steps['rule']['rule_key'], $steps['rule']['pack_version'],
        ]);
        self::assertSame([RateTerms::EXCLUSIVE, RateTerms::SALE_PRICE], [$steps['price_treatment'], $steps['charged_on']]);
        self::assertSame([], $steps['stated'], 'The rule says none of these, and the working says so.');
        self::assertSame(
            DB::table('invoice_items')->whereIn('odoo_id', [$sale, $credited])->orderBy('id')->pluck('id')->all(),
            $steps['records']['ids'],
        );
        // The rule by its title: its key is for the people who write rules.
        self::assertSame('800.000 KWD at 5% by '.$this->ruleNamed('vat.standard').' (version '.$rule->id.').', $line->how);
        self::assertSame('800.000 KWD بنسبة 5% وفق '.$this->ruleNamed('vat.standard', 'ar').' (الإصدار '.$rule->id.').', $line->howAr);
    }

    #[Test]
    public function a_kept_working_gives_the_same_digits_after_everything_it_was_made_from_has_moved(): void
    {
        $this->exchange('USD', '3.250000', '2026-02-01');
        $this->exchange('AED', '11.900000', '2026-02-01');
        $this->sold('1000.00', currency: 'USD');
        $rule = $this->vatRate('5', ['tax_currency' => 'AED']);

        $line = $this->vatReturn(naming: true)->line('sales:0');
        $kept = json_encode($line->working->steps, JSON_THROW_ON_ERROR);
        self::assertSame('183.08', $line->amount->decimal());

        DB::table('invoice_items')->update(['price_subtotal' => '1.00']);
        CurrencyRate::query()->withoutGlobalScopes()->update(['rate' => '9.000000']);
        $this->supersedeApprovedRule($rule, ['rate' => '20', 'unit' => 'percent', 'tax_currency' => 'AED'], effectiveFrom: '2026-01-01');

        self::assertNotSame('183.08', $this->vatReturn()->line('sales:0')->amount->decimal(), 'What it was made from has moved.');

        $again = TaxWorking::again(json_decode($kept, true, flags: JSON_THROW_ON_ERROR));

        self::assertSame('183.08', $again->tax->toResponseString());
        self::assertSame(json_decode($kept, true), $again->steps);
        self::assertTrue(TaxWorking::stillGivesItsFigures(json_decode($kept, true)));
    }

    #[Test]
    public function a_working_somebody_changed_no_longer_gives_the_figure_beside_it(): void
    {
        $this->sold('1000.000');
        $this->vatRate('5');
        $steps = $this->vatReturn()->line('sales:0')->working->steps;

        self::assertFalse(TaxWorking::stillGivesItsFigures(['rate' => '4'] + $steps));
        self::assertFalse(TaxWorking::stillGivesItsFigures(['tax' => '49.000'] + $steps));

        $this->expectException(InvalidArgumentException::class);
        TaxWorking::again(['shape' => 99] + $steps);
    }

    #[Test]
    public function the_tax_is_worked_out_in_the_currency_the_law_names_and_not_in_that_of_the_books(): void
    {
        $this->exchange('USD', '3.250000', '2026-02-01');
        $this->exchange('AED', '11.900000', '2026-02-01');
        $this->exchange('AED', '12.000000', '2026-03-01');
        $this->sold('1000.00', on: '2026-02-10', currency: 'USD', tax: '15.384');
        $this->sold('500.000', on: '2026-03-05');
        $rule = $this->vatRate('5', ['tax_currency' => 'AED', 'conversion_basis' => RateTerms::ON_THE_DAY]);

        $position = $this->position();
        $steps = $position['classification']['shapes'][0]['working']->steps;

        // 1000 USD is 307.692307692308 KWD, which at 11.9 is 3661.538462 AED. 500 KWD at 12 is 6000.
        self::assertSame(['3661.538462', '6000.000000'], array_column($steps['amounts'], 'comes_to'));
        self::assertSame('9661.54', $steps['base']);
        self::assertSame('483.08', $position['figures']['tax_estimated']->decimal());
        self::assertSame(['AED', 'KWD'], [$position['currency'], $position['books_currency']]);
        self::assertSame(
            [
                ['does' => 'divides', 'currency' => 'USD', 'per' => 'KWD', 'rate' => '3.250000000000', 'published_on' => '2026-02-01'],
                ['does' => 'multiplies', 'currency' => 'AED', 'per' => 'KWD', 'rate' => '11.900000000000', 'published_on' => '2026-02-01'],
            ],
            $steps['amounts'][0]['rates'],
        );
        self::assertSame(
            ['code' => 'AED', 'is_stated' => true, 'conversion' => 'transaction_date', 'conversion_is_stated' => true, 'stated_by' => ['vat.standard']],
            $steps['currency'],
        );
        self::assertSame((int) $rule->id, $steps['rule']['rule_version_id']);
        // A table shows the 9,661.54 and not that none of it was recorded in dirhams.
        self::assertSame(
            [
                'Amounts in KWD and USD were brought into AED at the exchange rate of their own day.',
                'حُوِّلت إلى AED المبالغ المسجَّلة بعملة KWD وUSD بسعر صرف يوم كل منها.',
            ],
            $this->vatReturn()->line('sales:0')->beyondItsFigures(),
        );

        // What Odoo posted is restated in the same currency, so the two can be set side by side:
        // 15.384 KWD at 11.9.
        self::assertSame('183.07', $position['figures']['tax_collected']->money()->toResponseString());
        self::assertSame('AED', $position['figures']['estimate_difference']->money()->currency);
    }

    #[Test]
    public function a_law_that_converts_at_the_end_of_the_period_takes_one_rate_for_all_of_it(): void
    {
        $this->exchange('USD', '3.250000', '2026-02-01');
        $this->exchange('AED', '11.900000', '2026-02-01');
        $this->exchange('USD', '3.300000', '2026-03-20');
        $this->exchange('AED', '12.100000', '2026-03-20');
        $this->sold('1000.00', on: '2026-02-10', currency: 'USD');
        $this->sold('500.000', on: '2026-03-05');
        $this->vatRate('5', ['tax_currency' => 'AED', 'conversion_basis' => RateTerms::AT_PERIOD_END]);

        $working = $this->position()['classification']['shapes'][0]['working'];
        $steps = $working->steps;

        self::assertStringEndsWith('at the exchange rate of the last day of the period.', $working->broughtIn()[0]);
        // 303.030303030303 KWD at 12.1 is 3666.666667 AED, and 500 KWD at 12.1 is 6050.
        self::assertSame(['3666.666667', '6050.000000'], array_column($steps['amounts'], 'comes_to'));
        self::assertSame(['2026-03-31', '2026-03-31'], array_column($steps['amounts'], 'day'));
        self::assertSame(['9716.67', '485.83'], [$steps['base'], $steps['tax']]);
    }

    #[Test]
    public function rates_an_authority_publishes_are_not_replaced_by_the_ones_in_the_books(): void
    {
        $this->exchange('AED', '11.900000', '2026-02-01');
        $this->sold('500.000');
        $this->vatRate('5', ['tax_currency' => 'AED', 'conversion_basis' => RateTerms::PUBLISHED]);

        $figures = $this->position()['figures'];

        foreach (['tax_estimated', 'sales_base', 'base_at_a_decided_rate'] as $figure) {
            self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $figures[$figure]->reason, $figure);
            self::assertNull($figures[$figure]->money(), $figure);
        }

        self::assertStringContainsString('the authority publishes', (string) $figures['tax_estimated']->detail);
        self::assertStringContainsString('KWD', (string) $figures['tax_estimated']->detailAr);
    }

    #[Test]
    public function what_is_already_in_the_currency_of_the_tax_needs_no_rate_whoever_publishes_them(): void
    {
        $this->sold('500.00', currency: 'AED');
        $this->vatRate('5', ['tax_currency' => 'AED', 'conversion_basis' => RateTerms::PUBLISHED]);

        self::assertSame('25.00', $this->position()['figures']['tax_estimated']->decimal());
    }

    #[Test]
    public function a_day_with_no_exchange_rate_leaves_no_figure_and_is_named(): void
    {
        $this->exchange('AED', '11.900000', '2026-03-01');
        $this->sold('500.000', on: '2026-03-05');
        $this->sold('10.000', on: '2026-01-05');
        $this->vatRate('5', ['tax_currency' => 'AED']);

        $shape = $this->position()['classification']['shapes'][0];

        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $shape['tax']->reason);
        self::assertNull($shape['tax']->money());
        self::assertNull($shape['working'], 'There is no working of a figure that does not exist.');
        self::assertStringContainsString('5 January 2026', (string) $shape['tax']->detail);
        self::assertStringNotContainsString('5 March 2026', (string) $shape['tax']->detail);
    }

    #[Test]
    public function two_rules_that_name_two_currencies_settle_neither(): void
    {
        $this->sold('500.000', category: 'One');
        $this->vatRate('5', ['tax_currency' => 'AED'], key: 'vat.one', category: 'One', more: ['publish' => false]);
        $this->vatRate('0', ['tax_currency' => 'KWD'], key: 'vat.two', category: 'Two');

        $estimated = $this->position()['figures']['tax_estimated'];

        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $estimated->reason);
        self::assertStringContainsString('AED, KWD', (string) $estimated->detail);
        self::assertSame('currency_not_settled', $this->vatReturn()->refused['key']);
    }

    #[Test]
    public function where_no_rule_names_a_currency_the_working_says_that_the_books_own_was_used(): void
    {
        $this->sold('500.000');
        $this->vatRate('5');

        $currency = $this->position()['tax_currency'];

        self::assertInstanceOf(TaxCurrency::class, $currency);
        self::assertSame(['KWD', false, false], [$currency->code, $currency->isStated, $currency->conversionIsStated]);
    }

    #[Test]
    public function a_price_that_already_holds_the_tax_is_split_and_nothing_is_added_to_it(): void
    {
        // Sold at 105 with no tax recorded, and at 100 with 5 recorded on top. Either way the
        // customer paid 105.
        $this->sold('105.000');
        $this->sold('100.000', tax: '5.000');
        $this->vatRate('5', ['price_treatment' => RateTerms::INCLUSIVE]);

        $line = $this->vatReturn()->line('sales:0');

        self::assertSame(['210.000', '200.000', '10.000'], [
            $line->working->steps['price'], $line->working->steps['base'], $line->working->steps['tax'],
        ]);
        self::assertSame('200.000', $line->base->decimal());
        self::assertStringContainsString('210.000 KWD with the tax in it, at 5%', (string) $line->how);
    }

    #[Test]
    public function a_price_nobody_totalled_cannot_be_said_to_hold_a_tax(): void
    {
        $this->sold('105.000');
        // The mirror keeps nought where Odoo sent no total.
        DB::table('invoice_items')->update(['price_total' => '0']);
        $this->vatRate('5', ['price_treatment' => RateTerms::INCLUSIVE]);

        $line = $this->vatReturn()->line('sales:0');

        self::assertFalse($line->amount->isAvailable());
        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $line->amount->reason);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string, 3: string}> */
    public static function amountsThatDoNotDivide(): iterable
    {
        // 33.33 x 5% is 1.6665, and a half goes up.
        yield 'a half is rounded up' => ['33.330', '5', RateTerms::EXCLUSIVE, '1.667'];
        yield 'and away from nought on a credit note' => ['-33.330', '5', RateTerms::EXCLUSIVE, '-1.667'];
        // 100 x 5 / 105 is 4.76190…
        yield 'a part of the price' => ['100.000', '5', RateTerms::INCLUSIVE, '4.762'];
        // 10 x 7.25% is 0.725.
        yield 'a rate with a fraction in it' => ['10.000', '7.25', RateTerms::EXCLUSIVE, '0.725'];
        yield 'nought is a rate' => ['10.000', '0', RateTerms::EXCLUSIVE, '0.000'];
    }

    #[Test]
    #[DataProvider('amountsThatDoNotDivide')]
    public function an_amount_is_rounded_once_at_the_end(string $amount, string $rate, string $treatment, string $tax): void
    {
        $working = TaxWorking::of(
            [['amount' => $amount, 'code' => 'KWD', 'date' => self::TO]],
            ['kind' => 'sale_lines', 'count' => 1],
            TaxCurrency::ofTheBooks('KWD', self::TO),
            RateTerms::of(['price_treatment' => $treatment], TaxType::VAT),
            $rate,
            ['rule_key' => 'fixture', 'rule_version_id' => 1],
        );

        self::assertInstanceOf(TaxWorking::class, $working);
        self::assertSame($tax, $working->tax->toResponseString());
    }

    #[Test]
    public function the_rate_is_the_rules_own_and_never_what_the_recorded_tax_divides_into(): void
    {
        // Seven per cent was charged and five is the law.
        $this->sold('1000.000', tax: '70.000');
        $this->vatRate('5');

        $before = $this->position();
        DB::table('invoice_taxes')->update(['tax_amount_company' => '910.000', 'base_amount_company' => '3.000']);
        $after = $this->position();

        foreach ([$before, $after] as $position) {
            self::assertSame('5', $position['classification']['shapes'][0]['working']->steps['rate']);
            self::assertSame('50.000', $position['figures']['tax_estimated']->decimal());
        }
    }

    #[Test]
    public function a_rate_on_the_margin_of_a_sale_is_not_charged_on_its_price(): void
    {
        $this->sold('1000.000');
        $this->vatRate('5', ['taxable_base' => RateTerms::SALE_MARGIN]);

        $shape = $this->position()['classification']['shapes'][0];

        self::assertSame(RateDecision::NOT_SETTLED, $shape['state']);
        self::assertFalse($shape['tax']->isAvailable());
        self::assertStringContainsString('the margin on each sale', (string) $shape['reason']);
        self::assertStringContainsString('هامش الربح', (string) $shape['reason_ar']);
        self::assertSame('1000.000', $shape['base']->decimal(), 'What was sold is still known.');
    }

    #[Test]
    public function a_working_names_records_by_number_and_nobody_by_name(): void
    {
        $customer = $this->aCustomer($this->connectionId, (int) $this->book->id, 'AE', taxNumber: 'TAXNUMBER123');
        DB::table('partners')->where('odoo_id', $customer)->update(['name' => 'A Person Of No Name', 'display_name' => 'A Person Of No Name']);
        $this->sold('1000.000', customer: $customer);
        $this->vatRate('5');

        $line = $this->vatReturn(naming: true)->line('sales:0');

        foreach ([$line->working->steps, $line->working] as $said) {
            $text = json_encode($said, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            self::assertStringNotContainsString('A Person Of No Name', $text);
            self::assertStringNotContainsString('TAXNUMBER123', $text);
            self::assertStringNotContainsString('INV-', $text);
        }

        // A screen is told how many lines there were. The list belongs to the copy that is kept.
        self::assertArrayNotHasKey('ids', $line->working->jsonSerialize()['records']);
        self::assertSame(1, $line->working->jsonSerialize()['records']['count']);
    }

    #[Test]
    public function the_estimate_is_what_its_groups_add_up_to_as_they_are_printed(): void
    {
        // Three groups of 33.33 at 5%: each 1.6665, printed 1.667. Added before rounding they would
        // come to 4.9995, printed 5.000, and nobody adding up the page would find it.
        foreach (['One', 'Two', 'Three'] as $category) {
            $this->sold('33.330', category: $category);
            $this->vatRate('5', key: 'vat.'.strtolower($category), category: $category, more: ['publish' => $category === 'Three']);
        }

        $position = $this->position();

        self::assertSame('5.001', $position['figures']['tax_estimated']->decimal());
        self::assertSame('5.001', $this->vatReturn()->figure('output_tax')->money()->toResponseString());
        self::assertSame(Metric::ESTIMATED, $position['figures']['tax_estimated']->state);
    }
}

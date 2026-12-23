<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxComputationLine;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Tax\TaxCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * What each line of a return is made of, and that together they are what the books recorded.
 */
final class VatReturnLinesTest extends TestCase
{
    use BuildsASale, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    private const PURCHASES = 'purchases:'.self::FROM.':';

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheBooks();
    }

    #[Test]
    public function tax_declared_not_recoverable_is_shown_and_left_out(): void
    {
        $this->approvedRates();
        $this->bought('1000.000', [[TaxCategory::RECOVERABLE, '50.000']]);
        $this->bought('400.000', [[TaxCategory::NON_RECOVERABLE, '20.000']]);
        $this->bought('200.000', [[null, '10.000']]);

        $return = $this->vatReturn();

        self::assertSame(['80.000', '1600.000'], $this->both($return, 'charged'));
        self::assertSame(['20.000', '400.000'], $this->both($return, PostedTax::NOT_RECOVERABLE));
        self::assertSame(['10.000', '200.000'], $this->both($return, PostedTax::UNDECLARED));

        // The approved share of the other sixty, and not of the eighty that was charged.
        self::assertSame('60.000', $this->amount($return, PostedTax::RECOVERABLE));
        self::assertSame('60.000', $return->figure(VatReturn::INPUT_TAX)->decimal());
        self::assertSame(
            [TaxComputationLine::MEMO, TaxComputationLine::MEMO],
            [$return->line(self::PURCHASES.PostedTax::NOT_RECOVERABLE)->level, $return->line(self::PURCHASES.PostedTax::UNDECLARED)->level],
        );
    }

    #[Test]
    public function a_share_the_rule_allows_is_taken_of_what_may_be_recovered_and_of_nothing_else(): void
    {
        $this->approvedRates(recoverable: '40');
        $this->bought('1000.000', [[TaxCategory::RECOVERABLE, '50.000']]);
        $this->bought('400.000', [[TaxCategory::NON_RECOVERABLE, '20.000']]);

        self::assertSame('20.000', $this->amount($this->vatReturn(), PostedTax::RECOVERABLE));
    }

    #[Test]
    public function a_reverse_charge_is_owed_on_one_side_and_recovered_on_the_other(): void
    {
        $this->approvedRates();
        $this->sold('1000.000', tax: '50.000');
        $this->bought('800.000', [[TaxCategory::REVERSE_CHARGE, '40.000'], [TaxCategory::REVERSE_CHARGE, '-40.000']]);

        $return = $this->vatReturn();

        // Posted, the two are nought. On a return they are two entries of forty.
        self::assertSame(['0.000', '0.000'], $this->both($return, 'charged'));
        self::assertSame(['40.000', '800.000'], $this->both($return, PostedTax::REVERSE_CHARGE_DUE));
        self::assertSame('40.000', $this->amount($return, PostedTax::REVERSE_CHARGE));
        self::assertSame(['90.000', '40.000', '50.000'], $this->results($return));
    }

    /** Every part of one tax names the whole of what it was charged on. */
    #[Test]
    public function a_tax_posted_in_parts_is_charged_on_its_base_once_on_each_side(): void
    {
        $this->approvedRates();
        $this->bought('400.000', [[TaxCategory::RECOVERABLE, '12.000', 71], [TaxCategory::RECOVERABLE, '8.000', 72]]);
        $this->bought('900.000', [
            [TaxCategory::REVERSE_CHARGE, '30.000', 81], [TaxCategory::REVERSE_CHARGE, '15.000', 82],
            [TaxCategory::REVERSE_CHARGE, '-30.000', 83], [TaxCategory::REVERSE_CHARGE, '-15.000', 84],
        ]);

        $return = $this->vatReturn();

        self::assertSame(['20.000', '400.000'], $this->both($return, 'charged'));
        self::assertSame(['45.000', '900.000'], $this->both($return, PostedTax::REVERSE_CHARGE_DUE));
        self::assertSame('45.000', $this->amount($return, PostedTax::REVERSE_CHARGE));
    }

    #[Test]
    public function a_reverse_charge_nobody_declared_is_known_by_its_two_signs(): void
    {
        $this->approvedRates();
        $this->bought('800.000', [[null, '40.000'], [null, '-40.000']]);

        $return = $this->vatReturn();

        self::assertSame(['40.000', '40.000', '0.000'], $this->results($return));
        self::assertNull($return->line(self::PURCHASES.PostedTax::UNDECLARED));
    }

    #[Test]
    public function only_the_part_that_may_be_recovered_of_a_reverse_charge_comes_back(): void
    {
        $this->approvedRates(recoverable: '25');
        $this->bought('800.000', [[TaxCategory::REVERSE_CHARGE, '40.000'], [TaxCategory::REVERSE_CHARGE, '-40.000']]);

        // All of it is owed. A quarter of it is recovered.
        self::assertSame(['40.000', '10.000', '30.000'], $this->results($this->vatReturn()));
    }

    #[Test]
    public function a_suppliers_credit_note_takes_away_on_the_line_it_was_charged_on(): void
    {
        $this->approvedRates();
        $this->bought('1000.000', [[TaxCategory::RECOVERABLE, '50.000']]);
        $this->bought('200.000', [[TaxCategory::RECOVERABLE, '10.000']], type: 'in_refund');
        $this->bought('400.000', [[TaxCategory::NON_RECOVERABLE, '20.000']]);
        $this->bought('100.000', [[TaxCategory::NON_RECOVERABLE, '5.000']], type: 'in_refund');
        $this->bought('800.000', [[TaxCategory::REVERSE_CHARGE, '40.000'], [TaxCategory::REVERSE_CHARGE, '-40.000']]);
        $this->bought('300.000', [[TaxCategory::REVERSE_CHARGE, '15.000'], [TaxCategory::REVERSE_CHARGE, '-15.000']], type: 'in_refund');

        $return = $this->vatReturn();

        self::assertSame('40.000', $this->amount($return, PostedTax::RECOVERABLE));
        self::assertSame(['15.000', '300.000'], $this->both($return, PostedTax::NOT_RECOVERABLE));
        self::assertSame(['25.000', '500.000'], $this->both($return, PostedTax::REVERSE_CHARGE_DUE));
        self::assertSame('25.000', $this->amount($return, PostedTax::REVERSE_CHARGE));
    }

    #[Test]
    public function what_was_withheld_from_a_supplier_is_no_part_of_the_return(): void
    {
        $this->approvedRates();
        $this->bought('1000.000', [[TaxCategory::RECOVERABLE, '50.000'], [TaxCategory::WITHHOLDING, '-30.000']]);

        $return = $this->vatReturn();

        self::assertSame(['50.000', '1000.000'], $this->both($return, 'charged'));
        self::assertSame('-30.000', $this->amount($return, PostedTax::WITHHELD));
        self::assertSame('50.000', $return->figure(VatReturn::INPUT_TAX)->decimal());
    }

    #[Test]
    public function tax_taken_off_a_suppliers_document_that_nobody_sorted_reduces_nothing_here(): void
    {
        $this->approvedRates();
        $this->bought('1000.000', [[TaxCategory::RECOVERABLE, '50.000'], [null, '-30.000']]);

        $return = $this->vatReturn();

        // It might be withheld from the supplier. It is not a reverse charge, which has two signs.
        self::assertSame('-30.000', $this->amount($return, PostedTax::UNDECLARED_TAKEN_OFF));
        self::assertNull($return->line(self::PURCHASES.PostedTax::REVERSE_CHARGE_DUE));
        self::assertSame('50.000', $return->figure(VatReturn::INPUT_TAX)->decimal());
    }

    #[Test]
    public function the_parts_add_up_to_the_tax_the_books_recorded(): void
    {
        $this->approvedRates();
        $this->sold('1000.000', tax: '50.000');
        $this->sold('200.000', tax: '10.000', type: 'out_refund');
        $this->bought('1000.000', [[TaxCategory::RECOVERABLE, '50.000'], [TaxCategory::WITHHOLDING, '-30.000']]);
        $this->bought('400.000', [[TaxCategory::NON_RECOVERABLE, '20.000']]);
        $this->bought('60.000', [[null, '3.000']]);
        $this->bought('800.000', [[TaxCategory::REVERSE_CHARGE, '40.000'], [TaxCategory::REVERSE_CHARGE, '-40.000']]);
        // A line Odoo took back and a draft are in neither.
        $gone = $this->bought('5000.000', [[TaxCategory::RECOVERABLE, '250.000']]);
        DB::table('invoice_taxes')->where('move_odoo_id', $gone)->update(['removed_at' => now()]);
        DB::table('invoices')->where('odoo_id', $gone)->update(['removed_at' => now()]);
        $draft = $this->bought('7000.000', [[TaxCategory::RECOVERABLE, '350.000']]);
        DB::table('invoice_taxes')->where('move_odoo_id', $draft)->update(['move_state' => 'draft']);
        DB::table('invoices')->where('odoo_id', $draft)->update(['state' => 'draft']);

        $return = $this->vatReturn();
        $recorded = static fn (array $types): string => (string) DB::table('invoice_taxes')
            ->whereIn('move_type', $types)->where('move_state', 'posted')->whereNull('removed_at')->sum(DB::raw('tax_amount_company * sign'));

        $parts = bcadd(bcadd($this->amount($return, 'charged'), $this->amount($return, PostedTax::WITHHELD), 3), bcsub(
            $this->amount($return, PostedTax::REVERSE_CHARGE), $this->amount($return, PostedTax::REVERSE_CHARGE_DUE), 3,
        ), 3);

        self::assertSame(0, bccomp($recorded(['in_invoice', 'in_refund']), $parts, 3));
        self::assertSame(0, bccomp($recorded(['out_invoice', 'out_refund']), (string) $return->line('sales:recorded')->amount->decimal(), 3));

        // Worked out and recorded are side by side with the gap between them, and in no total.
        self::assertSame('0.000', $return->line('sales:difference')->amount->decimal());
        self::assertSame(TaxComputationLine::MEMO, $return->line('sales:recorded')->level);
        self::assertArrayNotHasKey('sales:recorded', $return->line(VatReturn::OUTPUT_TAX)->madeOf);
    }

    #[Test]
    public function the_return_can_be_done_again_from_what_was_kept(): void
    {
        $rates = $this->approvedRates(recoverable: '62.5');
        $this->sold('1234.567', tax: '61.728');
        $this->bought('987.654', [[TaxCategory::RECOVERABLE, '49.383']]);
        $this->bought('800.000', [[TaxCategory::REVERSE_CHARGE, '40.001'], [TaxCategory::REVERSE_CHARGE, '-40.001']]);

        $return = $this->vatReturn(naming: true);
        $kept = json_decode(json_encode($return->kept()), true);
        DB::table('invoice_taxes')->delete();
        $again = TaxComputation::again($kept);

        foreach ([VatReturn::OUTPUT_TAX, VatReturn::INPUT_TAX, VatReturn::NET] as $total) {
            self::assertTrue($again[$total]['agrees'], $total.json_encode($again[$total]));
        }

        self::assertSame($rates, $return->ruleVersionIds());
        self::assertSame(1, $return->line(self::PURCHASES.PostedTax::RECOVERABLE)->working->steps['records']['count']);
        self::assertCount(1, $return->line(self::PURCHASES.PostedTax::RECOVERABLE)->working->steps['records']['ids']);
    }

    #[Test]
    public function tax_on_value_added_goes_by_the_name_its_country_gives_it(): void
    {
        $this->approvedRates(tax: TaxType::GST);
        $this->sold('1000.000', tax: '50.000');
        $this->bought('600.000', [[TaxCategory::RECOVERABLE, '30.000']]);

        self::assertSame(['50.000', '30.000', '20.000'], $this->results($this->vatReturn()));
        self::assertSame(TaxType::GST, $this->position()['tax']);
        self::assertSame('50.000', $this->position()['figures']['tax_estimated']->decimal());
        self::assertNotNull(app(SalesTaxByPlace::class)->of($this->book, $this->entity, self::FROM, self::TO)->notApplicable);
    }

    #[Test]
    public function without_a_rule_on_recovery_nothing_is_recovered_and_nothing_is_nought(): void
    {
        $this->vatRate('5');
        $this->bought('1000.000', [[TaxCategory::RECOVERABLE, '50.000']]);
        $this->bought('800.000', [[TaxCategory::REVERSE_CHARGE, '40.000'], [TaxCategory::REVERSE_CHARGE, '-40.000']]);

        $return = $this->vatReturn();

        foreach ([PostedTax::RECOVERABLE, PostedTax::REVERSE_CHARGE] as $part) {
            self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $return->line(self::PURCHASES.$part)->amount->reason);
        }

        // What is owed does not wait for a rule on what comes back.
        self::assertSame('40.000', $this->amount($return, PostedTax::REVERSE_CHARGE_DUE));
        self::assertFalse($return->figure(VatReturn::NET)->isAvailable());
    }

    #[Test]
    public function the_declarations_are_the_ones_the_tax_settings_offer(): void
    {
        self::assertSame(
            [TaxCategory::RECOVERABLE, TaxCategory::NON_RECOVERABLE, TaxCategory::REVERSE_CHARGE, TaxCategory::WITHHOLDING],
            [PostedTax::RECOVERABLE, PostedTax::NOT_RECOVERABLE, PostedTax::REVERSE_CHARGE, PostedTax::WITHHELD],
        );
    }

    // ------------------------------------------------------------------ helpers

    /** @return list<int> the versions of the rate on sales and of the share recovered on purchases */
    private function approvedRates(string $recoverable = '100', string $tax = TaxType::VAT): array
    {
        $sales = $this->vatRate('5', ['tax' => $tax], more: ['publish' => false]);
        $purchases = $this->approvedRule($this->place, RuleOutcome::RATE, [
            'rate' => $recoverable, 'unit' => 'percent', 'tax' => $tax, 'basis' => RateBasis::INPUT_TAX,
        ], key: 'vat.input', packCode: 'FIX.vat');

        return [(int) $sales->id, (int) $purchases->id];
    }

    private function amount(TaxComputation $return, string $part): ?string
    {
        return $return->line(self::PURCHASES.$part)?->amount?->money()?->toResponseString();
    }

    /** @return array{0: ?string, 1: ?string} what the line comes to, and what it was charged on */
    private function both(TaxComputation $return, string $part): array
    {
        return [$this->amount($return, $part), $return->line(self::PURCHASES.$part)?->base?->money()?->toResponseString()];
    }

    /** @return list<?string> */
    private function results(TaxComputation $return): array
    {
        return array_map(static fn (string $total): ?string => $return->figure($total)->decimal(), [VatReturn::OUTPUT_TAX, VatReturn::INPUT_TAX, VatReturn::NET]);
    }
}

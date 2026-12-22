<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\Checks\DeductionCandidates;
use App\Domain\Intelligence\Audit\DeductionLaw;
use App\Domain\Intelligence\Audit\DeductionRule;
use App\Domain\Intelligence\Audit\DeductionRules;
use App\Models\AccountingAccount;
use App\Models\CompanyTaxSetting;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;

/** Recorded tax, costs that may be deductible, borders and other currencies. */
final class TaxAndCurrencyChecksTest extends AuditTestCase
{
    // ─── Tax collected and paid ───

    /** Three columns that reconcile: a credit note takes tax back, and the net is one less the other. */
    #[Test]
    public function tax_on_sales_and_purchases_and_the_net_reconcile_month_by_month(): void
    {
        $this->books->invoice('INV/1', '2026-02-05', ['untaxed' => '1000.000', 'tax' => '50.000']);
        $this->books->creditNote('RINV/1', '2026-02-20', ['untaxed' => '200.000', 'tax' => '10.000']);
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'tax' => '15.000']);
        $this->books->bill('BILL/2', '2026-03-10', ['untaxed' => '100.000', 'tax' => '5.000']);
        $this->books->document('in_refund', 'RBILL/1', '2026-03-12', ['untaxed' => '40.000', 'tax' => '2.000']);
        $this->settle('BNK/1', '2026-03-28', '25.000');

        $result = $this->examine('tax_collected_and_paid');

        self::assertSame(CheckResult::CLEAN, $result->status);
        self::assertSame([
            ['2026-02', '40', '15', '25', null],
            ['2026-03', '0', '3', '-3', '25'],
        ], self::plain($result->figures['table']['rows']));
        self::assertSame(['40', '18', '22', 'KWD'], [
            self::bare($result->figures['tax_on_sales']), self::bare($result->figures['tax_on_purchases']),
            self::bare($result->figures['net_tax']), $result->figures['currency'],
        ]);
        self::assertSame(5, $result->figures['documents_examined']);
    }

    #[Test]
    public function tax_carried_to_a_cost_by_hand_is_found_and_a_payment_to_the_authority_is_not(): void
    {
        $this->books->invoice('INV/1', '2026-02-05', ['untaxed' => '1000.000', 'tax' => '50.000']);
        $this->settle('BNK/1', '2026-03-28', '30.000');
        // Closing the quarter: from the tax account to what is owed. No income and no cost.
        $this->books->entry('MISC/1', '2026-03-31', [[$this->taxAccount(), '5.000', '0'], [$this->books->account('liability_current', 'Fixture settlement'), '0', '5.000']]);
        self::assertSame(CheckResult::CLEAN, $this->examine('tax_collected_and_paid')->status);

        $this->books->entry('MISC/2', '2026-04-02', [[$this->taxAccount(), '15.000', '0'], [$this->books->account('income', 'Fixture sales'), '0', '15.000']]);

        $result = $this->examine('tax_collected_and_paid');
        self::assertSame(['tax_carried_to_income_or_cost' => 1], $this->conditions($result));
        self::assertSame(['MISC/2', '15.000000', '2026-04-02'], [$result->evidence[0]['reference'], $result->evidence[0]['amount'], $result->evidence[0]['date']]);
    }

    /** A bill whose clerk picked the tax account for a line: the amount is real and no tax report counts it. */
    #[Test]
    public function an_amount_posted_to_the_tax_account_without_a_tax_is_found(): void
    {
        $this->books->invoice('INV/1', '2026-02-05', ['untaxed' => '1000.000', 'tax' => '50.000']);
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '70.000', 'account' => $this->taxAccount()]);

        $result = $this->examine('tax_collected_and_paid');

        self::assertSame(['posted_to_a_tax_account_without_a_tax' => 1], $this->conditions($result));
        self::assertSame(['BILL/1', '70.000000'], [$result->evidence[0]['reference'], $result->evidence[0]['amount']]);
        self::assertSame('0', self::bare($result->figures['tax_on_purchases']), 'It is not counted as tax either.');
    }

    /**
     * Tax recorded for a company that says it is not registered. The settings are read by one check
     * and the amounts by another, so the disagreement is one finding and not two.
     */
    #[Test]
    public function recorded_tax_that_contradicts_the_settings_is_one_finding_beside_the_columns(): void
    {
        $this->books->invoice('INV/1', '2026-02-05', ['untaxed' => '1000.000', 'tax' => '50.000']);
        CompanyTaxSetting::query()->withoutGlobalScopes()->updateOrCreate(['company_id' => $this->home->id], ['registration_state' => CompanyTaxSetting::NOT_REGISTERED]);

        $report = app(BooksAudit::class)->run($this->scope(), $this->userWith($this->everyPermission(), [$this->home->id]));
        $byCheck = array_column($report['findings'], null, 'check');

        self::assertSame(CheckResult::FOUND, $byCheck['tax_settings_agreement']['status']);
        self::assertContains('recorded_tax_while_not_registered', array_column($byCheck['tax_settings_agreement']['evidence'], 'condition'));
        self::assertSame(CheckResult::CLEAN, $byCheck['tax_collected_and_paid']['status']);
        self::assertSame('50', self::bare($byCheck['tax_collected_and_paid']['figures']['tax_on_sales']), 'The setting does not erase what was posted.');
        self::assertStringNotContainsStringIgnoringCase('estimated', self::written($byCheck['tax_collected_and_paid']['figures']));
    }

    /** Two sides are compared, and an owner who has said nothing has given one. */
    #[Test]
    public function a_company_that_never_said_whether_it_is_registered_is_not_called_consistent(): void
    {
        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->examine('tax_settings_agreement')->code);

        $this->books->invoice('INV/1', '2026-02-05', ['untaxed' => '1000.000', 'tax' => '50.000']);
        $result = $this->examine('tax_settings_agreement');
        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NOT_CLASSIFIED], [$result->status, $result->code]);

        // Something else is wrong with its taxes. That is found, and the registration is still open.
        $this->books->tax('Fixture home 5', 'KW');
        $result = $this->examine('tax_settings_agreement');
        self::assertSame([CheckResult::FOUND, [null]], [$result->status, array_column($result->unjudged, 'count')]);

        CompanyTaxSetting::query()->create(['company_id' => $this->home->id, 'registration_state' => CompanyTaxSetting::REGISTERED]);
        DB::table('taxes')->delete();
        self::assertSame(CheckResult::CLEAN, $this->examine('tax_settings_agreement')->status);
    }

    /** No document stands behind a setting: its sentence says what is wrong, and beside it is what was counted. */
    #[Test]
    public function a_disagreement_about_a_setting_names_no_document_and_says_what_was_counted(): void
    {
        $this->books->invoice('INV/1', '2026-02-05', ['untaxed' => '1000.000', 'tax' => '50.000']);
        $this->books->creditNote('RINV/1', '2026-02-20', ['untaxed' => '200.000', 'tax' => '10.000']);
        $this->books->invoice('INV/2', '2026-04-05', ['untaxed' => '1000.000', 'tax' => '50.000']);
        $this->books->tax('Fixture home 5', 'KW');
        CompanyTaxSetting::query()->create([
            'company_id' => $this->home->id, 'registration_state' => CompanyTaxSetting::REGISTERED, 'registered_from' => '2026-03-01',
        ]);

        $result = $this->examine('tax_settings_agreement');
        $said = array_map(static fn (array $row): array => array_map(
            static fn (array $fact): string => is_numeric($fact['value']) ? self::bare($fact['value']) : $fact['value'],
            array_column($row['values'], null, 'label'),
        ), array_column($result->evidence, null, 'condition'));

        self::assertSame([
            'tax_recorded_before_registration' => ['Tax lines recorded' => '2', 'Tax recorded' => '40', 'Registered from' => '2026-03-01'],
            'taxes_without_a_reporting_category' => ['Taxes concerned' => '1', 'Which ones' => 'Fixture home 5'],
        ], $said);
        self::assertSame(['', ''], $this->references($result));
        // Three tax lines, one tax and the settings: never fewer records than findings.
        self::assertSame([5, 2], [$result->examined, $result->affected]);
    }

    // ─── Costs that may be deductible ───

    /** Whatever the rule says, a candidate says it needs review and what keeps it from being settled. */
    #[Test]
    public function a_candidate_always_needs_review_and_names_what_is_missing(): void
    {
        $rent = $this->books->account('expense', 'Fixture rent', '620000');
        $wages = $this->books->account('expense', 'Fixture wages', '610000');
        $other = $this->books->account('expense', 'Fixture sundries', '690000');
        $unnamed = $this->books->account('expense', 'Fixture unnamed', '699000');
        $this->classify($rent, ExpenseCategory::RENT);
        $this->classify($wages, ExpenseCategory::PAYROLL);
        $this->classify($other, ExpenseCategory::UTILITIES);

        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $rent]);
        $this->books->bill('BILL/2', '2026-03-10', ['untaxed' => '300.000', 'account' => $rent]);
        $this->books->bill('BILL/3', '2026-03-10', ['untaxed' => '90.000', 'account' => $other]);
        $this->books->bill('BILL/4', '2026-03-10', ['untaxed' => '10.000', 'account' => $unnamed]);
        $this->books->entry('MISC/1', '2026-03-31', [[$wages, '5000.000', '0'], [$this->books->account('liability_current', 'Fixture accrual'), '0', '5000.000']]);

        $this->app->instance(DeductionRules::class, new class implements DeductionRules
        {
            public function during(int $companyId, string $from, string $to): DeductionLaw
            {
                $rule = static fn (int $version, string $category): DeductionRule => new DeductionRule(
                    $version,
                    ['en' => 'Invented rule', 'ar' => 'قاعدة مُختلَقة'],
                    $category,
                    ['en' => 'Invented requirement.', 'ar' => 'شرط مُختلَق.'],
                    null,
                    [[$from, $to]],
                );

                return new DeductionLaw([$rule(77, ExpenseCategory::RENT), $rule(78, ExpenseCategory::PAYROLL)]);
            }
        });

        $result = $this->examine('deduction_candidates');
        $rows = array_column($result->evidence, null, 'reference');

        self::assertSame(['candidate_with_a_bill' => 1, 'candidate_without_a_bill' => 1], $this->conditions($result));
        self::assertSame(['620000', '610000'], $this->references($result));
        self::assertSame('600.000000', $rows['620000']['amount']);
        self::assertSame(['2026-02', '2026-03'], $rows['620000']['months']);
        self::assertSame(1, $result->unjudged[0]['count'], 'The account nobody classified is neither a candidate nor ruled out.');

        // What somebody is paid is not on the row, and the value beside it asks for its own permission.
        self::assertNull($rows['610000']['amount']);
        self::assertStringNotContainsString('5000', self::written(array_diff_key($rows['610000'], ['values' => true])));
        self::assertSame([[], [Permissions::FINANCE_VIEW_PAYROLL_EXPENSES]], [$rows['620000']['values'][1]['needs'], $rows['610000']['values'][1]['needs']]);

        foreach ($result->evidence as $row) {
            self::assertSame(DeductionCandidates::REVIEW_REQUIRED, $row['review']);
            self::assertSame('Needs review', $row['values'][0]['value']);
            self::assertNotSame('', $row['values'][2]['value'], 'The gap that keeps it provisional.');
            self::assertSame('Invented requirement.', $row['values'][4]['value']);
        }

        self::assertSame([[77], [78]], [$rows['620000']['rule_version_ids'], $rows['610000']['rule_version_ids']]);
    }

    /** The class has one state to give a row, so no other can be given by a rule or by a caller. */
    #[Test]
    public function no_candidate_can_be_given_a_status_that_reads_as_settled(): void
    {
        $source = (string) file_get_contents((string) (new \ReflectionClass(DeductionCandidates::class))->getFileName());

        self::assertSame(1, substr_count($source, "'review' =>"));
        self::assertMatchesRegularExpression("/'review' => self::REVIEW_REQUIRED/", $source);
        self::assertCount(1, (new \ReflectionClass(DeductionCandidates::class))->getConstants(\ReflectionClassConstant::IS_PUBLIC));
    }

    // ─── Borders ───

    #[Test]
    public function a_document_whose_treatment_and_party_name_different_countries_is_found(): void
    {
        $home = $this->books->tax('Fixture home 5', 'KW');
        $abroad = $this->books->tax('Fixture abroad 5', 'AE');
        $export = $this->books->fiscalPosition('Fixture export', 'OM');
        $local = $this->books->partner('Fixture Local', ['country_code' => 'KW']);
        $foreign = $this->books->partner('Fixture Omani', ['country_code' => 'OM']);
        $unplaced = $this->books->partner('Fixture Unplaced');

        $sold = fn (string $name, int $partner, array $with = []) => $this->books->invoice($name, '2026-02-05', ['partner' => $partner, 'untaxed' => '100.000', ...$with]);

        // Ordinary: at home with home tax, abroad with none, and abroad with a position that says why.
        $sold('INV/1', $local, ['tax' => '5.000', 'tax_odoo_id' => $home]);
        $sold('INV/2', $foreign);
        $sold('INV/3', $foreign, ['tax' => '5.000', 'tax_odoo_id' => $home, 'fiscal_position_odoo_id' => $export]);
        $sold('INV/4', $unplaced, ['tax' => '5.000', 'tax_odoo_id' => $abroad]);

        $result = $this->examine('cross_border_treatment');
        self::assertSame(CheckResult::CLEAN, $result->status);
        self::assertSame([4, 2, 1], [$result->examined, $result->figures['documents_abroad'], $result->unjudged[0]['count']]);
        self::assertSame([['KW', 'OM', '2', '200', '5']], self::plain($result->figures['table']['rows']));

        $sold('INV/5', $foreign, ['tax' => '5.000', 'tax_odoo_id' => $home]);
        $sold('INV/6', $local, ['fiscal_position_odoo_id' => $export]);
        $sold('INV/7', $foreign, ['tax' => '5.000', 'tax_odoo_id' => $abroad]);
        $this->books->bill('BILL/1', '2026-02-05', ['partner' => $foreign, 'untaxed' => '80.000', 'tax' => '4.000', 'tax_odoo_id' => $home]);

        $result = $this->examine('cross_border_treatment');
        self::assertSame(
            ['home_tax_on_a_party_abroad' => 2, 'foreign_treatment_at_home' => 1, 'treatment_of_a_third_country' => 1],
            $this->conditions($result),
        );
        $rows = array_column($result->evidence, null, 'reference');
        self::assertSame(['OM', 'KW'], array_slice(array_column($rows['BILL/1']['values'], 'value'), 0, 2), 'A purchase comes from the supplier\'s country.');
    }

    /** The card at the delivery address has no country, and the company it belongs to has one. */
    #[Test]
    public function an_address_without_a_country_is_placed_by_the_company_it_belongs_to(): void
    {
        $head = $this->books->partner('Fixture Head', ['country_code' => 'OM']);
        $branch = $this->books->partner('Fixture Branch', ['commercial_partner_odoo_id' => $head]);
        $this->books->invoice('INV/1', '2026-02-05', ['partner' => $branch, 'commercial_partner_odoo_id' => $head]);

        self::assertSame(1, $this->examine('cross_border_treatment')->figures['documents_abroad']);
    }

    #[Test]
    public function with_no_country_on_either_side_borders_are_not_checked(): void
    {
        $this->books->invoice('INV/1', '2026-02-05', ['partner' => $this->books->partner('Fixture Unplaced')]);
        self::assertSame(CheckResult::SOURCE_NOT_HELD, $this->examine('cross_border_treatment')->code);

        $this->home->forceFill(['country_code' => null])->save();
        $this->books->invoice('INV/2', '2026-02-05', ['partner' => $this->books->partner('Fixture Placed', ['country_code' => 'OM'])]);
        self::assertSame(CheckResult::SOURCE_NOT_HELD, $this->examine('cross_border_treatment')->code);
    }

    /** The other account numbers its contacts from the same place, and its contact 1001 is not ours. */
    #[Test]
    public function a_party_is_placed_by_its_card_in_the_same_odoo_account(): void
    {
        $partner = $this->books->partner('Fixture Local', ['country_code' => 'KW']);
        (new MirroredBooks($this->other))->partner('Beta Foreigner', ['odoo_id' => $partner, 'country_code' => 'SA']);
        $this->books->invoice('INV/1', '2026-02-05', ['partner' => $partner]);

        $result = $this->examine('cross_border_treatment');
        self::assertSame([1, 0], [$result->examined, $result->figures['documents_abroad']]);
    }

    // ─── Other currencies ───

    #[Test]
    public function a_document_booked_far_from_the_rate_of_its_day_is_found(): void
    {
        // One dinar buys 3.25 dollars, so a dollar is worth 0.307692 of a dinar.
        $this->books->rate('USD', '2026-02-01', '3.25');
        $this->books->invoice('INV/1', '2026-02-05', ['currency_code' => 'USD', 'untaxed' => '1000.00', 'rate' => '0.307692']);
        $this->books->invoice('INV/2', '2026-02-05', ['currency_code' => 'USD', 'untaxed' => '1000.00', 'rate' => '0.31']);
        self::assertSame(CheckResult::CLEAN, $this->examine('foreign_exchange')->status, 'Within one percent.');

        $this->books->bill('BILL/1', '2026-02-06', ['currency_code' => 'USD', 'untaxed' => '1000.00', 'rate' => '0.35']);
        // A day no rate covers is another check's finding, and here it is only not judged.
        $this->books->invoice('INV/3', '2026-02-05', ['currency_code' => 'EUR', 'untaxed' => '10.00', 'rate' => '0.33']);

        $result = $this->examine('foreign_exchange');
        self::assertSame(['rate_far_from_the_table' => 1], $this->conditions($result));
        self::assertSame(['BILL/1', 'KWD'], [$result->evidence[0]['reference'], $result->evidence[0]['currency']]);
        self::assertSame(['1000.000000', '0.350000 KWD / USD', '0.307692 KWD / USD'], self::values($result->evidence[0]));
        self::assertSame(1, $result->unjudged[0]['count']);
    }

    /** A bill dated in one month and entered in the next may use the rate of either day. */
    #[Test]
    public function either_of_a_documents_two_dates_may_explain_its_rate(): void
    {
        $this->books->rate('USD', '2026-02-01', '3.25');
        $this->books->rate('USD', '2026-03-01', '4.00');
        $this->books->bill('BILL/1', '2026-02-20', ['date' => '2026-03-02', 'currency_code' => 'USD', 'untaxed' => '1000.00', 'rate' => '0.25']);

        self::assertSame(CheckResult::CLEAN, $this->examine('foreign_exchange')->status);
    }

    #[Test]
    public function an_item_settled_in_its_own_currency_and_open_in_the_books_is_found(): void
    {
        $this->books->rate('USD', '2026-02-01', '4.00');
        $paid = $this->books->invoice('INV/1', '2026-02-05', ['currency_code' => 'USD', 'untaxed' => '1000.00', 'rate' => '0.25']);
        $open = $this->books->invoice('INV/2', '2026-02-05', ['currency_code' => 'USD', 'untaxed' => '500.00', 'rate' => '0.25']);
        $line = $this->books->openLine($paid);
        $this->books->match($line, 999999, '248.000', '2026-03-01');
        DB::table('accounting_entry_lines')->where('odoo_id', $line)->update(['amount_residual' => '2.000', 'amount_residual_currency' => '0']);
        DB::table('accounting_entry_lines')->where('odoo_id', $this->books->openLine($open))->update(['amount_residual' => '125.000', 'amount_residual_currency' => '500.00']);

        $result = $this->examine('foreign_exchange');

        self::assertSame(['exchange_difference_not_posted' => 1], $this->conditions($result));
        self::assertSame(['INV/1', '2.000000', 'KWD'], [$result->evidence[0]['reference'], $result->evidence[0]['amount'], $result->evidence[0]['currency']]);
    }

    #[Test]
    public function books_with_one_currency_have_nothing_to_examine_here(): void
    {
        $this->books->invoice('INV/1', '2026-02-05');

        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->examine('foreign_exchange')->code);
    }

    private function taxAccount(): object
    {
        return $this->books->account('liability_current', 'Fixture tax account');
    }

    /** Tax paid to the authority from the bank. */
    private function settle(string $name, string $date, string $amount): void
    {
        $this->books->entry($name, $date, [[$this->taxAccount(), $amount, '0'], [$this->books->account('asset_cash', 'Fixture bank'), '0', $amount]], ['journal' => 'bank']);
    }

    private function classify(object $account, string $category): void
    {
        ExpenseClassification::assign($this->home, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account->id), $category);
    }
}

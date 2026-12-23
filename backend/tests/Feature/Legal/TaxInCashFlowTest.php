<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\CashFlow\TaxLiability;
use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Models\AccountingReconciliation;
use App\Models\Approval;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\LegalTaxBookEntry;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsReceipts;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * The taxes in a cash statement.
 *
 * Today is 10 December 2026. There is 370 in the bank, and November's invoices and bills, all of them
 * due, bring 630 more: a balance of 1,000 from the first day. November's value added tax comes to 39
 * and is due on the 28th; nobody has filed it when a test begins.
 */
final class TaxInCashFlowTest extends TestCase
{
    use HoldsReceipts;
    use PreparesFilings;
    use RefreshDatabase;

    /** @var array<string, LegalRuleVersion> */
    private array $asking = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        $this->journalEntry($this->company, '2026-12-01', [['1010', '370.000', '0'], ['3000', '0', '370.000']], 'bank');
        $this->isOf($this->duty, TaxType::VAT, '2026-12-28');
    }

    /** An estimate nobody has filed is assumed. The balance made of records does not know it. */
    #[Test]
    public function a_tax_worked_out_from_the_rules_is_assumed_and_leaves_the_recorded_balance_alone(): void
    {
        $statement = $this->statement();

        self::assertSame('1000.000', $statement['closing_cash']['value']);
        self::assertSame('961.000', $statement['closing_cash_with_assumptions']['value']);
        self::assertSame(['2026-12-28' => ['0.000', '39.000']], $this->taxBy($statement));
        self::assertSame(Stratum::ASSUMED, $statement['stratum']);

        $taxes = $statement['inputs']['taxes'];
        self::assertSame([Stratum::CONFIRMED, 0, '0.000'], [$taxes['filed']['stratum'], $taxes['filed']['count'], $taxes['filed']['in_window']['value']]);
        self::assertSame([Stratum::ASSUMED, 1, '39.000', 'estimated'], [
            $taxes['worked_out']['stratum'], $taxes['worked_out']['count'], $taxes['worked_out']['in_window']['value'], $taxes['worked_out']['in_window']['state'],
        ]);

        [$tax] = $taxes['items'];
        self::assertSame(
            ['Value added tax', 'ضريبة القيمة المضافة', 'Fixtureland', 'بلاد التجربة', ['from' => '2026-11-01', 'to' => '2026-11-30'], '2026-12-28', TaxLiability::OWED, Stratum::ASSUMED, '39.000'],
            [$tax['label'], $tax['label_ar'], $tax['place'], $tax['place_ar'], $tax['period'], $tax['on'], $tax['standing'], $tax['stratum'], $tax['counted']['value']],
        );
        self::assertContains('tax_worked_out_from_rules', array_column($statement['warnings'], 'code'));
    }

    /** The heart of it. Filed, the same tax moves from one chain to the other, and is there once. */
    #[Test]
    public function once_its_return_is_handed_in_the_same_tax_is_owed_on_the_record_and_counted_once(): void
    {
        $this->handedIn($this->approvedFiling())->assertCreated();
        $statement = $this->statement();

        self::assertSame(['2026-12-28' => ['39.000', '0.000']], $this->taxBy($statement));
        self::assertSame('39.000', $this->in($statement, '2026-12-28')['outflow']['value']);
        self::assertSame(['961.000', '961.000'], [$statement['closing_cash']['value'], $statement['closing_cash_with_assumptions']['value']]);

        $taxes = $statement['inputs']['taxes'];
        self::assertSame([1, '39.000', 'ok', 0], [$taxes['filed']['count'], $taxes['filed']['in_window']['value'], $taxes['filed']['in_window']['state'], $taxes['worked_out']['count']]);
        self::assertSame([[TaxLiability::OWED, Stratum::CONFIRMED]], array_map(static fn (array $tax): array => [$tax['standing'], $tax['stratum']], $taxes['items']));
        self::assertNotContains('tax_worked_out_from_rules', array_column($statement['warnings'], 'code'));
    }

    #[Test]
    public function what_was_paid_of_it_has_left_already(): void
    {
        $this->handedIn($this->approvedFiling())->assertCreated();
        // Without a paper it is somebody's word, and takes nothing off.
        $this->paid('14.000', withPaper: false)->assertCreated();
        self::assertSame(['2026-12-28' => ['39.000', '0.000']], $this->taxBy($this->statement()));
        $this->paid('14.000')->assertCreated();
        self::assertSame(['2026-12-28' => ['25.000', '0.000']], $this->taxBy($this->statement()));

        $this->paid('25.000')->assertCreated();
        $statement = $this->statement();
        self::assertSame([[], [], '1000.000'], [$this->taxBy($statement), $statement['inputs']['taxes']['items'], $statement['closing_cash']['value']]);
    }

    /**
     * An accountant who closes November posts what is owed as an entry with a payable on it. Until
     * somebody says that the two are one, the statement cannot know and takes both.
     */
    #[Test]
    public function a_tax_that_is_an_entry_in_the_books_is_counted_from_the_books_alone(): void
    {
        $this->handedIn($this->approvedFiling())->assertCreated();
        $this->owedInTheBooks('TAX/2026/11', '39.000', '2026-12-28');
        self::assertSame(['78.000', '922.000'], [$this->in($this->statement(), '2026-12-28')['outflow']['value'], $this->statement()['closing_cash']['value']]);

        $tie = (int) $this->tied('TAX/2026/11')->assertCreated()->json('data.id');
        $statement = $this->statement();

        self::assertSame(['39.000', '961.000', '961.000'], [
            $this->in($statement, '2026-12-28')['outflow']['value'], $statement['closing_cash']['value'], $statement['closing_cash_with_assumptions']['value'],
        ]);
        self::assertSame([], $this->taxBy($statement));
        [$tax] = $statement['inputs']['taxes']['items'];
        self::assertSame([TaxLiability::IN_THE_BOOKS, 'TAX/2026/11', null], [$tax['standing'], $tax['entry'], $tax['counted']]);
        self::assertSame('TAX/2026/11', $this->balance()['in_books']['number']);

        // Said of the wrong entry, it comes off, and the return is counted again.
        $this->callAs($this->owner, 'DELETE', '/api/v1/legal/tax-book-entries/'.$tie, ['reason' => 'That entry is the rent.'])->assertNoContent();
        self::assertSame('922.000', $this->statement()['closing_cash']['value']);
        self::assertNull($this->balance()['in_books']);
    }

    /** The same for an estimate: closed and posted before anybody filed. */
    #[Test]
    public function an_estimate_that_is_an_entry_in_the_books_is_not_assumed_as_well(): void
    {
        $this->owedInTheBooks('TAX/2026/11', '39.000', '2026-12-28');
        self::assertSame(['961.000', '922.000'], [$this->statement()['closing_cash']['value'], $this->statement()['closing_cash_with_assumptions']['value']]);

        $this->tied('TAX/2026/11')->assertCreated();
        self::assertSame(['961.000', '961.000'], [$this->statement()['closing_cash']['value'], $this->statement()['closing_cash_with_assumptions']['value']]);
    }

    /** Due last week. Whether it was paid is not known, so it is asked and not assumed either way. */
    #[Test]
    public function a_tax_due_before_the_statement_begins_waits_for_somebody_to_say_whether_it_was_paid(): void
    {
        $this->isOf($this->duty, TaxType::VAT, '2026-12-05');
        $statement = $this->statement();

        self::assertSame([[], '1000.000', '1000.000'], [$this->taxBy($statement), $statement['closing_cash']['value'], $statement['closing_cash_with_assumptions']['value']]);
        [$tax] = $statement['inputs']['taxes']['items'];
        self::assertSame([TaxLiability::PAYMENT_NOT_RECORDED, null, Unavailable::NOBODY_RECORDED_IT], [$tax['standing'], $tax['counted'], $tax['amount']['reason']]);
        self::assertContains('tax_due_before_the_statement_begins', array_column($statement['warnings'], 'code'));

        // Part of it is on record as paid, so the rest is overdue and leaves first.
        $this->paid('14.000')->assertCreated();
        $statement = $this->statement();
        self::assertSame(['2026-12-10' => ['0.000', '25.000']], $this->taxBy($statement));
        self::assertNotContains('tax_due_before_the_statement_begins', array_column($statement['warnings'], 'code'));
    }

    /** December is running and is taken as far as it goes. January has not begun. */
    #[Test]
    public function a_period_that_has_not_begun_is_named_and_not_worked_out(): void
    {
        $this->isOf($this->dutyIn($this->jurisdiction, from: '2026-12-01', to: '2026-12-31'), TaxType::VAT, '2027-01-28');
        $this->isOf($this->dutyIn($this->jurisdiction, from: '2027-01-01', to: '2027-01-31'), TaxType::VAT, '2027-02-28');
        $this->document($this->company, '2026-12-04', '100.000', '5.000');

        $statement = $this->statement(90);

        self::assertSame(['2026-12-26' => ['0.000', '39.000'], '2027-01-23' => ['0.000', '5.000']], $this->taxBy($statement));
        $january = $statement['inputs']['taxes']['items'][2];
        self::assertSame([TaxLiability::NOT_BEGUN, 'unavailable', null], [$january['standing'], $january['amount']['state'], $january['counted']]);
        self::assertContains('tax_on_days_that_have_not_begun', array_column($statement['warnings'], 'code'));
    }

    /** Wages are kept in no source this platform reads. Saying so must not take the balance away. */
    #[Test]
    public function a_tax_with_no_source_is_named_and_stops_nothing(): void
    {
        $this->isOf($this->dutyIn($this->jurisdiction), TaxType::PAYROLL, '2026-12-15');
        $statement = $this->statement();

        self::assertSame(['1000.000', '961.000'], [$statement['closing_cash']['value'], $statement['closing_cash_with_assumptions']['value']]);
        self::assertContains(TaxLiability::NO_SOURCE, array_column($statement['inputs']['taxes']['items'], 'standing'));
        self::assertContains('tax_with_no_source', array_column($statement['warnings'], 'code'));
    }

    /** Owed, dated, and nobody can say how much: a balance that assumed nought would be a wrong one. */
    #[Test]
    public function a_tax_nobody_can_work_out_stops_the_balance_that_would_assume_it_and_no_other(): void
    {
        $this->isOf($this->dutyIn($this->jurisdiction), TaxType::WITHHOLDING, '2026-12-15');
        $statement = $this->statement();

        self::assertSame('1000.000', $statement['closing_cash']['value']);
        self::assertSame(['unavailable', Unavailable::NO_RATE_RULE_IN_FORCE], [
            $statement['closing_cash_with_assumptions']['state'], $statement['inputs']['taxes']['worked_out']['in_window']['reason'],
        ]);
    }

    #[Test]
    public function a_tax_with_no_day_is_listed_and_is_in_no_column(): void
    {
        $this->isOf($this->duty, TaxType::VAT, null);
        $statement = $this->statement();

        self::assertSame([[], '1000.000'], [$this->taxBy($statement), $statement['closing_cash_with_assumptions']['value']]);
        self::assertSame(['undated', '39.000'], [$statement['inputs']['taxes']['items'][0]['placement'], $statement['inputs']['taxes']['items'][0]['amount']['value']]);
        self::assertContains('tax_with_no_day', array_column($statement['warnings'], 'code'));
    }

    /** More was paid for the month than came due. It comes back when it comes back. */
    #[Test]
    public function what_an_authority_owes_back_is_named_and_is_no_money_in(): void
    {
        $this->handedIn($this->approvedFiling())->assertCreated();
        $this->paid('50.000')->assertCreated();
        $statement = $this->statement();

        self::assertSame(['1000.000', '0.000'], [$statement['closing_cash']['value'], $this->in($statement, '2026-12-28')['inflow']['value']]);
        self::assertSame([TaxLiability::OWED_BACK, '-11.000'], [$statement['inputs']['taxes']['items'][0]['standing'], $statement['inputs']['taxes']['items'][0]['amount']['value']]);
        self::assertContains('tax_owed_back', array_column($statement['warnings'], 'code'));
    }

    #[Test]
    public function a_tax_of_another_currency_counts_at_the_rate_of_today(): void
    {
        $this->exchange('AED', '12.000000', '2026-12-10');
        $this->handedIn($this->approvedFiling())->assertCreated();

        $statement = $this->statement(currency: 'AED');

        // 39 dinars at 12 dirhams each, and the tax itself is still said in dinars.
        self::assertSame(['2026-12-28' => ['468.00', '0.00']], $this->taxBy($statement));
        self::assertSame(['KWD', '39.000'], [$statement['inputs']['taxes']['items'][0]['amount']['currency'], $statement['inputs']['taxes']['items'][0]['amount']['value']]);
    }

    #[Test]
    public function with_no_exchange_rate_the_balance_stops_where_the_tax_falls_due(): void
    {
        $this->handedIn($this->approvedFiling())->assertCreated();
        CurrencyRate::query()->delete();
        $statement = $this->statement(currency: 'AED');

        self::assertSame('unavailable', $statement['closing_cash']['state']);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $statement['inputs']['taxes']['filed']['in_window']['reason']);
    }

    /** Somebody who reads cash and no tax is told that a tax is missing, and not which or whose. */
    #[Test]
    public function a_reader_without_the_tax_grants_is_told_that_a_tax_is_withheld_and_not_which(): void
    {
        $this->handedIn($this->approvedFiling())->assertCreated();
        $reader = $this->userWith([
            Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_EXPENSES, Permissions::PURCHASES_VIEW,
        ], [(int) $this->company->id]);
        $answer = $this->cash($reader)->assertOk();
        $statement = $answer->json('data');

        self::assertSame(['unavailable', Unavailable::NOT_PERMITTED], [$statement['inputs']['taxes']['filed']['in_window']['state'], $statement['inputs']['taxes']['filed']['in_window']['reason']]);
        self::assertSame('unavailable', $statement['closing_cash']['state']);
        self::assertSame(['A tax', 'ضريبة', ''], [$statement['inputs']['taxes']['items'][0]['label'], $statement['inputs']['taxes']['items'][0]['label_ar'], $statement['inputs']['taxes']['items'][0]['place']]);

        foreach (['Fixtureland', 'بلاد التجربة', 'Value added', '39.000', '961.000'] as $kept) {
            self::assertStringNotContainsString($kept, (string) json_encode($statement['inputs']['taxes'], JSON_UNESCAPED_UNICODE));
        }
    }

    /** The other company of the same reader, and the other reader of the same day. */
    #[Test]
    public function a_company_the_entity_does_not_hold_has_none_of_its_tax(): void
    {
        $second = Company::query()->withoutGlobalScopes()->whereKeyNot($this->company->id)->firstOrFail();
        $this->booksRead($second, '2026-12-09 22:00:00');
        $both = $this->userWithEverything([(int) $this->company->id, (int) $second->id]);
        $statement = $this->callAs($both, 'GET', '/api/v1/analytics/cash-flow?horizon=30&grain=day&currency=KWD&companies[]='.$second->id)->assertOk()->json('data');

        self::assertSame([], $statement['inputs']['taxes']['items']);
        self::assertSame([], $this->taxBy($statement));
    }

    /** One statement, asked for by a page, a report and the alert that runs at night. */
    #[Test]
    public function the_report_and_the_alert_say_what_the_page_says(): void
    {
        // All but 10 of it leaves the bank. The tax then takes the balance below nothing.
        $this->journalEntry($this->company, '2026-12-02', [['3000', '990.000', '0'], ['1010', '0', '990.000']], 'bank');
        self::assertSame(['10.000', '-29.000'], [$this->statement(90)['closing_cash']['value'], $this->statement(90)['closing_cash_with_assumptions']['value']]);

        $alert = fn (): ?array => collect($this->callAs($this->owner, 'GET', '/api/v1/insights?start=2026-12-01&end=2026-12-10')->assertOk()->json('data'))->firstWhere('kind', 'forecast_cash_shortage');
        $rows = fn (): Collection => collect($this->callAs($this->owner, 'GET', '/api/v1/reports/cash_flow_forecast?range=custom&start=2026-12-10&end=2026-12-10')->assertOk()->json('data.rows'));
        $found = $alert();

        self::assertSame(['with_assumptions', '-29.000 KWD'], [$found['figures']['chain'], $found['figures']['shortfall_closing']]);
        self::assertSame(['39.000', '-29.000', '10.000'], [
            $rows()->sole(static fn (array $row): bool => (float) $row['tax_worked_out'] !== 0.0)['tax_worked_out'],
            $rows()->last()['closing_with_assumptions'], $rows()->last()['closing'],
        ]);

        // Filed, it is a fact to act on, in all three.
        $this->handedIn($this->approvedFiling())->assertCreated();
        // The findings of a day are kept for a while. The next time they are looked for is meant here.
        Cache::flush();
        self::assertSame(['records_only', 'urgent'], [$alert()['figures']['chain'], $alert()['severity']]);
        self::assertSame(['39.000', '-29.000'], [
            $rows()->sole(static fn (array $row): bool => (float) $row['tax_in_outflow'] !== 0.0)['tax_in_outflow'], $rows()->last()['closing'],
        ]);
    }

    /** Whoever sees the tax and may not take it along has the forecast without it, and reads in the file that it is not there. */
    #[Test]
    public function a_file_of_the_forecast_leaves_the_tax_out_for_whoever_may_not_take_it_along(): void
    {
        $file = function (User $by): string {
            $this->callAs($by, 'POST', '/api/v1/exports', ['report' => 'cash_flow_forecast', 'format' => 'csv', 'range' => 'custom', 'start' => '2026-12-10', 'end' => '2026-12-10'])->assertCreated();

            return (string) ReportExport::query()->latest('id')->firstOrFail()->file()?->contents();
        };
        $keeps = $this->userWith(array_values(array_diff(Permissions::all(), [Permissions::TAX_EXPORT])), [(int) $this->company->id]);
        $says = Permissions::catalogue()[Permissions::TAX_EXPORT][1];

        self::assertStringContainsString('39.000', $file($this->owner));
        self::assertSame('39.000', $this->cash($keeps)->assertOk()->json('data.inputs.taxes.items.0.amount.value'));
        $part = $file($keeps);
        self::assertStringNotContainsString('39.000', $part);
        self::assertStringContainsString($says, $part);
    }

    // ------------------------------------------------------------------ saying that the two are one

    #[Test]
    public function only_an_open_payable_of_these_books_can_be_the_tax(): void
    {
        $other = Company::query()->withoutGlobalScopes()->whereKeyNot($this->company->id)->firstOrFail();
        $this->openBook($other);
        $refusal = fn (string $number, array $with = []): array => $this->tied($number, $with)->assertUnprocessable()->json('problems');

        // Nothing payable on it: the payables do not carry it, so the tax would be in neither.
        $this->journalEntry($this->company, '2026-12-08', [['6000', '39.000', '0'], ['2200', '0', '39.000']], name: 'NOTHING/PAYABLE');
        $this->journalEntry($this->company, '2026-12-08', [['6000', '39.000', '0'], ['2100', '0', '39.000']], name: 'DRAFT/1', state: 'draft');
        $this->journalEntry($other, '2026-12-08', [['6000', '39.000', '0'], ['2100', '0', '39.000']], name: 'OF/ANOTHER/COMPANY');
        $gone = $this->owedInTheBooks('DELETED/1', '39.000', '2026-12-28');
        DB::table('accounting_entry_lines')->where('move_odoo_id', $gone)->update(['removed_at' => now()]);

        foreach (['NOTHING/PAYABLE', 'DRAFT/1', 'OF/ANOTHER/COMPANY', 'DELETED/1', 'NO/SUCH/NUMBER'] as $number) {
            self::assertSame(['no_such_entry'], $refusal($number), $number);
        }

        $this->owedInTheBooks('TWICE/1', '39.000', '2026-12-28');
        $this->owedInTheBooks('TWICE/1', '40.000', '2026-12-28');
        self::assertSame(['several_entries_of_that_number'], $refusal('TWICE/1'));

        $this->owedInTheBooks('TAX/2026/11', '39.000', '2026-12-28');
        self::assertSame(['not_these_books'], $refusal('TAX/2026/11', ['company_id' => $other->id]));
        $this->tied('TAX/2026/11', ['period_to' => '2026-10-31'])->assertUnprocessable()->assertJsonValidationErrors('period_to');
        $this->tied('TAX/2026/11', ['tax' => 'dividend'])->assertUnprocessable()->assertJsonValidationErrors('tax');

        $this->tied('TAX/2026/11')->assertCreated();
        $this->owedInTheBooks('TAX/2026/11B', '39.000', '2026-12-28');
        self::assertSame(['already_named'], $refusal('TAX/2026/11B'));
        self::assertSame('هذه الضريبة مربوطة بقيد لهذه الفترة من قبل. أزل الربط السابق أولاً.', $this->tied('TAX/2026/11B')->json('details.0.ar'));
    }

    /** One entry posted for two months: each month is its part of it, and nothing of the entry is owed twice. */
    #[Test]
    public function an_entry_for_two_taxes_is_divided_between_them_and_never_counted_twice(): void
    {
        $this->handedIn($this->approvedFiling())->assertCreated();
        $this->owedInTheBooks('TAX/2026/Q4', '59.000', '2026-12-28');
        $december = ['period_from' => '2026-12-01', 'period_to' => '2026-12-31'];
        $this->tied('TAX/2026/Q4', ['share' => '39.000', 'document_id' => $this->receiptOf($this->entity)])->assertCreated();

        // The second has to say how much of it, and no more than the first left.
        $silent = $this->tied('TAX/2026/Q4', $december)->assertUnprocessable();
        self::assertSame([['share_not_said'], '20.000'], [$silent->json('problems'), $silent->json('free.amount')]);
        $tooMuch = $this->tied('TAX/2026/Q4', [...$december, 'share' => '20.001'])->assertUnprocessable();
        self::assertSame(['share_not_free'], $tooMuch->json('problems'));
        self::assertStringContainsString('20.000', (string) $tooMuch->json('message'));
        $this->tied('TAX/2026/Q4', [...$december, 'share' => '20.000', 'document_id' => $this->receiptOf($this->entity)])->assertCreated();

        self::assertSame(['39.000000', 'open', null], $this->entrySays());

        // A part of the entry is paid, and nothing says for which month. Neither counts as paid.
        $this->paidInTheBooks('TAX/2026/Q4', '39.000');
        self::assertSame(['39.000000', 'open', null], $this->entrySays());

        $this->paidInTheBooks('TAX/2026/Q4', '20.000');
        self::assertSame(['39.000', '0.000'], [$this->balance()['paid']['value'], $this->balance()['outstanding']['value']]);
    }

    /** An entry that comes to something else shows nothing, so the tax stays owed until a paper or a second person says that it is. */
    #[Test]
    public function an_entry_that_does_not_show_that_it_is_the_tax_counts_for_nothing_until_somebody_else_agrees(): void
    {
        $this->handedIn($this->approvedFiling())->assertCreated();
        $this->owedInTheBooks('RENT/2026/12', '5.000', '2026-12-28', from: '6000');
        $id = (int) $this->tied('RENT/2026/12')->assertCreated()->json('data.id');

        self::assertSame([true, 'waiting'], [$this->balance()['in_books']['waits'] ?? null, $this->balance()['in_books']['stands']]);
        self::assertSame(['2026-12-28' => ['39.000', '0.000']], $this->taxBy($this->statement()));

        // Paid in the books, it is still not this tax.
        $this->paidInTheBooks('RENT/2026/12', '5.000');
        self::assertSame('39.000', $this->balance()['outstanding']['value']);

        $request = Approval::query()->withoutGlobalScopes()->where('subject_type', LegalTaxBookEntry::class)->where('subject_id', $id)->sole();
        $yes = fn (User $by): TestResponse => $this->callAs($by, 'POST', '/api/v1/legal/approvals/'.$request->id.'/approval', ['seen_digest' => $request->payload_digest, 'qualification' => 'Tax agent']);
        self::assertGreaterThanOrEqual(400, $yes($this->owner)->status());
        self::assertSame('waiting', DB::table('legal_tax_book_entries')->where('id', $id)->value('state'));

        $yes($this->userWithEverything([(int) $this->company->id]))->assertOk();
        self::assertSame('stands', DB::table('legal_tax_book_entries')->where('id', $id)->value('state'));
        // It is the tax now, and five of the thirty nine were paid by it.
        self::assertSame(['5.000', '34.000'], [$this->balance()['paid']['value'], $this->balance()['outstanding']['value']]);
    }

    #[Test]
    public function a_paper_lets_a_tie_stand_and_nobody_is_asked_any_longer(): void
    {
        $this->owedInTheBooks('TAX/2026/11', '30.000', '2026-12-28', from: '6000');
        $id = (int) $this->tied('TAX/2026/11')->assertCreated()->json('data.id');
        $add = fn (): TestResponse => $this->callAs($this->owner, 'POST', '/api/v1/legal/tax-book-entries/'.$id.'/document', ['document_id' => $this->receiptOf($this->entity)]);

        $add()->assertNoContent();
        self::assertSame('stands', DB::table('legal_tax_book_entries')->where('id', $id)->value('state'));
        self::assertSame([Approval::SUPERSEDED], Approval::query()->withoutGlobalScopes()->where('subject_type', LegalTaxBookEntry::class)->pluck('status')->all());
        self::assertSame(['not_waiting'], $add()->assertUnprocessable()->json('problems'));
    }

    /** Both are counted until somebody says they are one, and the statement and the ledger say which entry it may be. */
    #[Test]
    public function an_open_entry_that_may_be_the_tax_is_named_and_tied_by_nobody_but_a_person(): void
    {
        $this->handedIn($this->approvedFiling())->assertCreated();
        self::assertNotContains('tax_beside_an_open_entry', array_column($this->statement()['warnings'], 'code'));
        $this->owedInTheBooks('TAX/2026/11', '39.000', '2026-12-28');

        self::assertContains('tax_beside_an_open_entry', array_column($this->statement()['warnings'], 'code'));
        self::assertSame([['number' => 'TAX/2026/11', 'dated' => '2026-12-08', 'amount' => '39.000', 'currency' => 'KWD']], $this->balance()['entries_offered']);
        self::assertSame(0, DB::table('legal_tax_book_entries')->count());

        $this->tied('TAX/2026/11')->assertCreated();
        self::assertSame([], $this->balance()['entries_offered']);
        self::assertNotContains('tax_beside_an_open_entry', array_column($this->statement()['warnings'], 'code'));
    }

    #[Test]
    public function saying_it_and_taking_it_off_take_the_grant_and_leave_a_trace(): void
    {
        $this->owedInTheBooks('TAX/2026/11', '39.000', '2026-12-28');
        $reads = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]);
        $this->tied('TAX/2026/11', by: $reads)->assertForbidden();
        $elsewhere = $this->userWithEverything([(int) Company::query()->withoutGlobalScopes()->whereKeyNot($this->company->id)->value('id')]);
        $this->tied('TAX/2026/11', by: $elsewhere)->assertNotFound();

        $id = (int) $this->tied('TAX/2026/11')->assertCreated()->json('data.id');
        $off = fn (User $by, string $reason): TestResponse => $this->callAs($by, 'DELETE', '/api/v1/legal/tax-book-entries/'.$id, ['reason' => $reason]);

        $off($reads, 'It was the wrong entry.')->assertForbidden();
        $off($elsewhere, 'It was the wrong entry.')->assertNotFound();
        $off($this->owner, 'Wrong.')->assertUnprocessable();
        $off($this->owner, 'It was the wrong entry.')->assertNoContent();
        $off($this->owner, 'It was the wrong entry.')->assertConflict();

        $kept = DB::table('legal_tax_book_entries')->where('id', $id)->sole();
        self::assertSame(['TAX/2026/11', 'It was the wrong entry.', (int) $this->owner->id], [$kept->number, $kept->withdrawal_reason, (int) $kept->withdrawn_by]);
        self::assertSame(['legal.tax_book_entry_named', 'legal.tax_book_entry_withdrawn'], DB::table('audit_logs')
            ->where('action', 'like', 'legal.tax_book_entry%')->orderBy('id')->pluck('action')->all());
        // The books themselves are as they were.
        self::assertSame(1, DB::table('accounting_entry_lines')->where('move_name', 'TAX/2026/11')->where('account_code', '2100')->whereNull('removed_at')->count());
    }

    /** @return iterable<string, array{0: ?string, 1: bool, 2: string, 3: string}> its day, whether the books hold it, what is counted and what is said */
    public static function daysItMayFallDue(): iterable
    {
        yield 'in these weeks' => ['2026-12-28', false, '39.000', 'cash_holds'];
        yield 'on the last day of them' => ['2027-03-09', false, '39.000', 'cash_holds'];
        yield 'on the day after' => ['2027-03-10', false, '0.000', 'cash_holds'];
        yield 'on no day that anybody stated' => [null, false, '0.000', 'tax_not_in_cash'];
        yield 'on no day, and an open entry of the books is it' => [null, true, '0.000', 'cash_holds'];
        yield 'last week, and nobody said whether it was paid' => ['2026-12-05', false, '0.000', 'tax_not_in_cash'];
    }

    /** The executives' review reads this statement, and says that the cash holds only where it answers for every tax. */
    #[Test]
    #[DataProvider('daysItMayFallDue')]
    public function a_review_says_the_cash_holds_only_where_the_statement_answers_for_every_tax(?string $due, bool $isInTheBooks, string $counted, string $said): void
    {
        $this->isOf($this->duty, TaxType::VAT, $due);

        if ($isInTheBooks) {
            $this->owedInTheBooks('TAX/2026/11', '39.000', '2026-12-28');
            $this->tied('TAX/2026/11')->assertCreated();
        }

        $reviews = '/api/v1/legal/entities/'.$this->entity->id.'/executive-reviews';
        $id = $this->callAs($this->owner, 'POST', $reviews, ['from' => '2026-11-01', 'to' => '2026-11-30', 'days_ahead' => 90])->assertAccepted()->json('data.id');
        $steps = collect($this->callAs($this->owner, 'GET', $reviews.'/'.$id)->assertOk()->json('data.steps'))->keyBy('step');
        $cash = collect($steps['liquidity']['figures'])->keyBy('key');

        self::assertSame(['39.000'], collect($steps['taxes']['figures'])->where('key', 'tax_owed')->pluck('amount.value')->all());
        self::assertSame([$counted, [$said]], [$cash['tax_out_worked_out']['amount']['value'], array_column($steps['liquidity']['findings'], 'code')]);
        // It is counted in weeks, and this one began before today: the lowest cash to come is on no day that is past.
        self::assertGreaterThanOrEqual('2026-12-10', substr($cash['minimum_cash']['about']['en'], -10));
    }

    /** No amount to come is projected from a trend here: the schedule reads what is on record. */
    #[Test]
    public function the_forecast_engine_is_never_asked(): void
    {
        $this->app->bind(ForecastEngine::class, static fn () => throw new LogicException('The forecast was asked.'));
        $this->isOf($this->dutyIn($this->jurisdiction, from: '2027-01-01', to: '2027-01-31'), TaxType::VAT, '2027-02-28');

        self::assertSame('961.000', $this->statement(90)['closing_cash_with_assumptions']['value']);

        foreach (['Domain/Intelligence/CashFlow/TaxLiabilitySchedule.php', 'Providers/Legal/TaxDueInCash.php', 'Providers/Legal/TaxBalances.php'] as $file) {
            self::assertStringNotContainsString('Forecast', (string) file_get_contents(app_path($file)), $file);
        }
    }

    // ------------------------------------------------------------------ helpers

    /** The duty is to file a return of this tax, by this day. */
    private function isOf(LegalObligation $duty, string $tax, ?string $due): void
    {
        $this->asking[$tax] ??= $this->approvedRule($this->jurisdiction, RuleOutcome::FILING_REQUIREMENT, [
            'form' => 'FX-1', 'frequency' => 'month', 'tax' => $tax,
        ], key: $tax.'.return', packCode: 'FIX.filing.'.$tax, topic: $tax === TaxType::VAT ? 'governance_and_filings' : ($tax === TaxType::PAYROLL ? 'payroll_and_social' : 'accounting_and_audit'));

        DB::table('legal_obligations')->where('id', $duty->id)->update([
            'determined_rule_version_id' => $this->asking[$tax]->id,
            'due_rule_version_id' => $due === null ? null : $this->asking[$tax]->id, 'due_on' => $due, 'due_timezone' => $due === null ? null : 'Asia/Kuwait',
        ]);
    }

    private function cash(User $reader, int $days = 30, string $currency = 'KWD'): TestResponse
    {
        return $this->callAs($reader, 'GET', '/api/v1/analytics/cash-flow?'.http_build_query([
            'horizon' => $days, 'grain' => $days > 40 ? 'week' : 'day', 'basis' => Stratum::CONFIRMED, 'currency' => $currency, 'companies' => [$this->company->id],
        ]));
    }

    /** @return array<string, mixed> */
    private function statement(int $days = 30, string $currency = 'KWD'): array
    {
        return $this->cash($this->owner, $days, $currency)->assertOk()->json('data');
    }

    /**
     * The columns with a tax in them: what is on a return, and what is worked out.
     *
     * @param  array<string, mixed>  $statement
     * @return array<string, array{0: ?string, 1: ?string}>
     */
    private function taxBy(array $statement): array
    {
        $found = [];

        foreach ($statement['buckets'] as $bucket) {
            $both = [$bucket['tax_in_outflow']['value'] ?? null, $bucket['tax_worked_out']['value'] ?? null];

            if (array_filter($both, static fn (?string $value): bool => $value === null || (float) $value !== 0.0) !== []) {
                $found[$bucket['bucket']] = $both;
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $statement
     * @return array<string, mixed>
     */
    private function in(array $statement, string $day): array
    {
        return collect($statement['buckets'])->keyBy('bucket')->all()[$day];
    }

    private function paid(string $amount, bool $withPaper = true): TestResponse
    {
        static $sequence = 0;

        return $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-payments', [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'amount' => $amount, 'currency' => 'KWD', 'paid_on' => '2026-12-09', 'reference' => 'FIX-'.++$sequence,
            'document_id' => $withPaper ? $this->receiptOf($this->entity) : null,
        ]);
    }

    /** What an accountant posts when a tax period is closed: a payable, still open. */
    private function owedInTheBooks(string $number, string $amount, string $due, string $from = '2200'): int
    {
        $move = $this->journalEntry($this->company, '2026-12-08', [[$from, $amount, '0'], ['2100', '0', $amount]], name: $number);
        DB::table('accounting_entry_lines')->where('move_odoo_id', $move)->where('account_code', '2100')
            ->update(['amount_residual' => '-'.$amount, 'date_maturity' => $due]);

        return $move;
    }

    /** What a bank line matched to an entry does to it. */
    private function paidInTheBooks(string $number, string $amount): void
    {
        static $sequence = 8800;

        $line = DB::table('accounting_entry_lines')->where('move_name', $number)->where('account_code', '2100')->sole();
        DB::table('accounting_entry_lines')->where('id', $line->id)->update(['amount_residual' => bcadd((string) $line->amount_residual, $amount, 6)]);
        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $line->odoo_connection_id, 'odoo_id' => ++$sequence, 'company_id' => $line->company_id,
            'debit_move_line_odoo_id' => 990000 + $sequence, 'credit_move_line_odoo_id' => $line->odoo_id, 'amount' => $amount, 'max_date' => '2026-12-09', 'synced_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $with */
    private function tied(string $number, array $with = [], ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-book-entries', [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'number' => $number, ...$with,
        ]);
    }

    /** @return list<?string> what of the entry is November's, how it stands and what of the tax is paid by it */
    private function entrySays(): array
    {
        $balance = $this->balance();

        return [$balance['in_books']['share'], $balance['in_books']['stands'], $balance['paid']['value']];
    }

    /** @return array<string, mixed> */
    private function balance(): array
    {
        return collect($this->callAs($this->owner, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/tax-settlements?company_id='.$this->company->id.'&from=2026-11-01&to=2026-11-30')
            ->assertOk()->json('data.balances'))->where('tax', TaxType::VAT)->sole();
    }

    private function exchange(string $currency, string $units, string $on): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 990, 'currency_code' => $currency, 'company_id' => null,
            'base_currency_code' => 'KWD', 'rate_date' => $on, 'rate' => $units, 'inverse_rate' => bcdiv('1', $units, 12), 'source' => 'odoo', 'synced_at' => now(),
        ]);
    }
}

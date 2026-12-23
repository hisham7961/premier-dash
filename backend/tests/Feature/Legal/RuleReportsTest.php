<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\RuleReports;
use App\Domain\Support\ArtifactClass;
use App\Jobs\RunReportExport;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceTax;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\LegalTaxAdjustment;
use App\Models\Partner;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\Support\OpensAWorkpaper;
use Tests\Support\RunsATaxLedger;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * The returns worked out from approved rules: a value added tax return, a sales tax by place and
 * the tax on profit.
 *
 * Every percentage here is made up. What is tested is that a figure comes from a rule somebody
 * approved and names it, that a figure nobody can settle is never nought, and that a total with a
 * hole above it is not printed.
 */
final class RuleReportsTest extends TestCase
{
    use KeepsBooks;
    use OpensAWorkpaper;
    use RefreshDatabase;
    use RunsATaxLedger;
    use SupersedesAnApprovedRule;

    private const FROM = '2026-11-01';

    private const TO = '2026-11-30';

    /** Why an adjustment is made, as the person who recorded it wrote it. */
    private const BASIS = 'From the fixture ledger, written for this test.';

    private Company $other;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->contextFor($this->owner);

        $this->jurisdiction = $this->place('ZZ', 'country', 'Fixtureland', 'بلاد التجربة');
        $this->entity = $this->anEntityOwning($this->company);

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
    }

    // ── The value added tax return ────────────────────────────────────────────────────

    #[Test]
    public function every_line_of_a_return_names_the_approved_rule_it_was_worked_out_from(): void
    {
        $this->novembersDocuments();
        $rate = $this->vat('5', publish: false);
        $recovery = $this->recovery('40');

        $rows = $this->report(RuleReports::VAT_RETURN);

        // 1,000 sold less 100 taken back, at five in every hundred.
        $sales = $this->line($rows, 'All sales');
        self::assertSame(['900.000', '5', '45.000'], [$sales['base'], $sales['rate'], $sales['amount']]);
        self::assertSame((string) $rate->id, (string) $sales['rule_version']);
        // The base, the rate and the rule stand in columns of their own and are not read out again.
        self::assertNull($sales['note']);
        self::assertNull($sales['note_ar']);

        // 15 was charged by suppliers. The rule gives back two fifths of it and no more.
        $recovered = $this->line($rows, 'Recoverable');
        self::assertSame(['15.000', '40', '6.000'], [$recovered['base'], $recovered['rate'], $recovered['amount']]);
        self::assertSame((string) $recovery->id, (string) $recovered['rule_version']);

        self::assertSame('45.000', $this->line($rows, 'Output tax')['amount']);
        self::assertSame('6.000', $this->line($rows, 'Input tax that may be recovered')['amount']);
        self::assertSame('0.000', $this->line($rows, 'Adjustments counted')['amount']);
        self::assertSame('39.000', $this->line($rows, 'Net payable')['amount']);
    }

    /** No approved rate: there is no return to draw. The reason is given and no nought is. */
    #[Test]
    #[DataProvider('reportsWithNothingToApply')]
    public function without_an_approved_rule_the_report_is_refused_and_never_nought(string $report, string $because, string $becauseAr): void
    {
        $this->novembersDocuments();

        $answer = $this->answer($report);

        self::assertFalse($answer['meta']['available']);
        self::assertStringContainsString($because, $answer['meta']['unavailable_reason']);
        self::assertStringContainsString($becauseAr, $answer['meta']['unavailable_reason_ar']);
        self::assertSame([], $answer['data']['rows']);
        // The columns are still there, so a reader sees what the report would have held.
        self::assertContains('amount', array_column($answer['data']['columns'], 'id'));
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function reportsWithNothingToApply(): iterable
    {
        yield 'value added tax' => [RuleReports::VAT_RETURN, 'No approved rule states a value added tax rate', 'لا توجد قاعدة معتمدة تنصّ على نسبة لضريبة القيمة المضافة'];
        yield 'sales tax' => [RuleReports::SALES_TAX, 'No approved rule says whether a sales tax is charged here', 'لا توجد قاعدة معتمدة تبيّن هل تُفرض هنا ضريبة مبيعات'];
        yield 'tax on profit' => [RuleReports::CORPORATE_TAX, 'No approved rule states a tax on profit', 'لا توجد قاعدة معتمدة تنصّ على ضريبة على الأرباح'];
    }

    /** The purchases side has no rule, so how much comes back is not known and neither is the net. */
    #[Test]
    public function tax_on_purchases_is_not_assumed_to_come_back(): void
    {
        $this->novembersDocuments();
        $this->vat('5');

        $rows = $this->report(RuleReports::VAT_RETURN);

        self::assertSame('45.000', $this->line($rows, 'Output tax')['amount'], 'what is settled stays on the page');
        self::assertSame('15.000', $this->line($rows, 'Charged by suppliers, as recorded')['amount']);

        foreach (['Recoverable', 'Input tax that may be recovered', 'Net payable or reclaimable'] as $line) {
            self::assertNull($this->line($rows, $line)['amount'], $line);
            self::assertNotSame('', (string) $this->line($rows, $line)['note'], $line);
            self::assertNotSame('', (string) $this->line($rows, $line)['note_ar'], $line);
        }

        self::assertStringContainsString('No approved rule states how much', $this->line($rows, 'Recoverable')['note']);
    }

    #[Test]
    public function a_rate_that_changed_inside_the_period_cuts_it_in_two(): void
    {
        $this->novembersDocuments();
        $first = $this->vat('5', publish: false);
        $this->recovery('100');
        $second = $this->supersedeApprovedRule($first, ['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::VAT], effectiveFrom: '2026-11-16', packEffectiveFrom: '2026-01-01', publish: false);
        // Published over the same history, so the recovery rule has to be in the new version too.
        $this->supersedeApprovedRule(
            $this->versionOf('vat.recovery'),
            ['rate' => '100', 'unit' => 'percent', 'tax' => TaxType::VAT, 'basis' => RateBasis::INPUT_TAX],
            ruleVersionLabel: '2026.12.2', effectiveFrom: '2026-01-01', packEffectiveFrom: '2026-01-01',
        );

        $rows = $this->report(RuleReports::VAT_RETURN);
        $before = $this->line($rows, 'All sales, 1 to 15 November 2026');
        $after = $this->line($rows, 'All sales, 16 to 30 November 2026');

        self::assertSame(['1000.000', '5', '50.000', (string) $first->id], [$before['base'], $before['rate'], $before['amount'], (string) $before['rule_version']]);
        // What was taken back on the 20th was taken back at the later rate.
        self::assertSame(['-100.000', '10', '-10.000', (string) $second->id], [$after['base'], $after['rate'], $after['amount'], (string) $after['rule_version']]);
        self::assertSame('40.000', $this->line($rows, 'Output tax')['amount']);
    }

    /** Odoo says a document has tax and holds no line for it. That tax is somewhere, and not nought. */
    #[Test]
    public function a_purchase_whose_tax_never_arrived_is_a_gap(): void
    {
        $this->novembersDocuments();
        $this->vat('5', publish: false);
        $this->recovery('100');
        InvoiceTax::query()->withoutGlobalScopes()->where('tax_amount', '15')->delete();

        $rows = $this->report(RuleReports::VAT_RETURN);

        self::assertNull($this->line($rows, 'Charged by suppliers, as recorded')['amount']);
        self::assertNull($this->line($rows, 'Net payable or reclaimable')['amount']);
    }

    #[Test]
    public function a_credit_counts_once_it_is_approved_and_eligible(): void
    {
        $this->novembersDocuments();
        $this->vat('5', publish: false);
        $this->recovery('100');
        $month = ['period_from' => self::FROM, 'period_to' => self::TO];
        $counted = $this->carried(self::CREDITS, '10', $month);
        $asked = $this->propose(self::CREDITS, '7', $month);

        $rows = $this->report(RuleReports::VAT_RETURN);

        // 45 less 15 less 10. The one nobody approved is not on the return at all.
        self::assertSame('10.000', $this->line($rows, 'Adjustments counted')['amount']);
        self::assertSame('20.000', $this->line($rows, 'Net payable')['amount']);
        self::assertSame('Counted.', $this->line($rows, 'Credit '.$counted.', November 2026')['note']);
        self::assertStringNotContainsString('Credit '.$asked.',', (string) json_encode($rows));
    }

    // ── Sales tax ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function sales_tax_is_worked_out_for_each_place_that_charges_it(): void
    {
        [$north, $south] = $this->twoStates();
        $this->soldTo('Northshire', '1000.000');
        $this->soldTo('northshire ', '200.000');
        $this->soldTo('Southshire', '300.000');

        $rows = $this->report(RuleReports::SALES_TAX);

        self::assertSame([
            ['Northshire', '1200.000', '8', '96.000', (string) $north->id],
            ['Southshire', '300.000', '2.5', '7.500', (string) $south->id],
        ], array_map(static fn (array $row): array => [$row['place'], $row['base'], $row['rate'], $row['amount'], (string) $row['rule_version']], array_slice($rows, 0, 2)));
        self::assertSame('الشمال', $rows[0]['place_ar']);
        self::assertSame('103.500', $this->line($rows, 'Sales tax')['amount']);
    }

    /** Where a sale was made decides whose tax it is. Not knowing is not the same as nobody's. */
    #[Test]
    public function a_sale_nobody_can_place_leaves_the_total_open(): void
    {
        $this->twoStates();
        $this->soldTo('Northshire', '1000.000');
        $this->soldTo(null, '50.000');
        $this->soldTo('Eastshire', '70.000');
        $this->soldTo('Elsewhere', '80.000', 'QQ');

        $rows = $this->report(RuleReports::SALES_TAX);
        $unplaced = $this->line($rows, 'Customers with no state recorded');
        $uncovered = collect($rows)->firstWhere('place', 'Eastshire');

        self::assertSame([null, '50.000'], [$unplaced['amount'], $unplaced['base']]);
        self::assertSame([null, '70.000'], [$uncovered['amount'], $uncovered['base']]);
        self::assertStringContainsString('No approved rule says whether Eastshire', $uncovered['note']);
        self::assertSame('80.000', $this->line($rows, 'Customers in other countries')['base']);
        self::assertSame('80.000', $this->line($rows, 'All sales', 'Northshire')['amount']);
        self::assertNull($this->line($rows, 'Sales tax')['amount'], 'a total would leave two sales out without a word');
    }

    /** "Not applicable" is an answer with a rule behind it. "Not known" is the lack of one. */
    #[Test]
    public function where_sales_are_taxed_through_value_added_tax_it_does_not_apply(): void
    {
        $this->novembersDocuments();
        $rate = $this->vat('5');

        $answer = $this->answer(RuleReports::SALES_TAX);

        self::assertTrue($answer['meta']['available']);
        self::assertCount(1, $answer['data']['rows']);
        self::assertSame('Not applicable', $answer['data']['rows'][0]['line']);
        self::assertSame('لا ينطبق', $answer['data']['rows'][0]['line_ar']);
        self::assertStringContainsString('version '.$rate->id, $answer['data']['rows'][0]['note']);
        self::assertStringNotContainsString('Not applicable', $answer['data']['rows'][0]['note'], 'the line has said it');
        self::assertNull($answer['data']['rows'][0]['amount']);
    }

    // ── The tax on profit ─────────────────────────────────────────────────────────────

    #[Test]
    public function the_working_runs_from_the_profit_in_the_books_to_the_tax(): void
    {
        $this->aYearsBooks();
        $rate = $this->profitTax('10', publish: false);
        $fines = $this->adjustmentRule('fines', '100', RateBasis::ADDED_BACK, publish: false);
        $dividends = $this->adjustmentRule('dividends', '80', RateBasis::LEFT_OUT);
        $this->entityFormed('2026-01-01');
        $this->adjust('added_back', 'Traffic fines', 'corporate_income.fines', '500');
        $this->adjust('left_out', 'Dividend received', 'corporate_income.dividends', '1000');

        $rows = $this->report(RuleReports::CORPORATE_TAX, '2026-01-01', '2026-11-30');

        // 20,000 earned, 8,000 spent; 500 put back, four fifths of 1,000 left out.
        self::assertSame('12000.000', $this->line($rows, 'Net profit in the books')['amount']);
        $added = $this->line($rows, 'Traffic fines');
        self::assertSame(['500.000', '100', '500.000', (string) $fines->id], [$added['base'], $added['rate'], $added['amount'], (string) $added['rule_version']]);
        self::assertSame(self::BASIS, $added['note'], 'the basis somebody wrote, and nothing the columns say');
        $left = $this->line($rows, 'Dividend received');
        self::assertSame(['1000.000', '80', '-800.000', (string) $dividends->id], [$left['base'], $left['rate'], $left['amount'], (string) $left['rule_version']]);
        self::assertSame('11700.000', $this->line($rows, 'Profit before losses')['amount']);
        self::assertSame('0.000', $this->line($rows, 'Losses of earlier periods')['amount']);
        self::assertSame('11700.000', $this->line($rows, 'Taxable profit')['amount']);
        $tax = $this->line($rows, 'Tax on the taxable profit');
        self::assertSame(['10', '1170.000', (string) $rate->id], [$tax['rate'], $tax['amount'], (string) $tax['rule_version']]);
        self::assertSame('1170.000', $this->line($rows, 'Tax on profit after credits')['amount']);
    }

    /**
     * Two ways for an adjustment to be unknown: nobody named the rule it is made under, or a rule
     * makes it and nobody said what it applies to. Either leaves the tax open, and neither is
     * quietly dropped.
     */
    #[Test]
    public function an_adjustment_with_no_approved_rule_leaves_no_final_liability(): void
    {
        $this->aYearsBooks();
        $this->profitTax('10');
        $this->entityFormed('2026-01-01');
        $this->adjust('added_back', 'Something a clerk was told about', null, '500');

        $rows = $this->report(RuleReports::CORPORATE_TAX, '2026-01-01', '2026-11-30');
        $unknown = $this->line($rows, 'Something a clerk was told about');

        self::assertNull($unknown['amount']);
        self::assertSame('500.000', $unknown['base'], 'what somebody recorded is still on the page');
        self::assertStringContainsString('No approved rule is named', $unknown['note']);
        self::assertStringContainsString('لم تُحدَّد قاعدة معتمدة', $unknown['note_ar']);

        foreach (['Profit before losses', 'Losses of earlier periods', 'Taxable profit', 'Tax on the taxable profit', 'Tax on profit after credits'] as $line) {
            self::assertNull($this->line($rows, $line)['amount'], $line);
        }

        self::assertStringContainsString('no final liability', $this->line($rows, 'Tax on profit after credits')['note']);
    }

    #[Test]
    public function an_approved_adjustment_nobody_answered_is_open_and_nought_answers_it(): void
    {
        $this->aYearsBooks();
        $this->profitTax('10', publish: false);
        $this->adjustmentRule('fines', '100', RateBasis::ADDED_BACK);
        $this->entityFormed('2026-01-01');

        $open = $this->report(RuleReports::CORPORATE_TAX, '2026-01-01', '2026-11-30');
        $asked = collect($open)->first(static fn (array $row): bool => str_contains((string) $row['note'], 'nobody has recorded what it applies to'));
        self::assertNotNull($asked);
        self::assertNull($this->line($open, 'Tax on profit after credits')['amount']);

        $this->adjust('added_back', 'Fines', 'corporate_income.fines', '0');

        self::assertSame('1200.000', $this->line($this->report(RuleReports::CORPORATE_TAX, '2026-01-01', '2026-11-30'), 'Tax on profit after credits')['amount']);
    }

    /**
     * Whoever records an amount is told that the rule itself settles nothing yet: an amount under it
     * would still leave the tax open, and they would not know why.
     */
    #[Test]
    public function a_rule_that_turns_on_an_unrecorded_fact_says_so_where_an_amount_is_recorded(): void
    {
        $this->profitTax('10', publish: false);
        $this->approvedRule(
            $this->jurisdiction, RuleOutcome::RATE,
            ['rate' => '100', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => RateBasis::ADDED_BACK],
            key: 'corporate_income.entertaining', packCode: 'FIX.profit', topic: 'corporate_tax',
            expression: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 5]],
            inputs: ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]],
        );
        $rules = $this->actingAs($this->owner)
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments?company_id='.$this->company->id.'&from=2026-01-01&to=2026-11-30')
            ->assertOk()->json('data.rules.added_back');

        self::assertSame(['corporate_income.entertaining'], array_column($rules, 'key'));
        self::assertStringContainsString('nobody has recorded', $rules[0]['why']);
        self::assertStringContainsString('لم يسجّله أحد', $rules[0]['why_ar']);
    }

    /** What an earlier year left behind is known from its recorded result, and not otherwise. */
    #[Test]
    public function an_earlier_loss_is_set_against_the_profit_under_the_approved_relief(): void
    {
        $this->aYearsBooks();
        $this->reliefFrom2025('50');
        $this->profitTax('10');

        $unknown = $this->report(RuleReports::CORPORATE_TAX, '2026-01-01', '2026-11-30');
        self::assertNull($this->line($unknown, 'Losses of earlier periods')['amount']);
        self::assertStringContainsString('No result of an earlier period is recorded', $this->line($unknown, 'Losses of earlier periods')['note']);
        self::assertNull($this->line($unknown, 'Tax on profit after credits')['amount']);

        $this->carried(self::RESULTS, '-9000');
        $rows = $this->report(RuleReports::CORPORATE_TAX, '2026-01-01', '2026-11-30');

        // Half of a 12,000 profit is the most the rule lets a 9,000 loss absorb.
        self::assertSame(['9000.000', '-6000.000'], [$this->line($rows, 'Losses of earlier periods')['base'], $this->line($rows, 'Losses of earlier periods')['amount']]);
        self::assertSame('6000.000', $this->line($rows, 'Taxable profit')['amount']);
        self::assertSame('600.000', $this->line($rows, 'Tax on profit after credits')['amount']);
    }

    /** Nobody may write down an adjustment that a reader could not check. */
    #[Test]
    public function an_adjustment_is_refused_where_it_could_not_be_checked(): void
    {
        $this->profitTax('10', publish: false);
        $this->adjustmentRule('dividends', '80', RateBasis::LEFT_OUT);
        $good = [
            'company_id' => $this->company->id, 'period_from' => '2026-01-01', 'period_to' => '2026-11-30',
            'direction' => 'left_out', 'name' => 'Dividend', 'rule_key' => 'corporate_income.dividends', 'amount' => '1.5',
            'basis' => self::BASIS,
        ];
        $send = fn (array $with, ?User $as = null) => $this->actingAs($as ?? $this->owner)
            ->postJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments', [...$good, ...$with]);

        self::assertSame(['not_these_books'], $send(['company_id' => $this->other->id])->assertUnprocessable()->json('problems'));
        self::assertSame(['more_decimals_than_the_currency_has'], $send(['amount' => '1.2345'])->assertUnprocessable()->json('problems'));
        // The rule is a real one, for the other direction.
        self::assertSame(['not_an_approved_rule_for_this'], $send(['direction' => 'added_back'])->assertUnprocessable()->json('problems'));
        self::assertSame(['not_an_approved_rule_for_this'], $send(['rule_key' => 'corporate_income.standard'])->assertUnprocessable()->json('problems'));
        $send(['amount' => '-1'])->assertUnprocessable();
        $send(['basis' => 'short'])->assertUnprocessable();
        $send([], $this->staff('reader'))->assertForbidden();
        $send([], $this->staff('proposer'))->assertCreated()->assertJsonMissingPath('data.amount');
    }

    #[Test]
    public function an_adjustment_taken_out_is_kept_with_who_took_it_out(): void
    {
        $this->aYearsBooks();
        $this->profitTax('10', publish: false);
        $this->adjustmentRule('dividends', '100', RateBasis::LEFT_OUT);
        $this->entityFormed('2026-01-01');
        $id = $this->adjust('left_out', 'Dividend', 'corporate_income.dividends', '2000');
        $again = $this->adjust('left_out', 'Dividend, once more', 'corporate_income.dividends', '0');
        self::assertSame('1000.000', $this->line($this->report(RuleReports::CORPORATE_TAX, '2026-01-01', '2026-11-30'), 'Tax on profit after credits')['amount']);

        $listed = $this->actingAs($this->owner)
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments?company_id='.$this->company->id.'&from=2026-01-01&to=2026-11-30')
            ->assertOk()->json('data');
        self::assertSame([$id, $again], array_column($listed['adjustments'], 'id'));
        self::assertSame('2000.000', $listed['adjustments'][0]['amount']);
        self::assertSame(['corporate_income.dividends'], array_column($listed['rules']['left_out'], 'key'));
        self::assertSame([null, null], [$listed['rules']['left_out'][0]['why'], $listed['rules']['left_out'][0]['why_ar']]);
        self::assertSame(['from' => '2026-01-01', 'to' => '2026-11-30', 'name' => 'January to November 2026', 'name_ar' => 'يناير إلى نوفمبر 2026'], $listed['period']);
        self::assertSame([], $listed['elsewhere']);

        // Under one of its quarters there is nothing, and the reader is told where the two are.
        $quarter = $this->actingAs($this->owner)
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments?company_id='.$this->company->id.'&from=2026-01-01&to=2026-03-31')
            ->assertOk()->json('data');
        self::assertSame([], $quarter['adjustments']);
        self::assertSame([['2026-01-01', '2026-11-30', 'January to November 2026', 2]], array_map(static fn (array $other): array => [$other['from'], $other['to'], $other['name'], $other['count']], $quarter['elsewhere']));

        $this->actingAs($this->owner)->deleteJson('/api/v1/legal/tax-adjustments/'.$id, ['reason' => 'Counted twice by the fixture.'])->assertNoContent();
        $this->actingAs($this->owner)->deleteJson('/api/v1/legal/tax-adjustments/'.$id, ['reason' => 'Counted twice by the fixture.'])->assertConflict();

        self::assertSame('1200.000', $this->line($this->report(RuleReports::CORPORATE_TAX, '2026-01-01', '2026-11-30'), 'Tax on profit after credits')['amount']);
        $row = LegalTaxAdjustment::query()->findOrFail($id);
        self::assertSame([(int) $this->owner->id, 'Counted twice by the fixture.'], [(int) $row->removed_by, $row->removal_reason]);
        self::assertSame(1, AuditLog::query()->where('action', 'legal.tax_adjustment_removed')->where('company_id', $this->company->id)->count());
    }

    #[Test]
    public function another_business_reaches_none_of_it(): void
    {
        $this->profitTax('10');
        $id = $this->adjust('added_back', 'Fines', null, '10');
        $stranger = $this->userWith([
            Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX,
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_PREPARE_CALCULATIONS, Permissions::LEGAL_MANAGE_OBLIGATIONS,
        ], [(int) $this->other->id]);
        $url = '/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments';

        $this->actingAs($stranger)->getJson($url.'?company_id='.$this->company->id.'&from=2026-01-01&to=2026-11-30')->assertNotFound();
        $this->actingAs($stranger)->deleteJson('/api/v1/legal/tax-adjustments/'.$id, ['reason' => 'Not theirs to take out.'])->assertNotFound();
        $answer = $this->actingAs($stranger)->getJson($this->url(RuleReports::VAT_RETURN))->assertOk();
        self::assertStringNotContainsString($this->entity->name, (string) $answer->getContent());
        self::assertStringNotContainsString($this->company->displayName(), (string) json_encode($answer->json('data')));
    }

    // ── Whose figures they are ────────────────────────────────────────────────────────

    /** A company nobody placed under an entity is told apart from the one beside it, and never added. */
    #[Test]
    public function each_company_is_worked_out_by_itself(): void
    {
        $this->novembersDocuments();
        $this->vat('5', publish: false);
        $this->recovery('100');
        $this->openBook($this->other);
        $this->booksRead($this->other, '2026-12-09 22:00:00');
        $this->document($this->other, '2026-11-05', '4000.00', '200.00');

        $rows = $this->actingAs($this->owner)->getJson($this->acrossCompanies($this->url(RuleReports::VAT_RETURN)))->assertOk()->json('data.rows');
        $byCompany = collect($rows)->groupBy('company');

        self::assertCount(2, $byCompany);
        self::assertSame('30.000', $this->line($byCompany[$this->company->displayName()]->all(), 'Net payable')['amount']);

        $theirs = $byCompany[$this->other->displayName()];
        self::assertCount(1, $theirs, 'it has no entity, so it has one line saying that');
        self::assertStringContainsString('not linked to a legal entity', $theirs[0]['note']);
        self::assertNull($theirs[0]['amount']);
    }

    #[Test]
    public function a_reader_needs_the_grant_for_modelled_tax_as_well_as_recorded(): void
    {
        $this->vat('5');
        $recordedOnly = $this->userWith([Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]);
        $both = $this->userWith([Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]);

        $this->actingAs($recordedOnly)->getJson($this->url(RuleReports::VAT_RETURN))->assertNotFound();
        $this->actingAs($both)->getJson($this->url(RuleReports::VAT_RETURN))->assertOk();
        // The profit itself costs what the profit and loss costs.
        $this->actingAs($both)->getJson($this->url(RuleReports::CORPORATE_TAX))->assertNotFound();
    }

    // ── The file ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_file_says_whose_it_is_and_which_rules_made_it(): void
    {
        Storage::fake((string) config('premier.exports.disk'));
        $this->novembersDocuments();
        $this->vat('5', publish: false);
        $this->recovery('100');

        $csv = $this->written(RuleReports::VAT_RETURN, 'csv');

        self::assertStringContainsString('30.000', $csv);
        self::assertStringContainsString($this->entity->name, $csv);
        self::assertStringContainsString('FIX.vat 2026.01', $csv);
        self::assertStringContainsString('submitted to nobody', $csv);
    }

    /**
     * The same return as a spreadsheet, as a table and as the two shapes a program reads, each
     * opened again and set beside the screen.
     */
    #[Test]
    #[DataProvider('returnsWithFigures')]
    public function in_every_format_the_file_opens_as_the_figures_on_the_screen(string $report, string $from, string $total): void
    {
        Storage::fake((string) config('premier.exports.disk'));
        Http::fake();
        $this->figuresFor($report);
        $shown = array_map(
            static fn (array $row): array => [$row['line'], (string) $row['base'], (string) $row['rate'], (string) $row['amount'], (string) $row['rule_version']],
            $this->report($report, $from),
        );
        self::assertContains($total, array_column($shown, 3));

        foreach (['csv', 'xlsx', 'xml', 'json'] as $format) {
            $opened = $this->opened($format, $this->written($report, $format, from: $from));

            self::assertSame($shown, $opened, $format);
            $export = ReportExport::query()->latest('id')->firstOrFail();
            self::assertSame(ReportCatalogue::get($report)->artifactClass, $export->artifact_class, $format);
            self::assertSame(in_array($format, ['xml', 'json'], true) ? 'matches' : null, $export->validation['result'] ?? null, $format);
        }

        $this->nothingWasFiled();
    }

    #[Test]
    #[DataProvider('returnsWithFigures')]
    public function the_workpaper_of_each_return_holds_the_same_figures_with_the_steps_to_them(string $report, string $from, string $total): void
    {
        Storage::fake((string) config('premier.exports.disk'));
        Http::fake();
        $this->figuresFor($report);

        $working = (int) $this->actingAs($this->owner)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-workings', [
            'kind' => $report, 'company_id' => (int) $this->company->id, 'from' => $from, 'to' => self::TO,
        ])->assertCreated()->json('data.id');
        $made = $this->actingAs($this->owner)->postJson("/api/v1/legal/tax-workings/{$working}/workpaper")->assertCreated()->json('data');

        self::assertSame(ArtifactClass::WORKPAPER, $made['artifact_class']);
        self::assertContains($total, $this->assertOpensAsItWasKept($this->filesOf($made['id']), $working));
        $this->nothingWasFiled();
    }

    /** The tax on profit gives the profit away, so its file is refused with the profit's own grant. */
    #[Test]
    public function the_workpaper_of_the_tax_on_profit_costs_what_the_profit_costs(): void
    {
        Storage::fake((string) config('premier.exports.disk'));
        $this->figuresFor(RuleReports::CORPORATE_TAX);
        $tax = [
            Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_PREPARE_CALCULATIONS, Permissions::TAX_EXPORT, Permissions::LEGAL_MANAGE_OBLIGATIONS,
            Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
        ];
        $reader = $this->userWith([...$tax, Permissions::FINANCE_VIEW_PROFIT], [(int) $this->company->id]);
        $without = $this->userWith($tax, [(int) $this->company->id]);
        $working = (int) $this->actingAs($reader)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-workings', [
            'kind' => RuleReports::CORPORATE_TAX, 'company_id' => (int) $this->company->id, 'from' => '2026-01-01', 'to' => self::TO,
        ])->assertCreated()->json('data.id');

        $this->actingAs($without)->postJson("/api/v1/legal/tax-workings/{$working}/workpaper")->assertForbidden();
        $url = (string) $this->actingAs($reader)->postJson("/api/v1/legal/tax-workings/{$working}/workpaper")->assertCreated()->json('data.download_url');
        $this->actingAs($reader)->get($url)->assertOk();

        $reader->permissionOverrides()->detach(DB::table('permissions')->where('key', Permissions::FINANCE_VIEW_PROFIT)->value('id'));
        $this->actingAs($reader->fresh())->get($url)->assertForbidden()->assertJsonPath('error', 'not_permitted');
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function returnsWithFigures(): iterable
    {
        yield 'value added tax' => [RuleReports::VAT_RETURN, self::FROM, '30.000'];
        yield 'sales tax' => [RuleReports::SALES_TAX, self::FROM, '103.500'];
        yield 'tax on profit' => [RuleReports::CORPORATE_TAX, '2026-01-01', '1170.000'];
    }

    /** What stopped the report is in the file, because the file is what somebody will be shown. */
    #[Test]
    #[DataProvider('languages')]
    public function a_file_with_nothing_in_it_says_why(string $locale, string $because): void
    {
        Storage::fake((string) config('premier.exports.disk'));
        $this->novembersDocuments();

        self::assertStringContainsString($because, $this->written(RuleReports::VAT_RETURN, 'csv', $locale));
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function languages(): iterable
    {
        yield 'English' => ['en', 'No approved rule states a value added tax rate'];
        yield 'Arabic' => ['ar', 'لا توجد قاعدة معتمدة تنصّ على نسبة لضريبة القيمة المضافة'];
    }

    /**
     * Neither the worker nor the scheduler has a request behind it, and each has to know whose
     * books these are all the same. Both start here with nothing resolved, as they do in life.
     */
    #[Test]
    public function a_file_nobody_is_waiting_for_is_the_same_file(): void
    {
        Storage::fake((string) config('premier.exports.disk'));
        $this->novembersDocuments();
        $this->vat('5', publish: false);
        $this->recovery('100');
        $now = $this->written(RuleReports::VAT_RETURN, 'csv');

        Queue::fake();
        config()->set('premier.exports.inline_wait_seconds', 0);
        $queued = (int) $this->actingAs($this->owner)->postJson('/api/v1/exports', [
            'report' => RuleReports::VAT_RETURN, 'format' => 'csv', 'from' => self::FROM, 'to' => self::TO, 'mode' => 'async',
            'companies' => [(int) $this->company->id],
        ])->assertStatus(202)->json('data.id');
        $this->forgetWhoAsked();
        app()->call([new RunReportExport($queued), 'handle']);

        self::assertSame(self::figuresIn($now), self::figuresIn($this->contentsOf($queued)));

        ReportSchedule::query()->create([
            'user_id' => $this->owner->id, 'name' => 'Monthly return', 'definition' => [
                'report' => RuleReports::VAT_RETURN, 'range' => 'custom', 'start' => self::FROM, 'end' => self::TO,
            ], 'definition_version' => 1, 'format' => 'csv', 'cadence' => ReportSchedule::DAILY, 'hour' => 0, 'enabled' => true,
        ]);
        $this->forgetWhoAsked();
        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $delivered = ReportSchedule::query()->sole();
        self::assertSame('delivered', $delivered->last_status, (string) $delivered->last_reason);
        self::assertSame(self::figuresIn($now), self::figuresIn($this->contentsOf((int) $delivered->last_export_id)));
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    private function place(string $code, string $level, string $name, string $nameAr, ?int $under = null): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => $level, 'country_code' => 'ZZ', 'parent_id' => $under,
            'name' => $name, 'name_ar' => $nameAr, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /** Sold 1,000 and took 100 back; bought 300. Tax at five in every hundred throughout. */
    private function novembersDocuments(): void
    {
        $this->document($this->company, '2026-11-05', '1000.000', '50.000');
        $this->document($this->company, '2026-11-20', '100.000', '5.000', 'out_refund');
        $this->document($this->company, '2026-11-12', '300.000', '15.000', 'in_invoice');
        $this->document($this->company, '2026-10-05', '7000.000', '350.000');
    }

    private function aYearsBooks(): void
    {
        $this->document($this->company, '2026-03-05', '20000.000');
        $this->document($this->company, '2026-04-12', '5000.000', type: 'in_invoice');
        $this->journalEntry($this->company, '2026-04-30', [['5000', '3000', '0'], ['1200', '0', '3000']]);
    }

    private function vat(string $rate, bool $publish = true)
    {
        return $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::VAT], key: 'vat.standard', packCode: 'FIX.vat', publish: $publish);
    }

    private function recovery(string $share)
    {
        return $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, [
            'rate' => $share, 'unit' => 'percent', 'tax' => TaxType::VAT, 'basis' => RateBasis::INPUT_TAX,
        ], key: 'vat.recovery', packCode: 'FIX.vat');
    }

    private function profitTax(string $rate, bool $publish = true)
    {
        return $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME], key: 'corporate_income.standard', packCode: 'FIX.profit', topic: 'corporate_tax', publish: $publish);
    }

    private function adjustmentRule(string $about, string $share, string $basis, bool $publish = true)
    {
        return $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, [
            'rate' => $share, 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => $basis,
        ], key: 'corporate_income.'.$about, packCode: 'FIX.profit', topic: 'corporate_tax', publish: $publish);
    }

    /** In force over the year the loss was made in too, or nothing would say how long it lasts. */
    private function reliefFrom2025(string $cap): void
    {
        [$pack] = app(CountryPackRegistry::class)->createPack([
            'jurisdiction_id' => $this->jurisdiction->id, 'topic' => 'corporate_tax', 'code' => 'FIX.profit',
            'title' => 'Fixture pack', 'title_ar' => 'حزمة اختبارية',
        ], $this->ruleCurator());
        app(CountryPackRegistry::class)->recordVersion($pack, ['version_label' => '2026.01', 'effective_from' => '2025-01-01'], $this->ruleCurator());

        $this->approvedRule($this->jurisdiction, RuleOutcome::LOSS_RELIEF, [
            'tax' => TaxType::CORPORATE_INCOME, 'carry_forward' => 'indefinite', 'cap' => $cap, 'unit' => 'percent',
        ], key: 'corporate_income.losses', packCode: 'FIX.profit', topic: 'corporate_tax', effectiveFrom: '2025-01-01', publish: false);
    }

    private function versionOf(string $key)
    {
        return LegalRuleVersion::query()->whereHas('rule', static fn ($rule) => $rule->where('key', $key))->latest('id')->firstOrFail();
    }

    /** @return array{0: object, 1: object} */
    private function twoStates(): array
    {
        $rule = fn (Jurisdiction $place, string $rate, string $pack) => $this->approvedRule(
            $place, RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::SALES],
            key: 'sales_tax.standard', packCode: $pack, topic: 'sales_tax',
        );

        return [
            $rule($this->place('ZZ-N', 'state', 'Northshire', 'الشمال', (int) $this->jurisdiction->id), '8', 'FIX.north'),
            $rule($this->place('ZZ-S', 'state', 'Southshire', 'الجنوب', (int) $this->jurisdiction->id), '2.5', 'FIX.south'),
        ];
    }

    private function soldTo(?string $state, string $amount, string $country = 'ZZ'): Invoice
    {
        static $partner = 70000;

        $customer = Partner::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => ++$partner,
            'name' => 'Fixture customer '.$partner, 'country_code' => $country, 'state_name' => $state, 'synced_at' => now(),
        ]);

        $invoice = $this->document($this->company, '2026-11-08', $amount);
        $invoice->forceFill(['partner_id' => $customer->id, 'partner_odoo_id' => $customer->odoo_id])->save();

        return $invoice;
    }

    private function entityFormed(string $on): void
    {
        LegalEntity::query()->withoutGlobalScopes()->whereKey($this->entity->id)->update(['formation_date' => $on]);
    }

    private function adjust(string $direction, string $name, ?string $rule, ?string $amount, string $from = '2026-01-01', string $to = '2026-11-30'): int
    {
        return (int) $this->actingAs($this->owner)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments', [
            'company_id' => $this->company->id, 'period_from' => $from, 'period_to' => $to,
            'direction' => $direction, 'name' => $name, 'rule_key' => $rule, 'amount' => $amount,
            'basis' => self::BASIS,
        ])->assertCreated()->json('data.id');
    }

    private function url(string $report, string $from = self::FROM, string $to = self::TO): string
    {
        return '/api/v1/reports/'.$report.'?range=custom&start='.$from.'&end='.$to.'&per_page=100';
    }

    /** @return array<string, mixed> */
    private function answer(string $report, string $from = self::FROM, string $to = self::TO): array
    {
        return $this->actingAs($this->owner)->getJson($this->url($report, $from, $to).'&companies='.$this->company->id)->assertOk()->json();
    }

    /** @return list<array<string, mixed>> */
    private function report(string $report, string $from = self::FROM, string $to = self::TO): array
    {
        return $this->answer($report, $from, $to)['data']['rows'];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function line(array $rows, string $label, ?string $place = null): array
    {
        $found = array_values(array_filter($rows, static fn (array $row): bool => $row['line'] === $label && ($place === null || $row['place'] === $place)));
        self::assertCount(1, $found, $label.' in '.implode(' | ', array_column($rows, 'line')));

        return $found[0];
    }

    /** Sales, rules and adjustments enough for a return with a figure on every line. */
    private function figuresFor(string $report): void
    {
        if ($report === RuleReports::VAT_RETURN) {
            $this->novembersDocuments();
            $this->vat('5', publish: false);
            $this->recovery('100');
        } elseif ($report === RuleReports::SALES_TAX) {
            $this->twoStates();
            $this->soldTo('Northshire', '1200.000');
            $this->soldTo('Southshire', '300.000');
        } else {
            $this->aYearsBooks();
            $this->profitTax('10', publish: false);
            $this->adjustmentRule('fines', '100', RateBasis::ADDED_BACK, publish: false);
            $this->adjustmentRule('dividends', '80', RateBasis::LEFT_OUT);
            $this->entityFormed('2026-01-01');
            $this->adjust('added_back', 'Traffic fines', 'corporate_income.fines', '500');
            $this->adjust('left_out', 'Dividend received', 'corporate_income.dividends', '1000');
        }
    }

    /**
     * The rows of a file by the same five columns, whichever format it is in.
     *
     * @return list<list<string>>
     */
    private function opened(string $format, string $bytes): array
    {
        $five = static fn (array $row, array $names): array => array_map(static fn (string $name): string => (string) ($row[$name] ?? ''), $names);
        $ids = ['line', 'base', 'rate', 'amount', 'rule_version'];
        $labels = array_column(array_map(
            static fn ($column): array => ['id' => $column->id, 'label' => $column->label], ReportCatalogue::get(RuleReports::VAT_RETURN)->columns,
        ), 'label', 'id');
        $headings = array_map(static fn (string $id): string => $labels[$id], $ids);

        if ($format === 'json') {
            return array_map(static fn (array $row): array => $five($row, $ids), json_decode($bytes, true, flags: JSON_THROW_ON_ERROR)['rows']);
        }

        if ($format === 'xml') {
            $rows = [];

            foreach (simplexml_load_string($bytes)->rows->row as $row) {
                $rows[] = $five(array_map(strval(...), iterator_to_array($row->children(), true)), $ids);
            }

            return $rows;
        }

        if ($format === 'csv') {
            return array_map(static fn (array $row): array => $five($row, $headings), self::rowsOf(['it' => $bytes], 'it'));
        }

        $path = Storage::disk((string) config('premier.exports.disk'))->path('opened.xlsx');
        file_put_contents($path, $bytes);
        $reader = new XlsxReader;
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(strval(...), $row->toArray());
            }
        }

        $reader->close();
        $start = array_key_first(array_filter($rows, static fn (array $row): bool => array_diff($headings, $row) === []));
        $names = $rows[$start];

        return array_map(
            static fn (array $row): array => $five(array_combine($names, array_pad($row, count($names), '')), $headings), array_slice($rows, $start + 1),
        );
    }

    private function nothingWasFiled(): void
    {
        Http::assertNothingSent();
        self::assertSame([0, 0], [DB::table('legal_filings')->count(), DB::table('legal_filing_submissions')->count()]);
        self::assertFalse(ReportExport::query()->where('artifact_class', ArtifactClass::ACCEPTED_SUBMISSION)->exists());
    }

    private function written(string $report, string $format, string $locale = 'en', string $from = self::FROM): string
    {
        $made = $this->actingAs($this->owner)->postJson('/api/v1/exports?locale='.$locale, [
            'report' => $report, 'format' => $format, 'from' => $from, 'to' => self::TO, 'mode' => 'sync',
            'companies' => [(int) $this->company->id],
        ])->assertSuccessful()->json('data.id');

        return $this->contentsOf((int) $made);
    }

    private function contentsOf(int $id): string
    {
        $export = ReportExport::query()->findOrFail($id);
        self::assertSame(ReportExport::COMPLETED, $export->status, (string) $export->error);

        return (string) Storage::disk((string) config('premier.exports.disk'))->get((string) $export->file_path);
    }

    /** The table alone, without when it was made and what it was called. */
    private static function figuresIn(string $csv): array
    {
        $rows = array_filter(explode("\n", $csv), static fn (string $row): bool => str_starts_with(ltrim($row, '"'), 'First Company'));
        self::assertGreaterThan(8, count($rows));

        return array_values($rows);
    }

    private function forgetWhoAsked(): void
    {
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();
        app()->instance('request', Request::create('/'));
    }
}

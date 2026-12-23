<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\OtherTaxPosition;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use App\Models\SyncCheckpoint;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\NothingSoldBefore;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * §10's other tax types — withholding, payroll and customs.
 *
 * Most of these tests assert that the platform **declines** to answer, which is the requirement
 * rather than a shortfall. The mirror holds invoices, lines, taxes, partners, purchase orders and
 * movements; it holds no employees, no payroll runs, no customs values and no tariff codes. A
 * payroll figure derived from a wage expense account would be an accounting entry read as a
 * payroll fact, and a customs figure derived from an inventory movement would be a number
 * invented and then labelled tax.
 *
 * The one thing that must never pass here is a plausible figure.
 */
final class OtherTaxPositionTest extends TestCase
{
    use BuildsASale, RefreshDatabase, SupersedesAnApprovedRule;

    private const FROM = '2026-01-01';

    private const TO = '2026-03-31';

    private int $companyId;

    private int $connectionId;

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;
        $this->connectionId = (int) $connection->id;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    // ── What cannot be measured says so, by name ──────────────────────────────────────

    #[Test]
    public function payroll_customs_and_corporate_income_are_unavailable_because_no_base_is_mirrored(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $taxes = $this->other($entity)['taxes'];

        foreach ([TaxType::PAYROLL, TaxType::CUSTOMS, TaxType::CORPORATE_INCOME] as $tax) {
            self::assertSame(Metric::UNAVAILABLE, $taxes[$tax]['base']->state, $tax);
            self::assertSame(Unavailable::BASE_NOT_MIRRORED, $taxes[$tax]['base']->reason, $tax);
            self::assertSame(Metric::UNAVAILABLE, $taxes[$tax]['estimated']->state, $tax);
            self::assertSame(Unavailable::BASE_NOT_MIRRORED, $taxes[$tax]['estimated']->reason, $tax);
        }
    }

    /**
     * The distinction this whole reason exists for. `DATA_NOT_AVAILABLE` sends a reader looking
     * for a sync problem; `BASE_NOT_MIRRORED` tells them no period will ever produce this figure
     * and the remedy is not in this platform's hands.
     */
    #[Test]
    public function an_unmeasurable_tax_says_what_is_missing_rather_than_blaming_a_sync(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $taxes = $this->other($entity)['taxes'];
        $payroll = $taxes[TaxType::PAYROLL]['base'];

        self::assertStringContainsString('no employee or payroll records', (string) $payroll->detail);
        self::assertStringContainsString('accounting entry', (string) $payroll->detail);

        // The books do hold a profit, which is why this one has to say it is the wrong profit.
        $income = $taxes[TaxType::CORPORATE_INCOME]['base'];

        self::assertStringContainsString('taxable profit', (string) $income->detail);
        self::assertStringContainsString('would be a different figure', (string) $income->detail);
        self::assertStringContainsString('الربح المحاسبي', (string) $income->detailAr);
    }

    /**
     * A rate nobody can apply is still a rate somebody approved, and hiding it would leave the
     * owner believing his pack says nothing about payroll.
     */
    #[Test]
    public function a_rule_for_an_unmeasurable_tax_is_still_reported(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $version = $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['unit' => 'percent', 'rate' => '5', 'tax' => TaxType::PAYROLL],
            key: 'payroll.contribution',
        );

        $payroll = $this->other($entity)['taxes'][TaxType::PAYROLL];

        self::assertCount(1, $payroll['rules_in_force']);
        self::assertSame((int) $version->id, $payroll['rules_in_force'][0]['rule_version_id']);
        self::assertSame('5', $payroll['rules_in_force'][0]['rate']);

        // And still no figure. A rule in force is not a base.
        self::assertSame(Unavailable::BASE_NOT_MIRRORED, $payroll['estimated']->reason);
    }

    // ── Withholding, which can be answered in part ────────────────────────────────────

    #[Test]
    public function the_withholding_base_is_what_was_payable_to_a_foreign_supplier(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'IN');
        $local = $this->aCustomer($this->connectionId, $this->companyId, country: 'AE');

        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '1000.000', on: ['customer' => $foreign]);
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '400.000', on: ['customer' => $local]);

        $base = $this->other($entity)['taxes'][TaxType::WITHHOLDING]['base'];

        self::assertSame('1000.000', $base->money()?->toResponseString());
    }

    /**
     * Never `ok`. Country is a proxy for tax residence, not the legal test: a supplier
     * incorporated abroad with a permanent establishment in this jurisdiction is a resident, and
     * nothing in this mirror can see that. A figure returned `ok` would be read as a
     * determination.
     */
    #[Test]
    public function the_withholding_base_is_an_estimate_and_says_which_proxy_it_used(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'IN');
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '1000.000', on: ['customer' => $foreign]);

        $base = $this->other($entity)['taxes'][TaxType::WITHHOLDING]['base'];

        self::assertSame(Metric::ESTIMATED, $base->state);
        self::assertStringContainsString('proxy for tax residence', (string) $base->basis);
        self::assertStringContainsString('permanent establishment', (string) $base->basis);
    }

    /**
     * The honest half of the answer. Assuming resident understates the base and assuming
     * non-resident overstates it, so an unknown country is excluded — and a base over four of
     * six suppliers that does not say so is a base that will be read as covering all six.
     */
    #[Test]
    public function a_supplier_with_no_recorded_country_is_excluded_and_counted(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'IN');
        $unknown = $this->aCustomer($this->connectionId, $this->companyId, country: null);

        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '1000.000', on: ['customer' => $foreign]);
        // Two on one day from one supplier, which is one row of a grouped query and two documents.
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '750.000', on: ['customer' => $unknown]);
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '50.000', on: ['customer' => $unknown]);

        $withholding = $this->other($entity)['taxes'][TaxType::WITHHOLDING];

        self::assertSame('1000.000', $withholding['base']->money()?->toResponseString());

        $excluded = $withholding['excluded_for_unknown_residence'];
        self::assertNotNull($excluded);
        self::assertSame(2, $excluded['documents']);
        self::assertSame('800.000', $excluded['amount']->decimal());
        self::assertStringContainsString('cannot say whether they are resident', $excluded['reason']);
    }

    /** The count stands while the amount cannot, and the amount says which rate it is missing. */
    #[Test]
    public function suppliers_left_out_in_a_currency_with_no_rate_are_still_counted(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $unknown = $this->aCustomer($this->connectionId, $this->companyId, country: null);
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '750.000', on: ['customer' => $unknown]);
        DB::table('invoices')->update(['company_currency_code' => 'XAF']);

        $excluded = $this->other($entity)['taxes'][TaxType::WITHHOLDING]['excluded_for_unknown_residence'];

        self::assertSame(1, $excluded['documents']);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $excluded['amount']->reason);
        self::assertStringContainsString('XAF', (string) $excluded['amount']->detail);
        self::assertStringContainsString('XAF', (string) $excluded['amount']->detailAr);
    }

    /**
     * 1,000 billed and 400 credited is 600 payable. Added as two amounts it would be 1,400, and the
     * tax on it more than twice what the law asks for.
     */
    #[Test]
    public function a_suppliers_credit_note_takes_away_what_it_credited(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->withholdingRate('10');

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'IN');
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '1000.000', on: ['customer' => $foreign]);
        $this->aSale($this->connectionId, $this->companyId, 'in_refund', '400.000', sign: -1, on: ['customer' => $foreign]);

        $withholding = $this->other($entity)['taxes'][TaxType::WITHHOLDING];

        self::assertSame('600.000', $withholding['base']->decimal());
        self::assertSame('60.000', $withholding['estimated']->decimal());
    }

    /**
     * A bill in dollars, in the books of a company that keeps dinars. What Odoo posted it at is the
     * figure; its face value under the company's own currency code would be over three times that.
     */
    #[Test]
    public function a_bill_in_another_currency_counts_at_what_the_books_hold_it_at(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'US');
        $this->aSale(
            $this->connectionId,
            $this->companyId,
            'in_invoice',
            '1000.000',
            currency: 'USD',
            on: ['customer' => $foreign],
            companyBase: '307.500',
        );

        $base = $this->other($entity)['taxes'][TaxType::WITHHOLDING]['base'];

        self::assertSame('307.500', $base->money()?->toResponseString());
        self::assertSame('KWD', $base->money()?->currency);
    }

    /** No company, so no books: nought would say they were read and held nothing. */
    #[Test]
    public function with_no_verified_company_there_is_no_base_rather_than_a_base_of_nought(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'proposed');
        $this->withholdingRate('10');

        $withholding = $this->other($entity)['taxes'][TaxType::WITHHOLDING];

        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $withholding['base']->reason);
        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $withholding['estimated']->reason);
    }

    #[Test]
    public function a_sale_to_a_customer_is_not_a_payment_to_a_supplier(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'IN');

        // A customer invoice, not a supplier one. Withholding is deducted from what this business
        // PAYS; counting what it was paid would invert the whole figure.
        $this->aSale($this->connectionId, $this->companyId, 'out_invoice', '5000.000', on: ['customer' => $foreign]);

        $base = $this->other($entity)['taxes'][TaxType::WITHHOLDING]['base'];

        self::assertSame('0.000', $base->money()?->toResponseString());
    }

    #[Test]
    public function the_withholding_estimate_is_the_approved_rate_on_that_base(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['unit' => 'percent', 'rate' => '10', 'tax' => TaxType::WITHHOLDING],
            key: 'withholding.services',
        );

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'IN');
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '1000.000', on: ['customer' => $foreign]);

        $estimated = $this->other($entity)['taxes'][TaxType::WITHHOLDING]['estimated'];

        self::assertSame(Metric::ESTIMATED, $estimated->state);
        self::assertSame('100.000', $estimated->money()?->toResponseString());
    }

    #[Test]
    public function no_approved_rate_means_no_estimate_and_not_a_guess(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'IN');
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '1000.000', on: ['customer' => $foreign]);

        $estimated = $this->other($entity)['taxes'][TaxType::WITHHOLDING]['estimated'];

        self::assertSame(Metric::UNAVAILABLE, $estimated->state);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $estimated->reason);
    }

    /**
     * The sales tax solves this with `RateDecision`, which evaluates each rule's applicability
     * against the shape of the sale. A supplier payment carries no product, no category and no
     * fiscal position, so there is nothing to decide on — and picking one would be guessing a tax
     * liability.
     */
    #[Test]
    public function two_rates_and_nothing_to_choose_between_them_is_not_settled(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['unit' => 'percent', 'rate' => '5', 'tax' => TaxType::WITHHOLDING],
            key: 'withholding.royalties',
            publish: false,
        );
        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['unit' => 'percent', 'rate' => '10', 'tax' => TaxType::WITHHOLDING],
            key: 'withholding.services',
        );

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'IN');
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '1000.000', on: ['customer' => $foreign]);

        $estimated = $this->other($entity)['taxes'][TaxType::WITHHOLDING]['estimated'];

        self::assertSame(Unavailable::RATE_NOT_SETTLED, $estimated->reason);
        self::assertSame(2, $estimated->meta['rates'] ?? null);
    }

    /** The rules are named, because which of them is right is a question about them. */
    #[Test]
    public function two_rates_that_disagree_are_both_named(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->payableAbroad('1000.000', '2026-02-10');
        $this->withholdingRate('5', 'withholding.royalties', publish: false);
        $this->withholdingRate('10', 'withholding.interest');

        $estimated = $this->withheld($entity)['estimated'];

        self::assertSame(Unavailable::RATE_NOT_SETTLED, $estimated->reason);
        self::assertStringContainsString($this->ruleNamed('withholding.royalties').' (5%), '.$this->ruleNamed('withholding.interest').' (10%)', (string) $estimated->detail);
        self::assertStringContainsString($this->ruleNamed('withholding.royalties', 'ar').' (5%)، '.$this->ruleNamed('withholding.interest', 'ar').' (10%)', (string) $estimated->detailAr);
    }

    /** `5` and `5.0` are how two curators wrote one number. */
    #[Test]
    public function two_rules_that_state_one_rate_settle_it(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->payableAbroad('1000.000', '2026-02-10');
        $first = $this->withholdingRate('5', 'withholding.royalties', publish: false);
        $this->withholdingRate('5.0', 'withholding.services');

        $estimated = $this->withheld($entity)['estimated'];

        self::assertSame('50.000', $estimated->decimal());
        self::assertSame((int) $first->id, $estimated->meta['rule_version_id']);
    }

    // ── The rate of its own date, for the company it covers ───────────────────────────

    /** 10% to the end of February and 15% from the first of March: 100 and 60, not 140 or 210. */
    #[Test]
    public function each_document_is_taken_at_the_rate_in_force_on_its_own_date(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $old = $this->withholdingRate('10');
        $new = $this->supersedeApprovedRule($old, self::percent('15'), effectiveFrom: '2026-03-01');

        $this->payableAbroad('1000.000', '2026-02-28');
        $this->payableAbroad('400.000', '2026-03-01');

        $withholding = $this->withheld($entity);
        $estimated = $withholding['estimated'];

        self::assertSame('160.000', $estimated->decimal());
        self::assertSame(
            [
                [(int) $old->id, '10', '2026-01-01', '2026-02-28', '1000.000'],
                [(int) $new->id, '15', '2026-03-01', '2026-03-31', '400.000'],
            ],
            array_map(
                static fn (array $part): array => [$part['rule_version_id'], $part['rate'], $part['from'], $part['to'], $part['base']],
                $estimated->meta['parts'],
            ),
        );

        // No one version decided it, so none is named as though it had.
        self::assertArrayNotHasKey('rule_version_id', $estimated->meta);
        self::assertStringContainsString('at the rate of its own date', (string) $estimated->basis);
        self::assertStringContainsString('بنسبة تاريخه', (string) $estimated->basisAr);

        self::assertSame(['2026-03-01'], $withholding['rate_changed_on']);
        self::assertSame(
            [['10', '2026.01', '2026-01-01', '2026-02-28'], ['15', '2026.12', '2026-03-01', '2026-03-31']],
            array_map(
                static fn (array $rule): array => [$rule['rate'], $rule['pack_version'], $rule['from'], $rule['to']],
                $withholding['rules_in_force'],
            ),
        );
    }

    /** Approved in this quarter for the next, which marks this quarter's version superseded today. */
    #[Test]
    public function a_rate_approved_early_leaves_this_quarters_estimate_where_it_was(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $now = $this->withholdingRate('10');
        $this->supersedeApprovedRule($now, self::percent('15'), effectiveFrom: '2026-04-01');
        $this->payableAbroad('1000.000', '2026-03-31');

        $withholding = $this->withheld($entity);

        self::assertSame('100.000', $withholding['estimated']->decimal());
        self::assertSame([(int) $now->id], array_column($withholding['rules_in_force'], 'rule_version_id'));
    }

    /**
     * Bills from before the first rate this platform holds. The figure above says 1,300 was payable,
     * so an estimate over 1,000 of it would be read as the tax on 1,300.
     */
    #[Test]
    public function documents_from_before_the_first_rate_leave_the_whole_estimate_unsettled(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->withholdingRate('10', effectiveFrom: '2026-02-01');
        $this->payableAbroad('1000.000', '2026-02-01');

        // January held nothing, so its missing rate matters to nobody.
        self::assertSame('100.000', $this->withheld($entity)['estimated']->decimal());

        $this->payableAbroad('300.000', '2026-01-31');
        $withholding = $this->withheld($entity);

        self::assertSame('1300.000', $withholding['base']->decimal());
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $withholding['estimated']->reason);
        self::assertStringContainsString('January 2026: ', (string) $withholding['estimated']->detail);
        self::assertStringContainsString('يناير 2026: ', (string) $withholding['estimated']->detailAr);
    }

    #[Test]
    public function a_rule_that_says_it_does_not_cover_this_company_puts_no_rate_on_it(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->employs($entity, 12);
        $this->withholdingRateFor('10', 'withholding.large', minimumStaff: 50);
        $this->payableAbroad('1000.000', '2026-02-10');
        $this->asAReaderWhoReaches($entity);

        $withholding = $this->withheld($entity);

        self::assertSame('no', $withholding['rules_in_force'][0]['applies']);
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $withholding['estimated']->reason);
        self::assertStringContainsString('do not cover this company: '.$this->ruleNamed('withholding.large').' (10%)', (string) $withholding['estimated']->detail);
        self::assertStringContainsString('لا تشمل هذه الشركة', (string) $withholding['estimated']->detailAr);
    }

    /** Asked by what was on record at the end of the period, and answered yes. */
    #[Test]
    public function a_rule_that_covers_this_company_is_applied_and_one_that_does_not_is_left_out(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->employs($entity, 80);
        $this->withholdingRateFor('10', 'withholding.large', minimumStaff: 50, publish: false);
        $this->withholdingRateFor('20', 'withholding.very_large', minimumStaff: 500);
        $this->payableAbroad('1000.000', '2026-02-10');
        $this->asAReaderWhoReaches($entity);

        $withholding = $this->withheld($entity);

        self::assertSame(['yes', 'no'], array_column($withholding['rules_in_force'], 'applies'));
        self::assertSame('100.000', $withholding['estimated']->decimal());
    }

    /**
     * 80 people to the end of February under a rule for fifty and over, 12 from March under one for
     * everybody. Asked at the end of the quarter, the first rule would say it never covered this
     * company, and February's bill would have no rate at all.
     */
    #[Test]
    public function a_rule_that_ended_is_asked_by_what_was_on_record_the_day_it_ended(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->employs($entity, 80, to: '2026-02-28');
        $this->employs($entity, 12, from: '2026-03-01');

        $old = $this->withholdingRateFor('10', 'withholding.services', minimumStaff: 50);
        $this->supersedeApprovedRule($old, self::percent('15'), effectiveFrom: '2026-03-01');

        $this->payableAbroad('1000.000', '2026-02-10');
        $this->payableAbroad('400.000', '2026-03-10');
        $this->asAReaderWhoReaches($entity);

        $withholding = $this->withheld($entity);

        self::assertSame(['yes', 'yes'], array_column($withholding['rules_in_force'], 'applies'));
        self::assertSame('160.000', $withholding['estimated']->decimal());
    }

    /**
     * Nobody recorded the headcount the second rule asks about, so whether 20% applies as well is
     * not known. Going ahead at 10% would report the lower of two possible liabilities as the one.
     */
    #[Test]
    public function a_rule_that_could_not_be_answered_leaves_the_rate_open_and_says_what_is_missing(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->withholdingRate('10', publish: false);
        $this->withholdingRateFor('20', 'withholding.large', minimumStaff: 50);
        $this->payableAbroad('1000.000', '2026-02-10');
        $this->asAReaderWhoReaches($entity);

        $withholding = $this->withheld($entity);

        self::assertSame(['yes', 'unknown'], array_column($withholding['rules_in_force'], 'applies'));
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $withholding['estimated']->reason);
        self::assertStringContainsString($this->ruleNamed('withholding.large').' (20%)', (string) $withholding['estimated']->detail);
        self::assertStringContainsString('Not on record: Employees', (string) $withholding['estimated']->detail);
        self::assertSame(['staff'], $withholding['estimated']->meta['not_on_record']);
    }

    /** Whether or not it applies, the tax is the same. */
    #[Test]
    public function a_rule_that_could_not_be_answered_and_states_the_same_rate_changes_nothing(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->withholdingRate('10', publish: false);
        $this->withholdingRateFor('10.0', 'withholding.large', minimumStaff: 50);
        $this->payableAbroad('1000.000', '2026-02-10');
        $this->asAReaderWhoReaches($entity);

        self::assertSame('100.000', $this->withheld($entity)['estimated']->decimal());
    }

    #[Test]
    public function a_rate_two_approved_versions_disagree_about_is_named_and_neither_is_used(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->contestedBy($this->withholdingRate('10'), self::percent('15'));
        $this->payableAbroad('1000.000', '2026-02-10');

        $withholding = $this->withheld($entity);

        self::assertSame(['withholding.services'], array_column($withholding['rules_ambiguous'], 'rule_key'));
        self::assertSame([], $withholding['rules_in_force']);
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $withholding['estimated']->reason);
        self::assertStringContainsString($this->ruleNamed('withholding.services').' (10%, 15%)', (string) $withholding['estimated']->detail);
    }

    #[Test]
    public function a_period_in_which_nothing_was_payable_abroad_owes_nought(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->withholdingRate('10', effectiveFrom: '2026-02-01');

        // Nobody has read these books, so nobody can say that nothing was payable.
        self::assertSame(Unavailable::NEVER_SYNCED, $this->withheld($entity)['base']->reason);

        SyncCheckpoint::query()->create([
            'odoo_connection_id' => DB::table('companies')->where('id', $this->companyId)->value('odoo_connection_id'), 'step_key' => 'invoices', 'model' => 'account.move',
            'last_success_at' => now(), 'backfill_complete' => true,
        ]);
        $withholding = $this->withheld($entity);

        self::assertSame('0.000', $withholding['base']->decimal());
        self::assertSame('0.000', $withholding['estimated']->decimal());
        self::assertNull($withholding['excluded_for_unknown_residence']);
    }

    // ── The separation this module was added to protect ───────────────────────────────

    /**
     * THE regression this class exists for.
     *
     * `TaxPosition::ratesInForce()` used to take every percentage rate in force and apply it to
     * the sale base. That was right while sales tax was the only tax modelled; the first
     * withholding rate a curator approved would have been added to the sales-tax estimate,
     * producing a figure simply larger than the law asks for with every rule version cited
     * correctly underneath it. Nobody would catch that from the number.
     */
    #[Test]
    public function a_withholding_rate_never_reaches_the_sales_tax_estimate(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['unit' => 'percent', 'rate' => '5', 'tax' => TaxType::VAT],
            key: 'vat.standard',
            publish: false,
        );
        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['unit' => 'percent', 'rate' => '10', 'tax' => TaxType::WITHHOLDING],
            key: 'withholding.services',
        );

        $this->aSale($this->connectionId, $this->companyId, 'out_invoice', '1000.000', tax: '50.000');

        $figures = (new TaxPosition)->for(
            $entity,
            self::FROM,
            self::TO,
            new TaxDisclosure(recorded: true, modelled: true),
        )['figures'];

        /*
         * 5% of 1000, not 15%. With both rates swept in, the estimate would be 150 — and because
         * two rates would then be in force for the sales tax, the estimate would instead refuse
         * to settle. Either way the sales tax would have been wrong because of a rule that is not
         * about it.
         */
        self::assertSame('50.000', $figures['tax_estimated']->money()?->toResponseString());
    }

    #[Test]
    public function the_sales_tax_is_named_as_elsewhere_rather_than_quietly_missing(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $answer = $this->other($entity);

        self::assertArrayNotHasKey(TaxType::VAT, $answer['taxes']);
        self::assertSame(TaxType::VAT, $answer['sales_tax_is_elsewhere']['tax']);
    }

    /**
     * An unattributable rate is filed under no tax at all. Defaulting it to the sales tax is the
     * exact mistake this module was written to stop, one layer down.
     */
    #[Test]
    public function a_rate_that_names_no_tax_and_whose_key_says_nothing_is_applied_to_nothing(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['unit' => 'percent', 'rate' => '7'],
            key: 'levy.unclassified',
        );

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'IN');
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '1000.000', on: ['customer' => $foreign]);

        $withholding = $this->other($entity)['taxes'][TaxType::WITHHOLDING];

        self::assertSame([], $withholding['rules_in_force']);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $withholding['estimated']->reason);
    }

    #[Test]
    public function a_rate_keyed_under_tax_dot_withholding_is_read_the_same_way(): void
    {
        // `vat.standard` and `tax.vat.standard_rate` are both conventions in use, and a rule
        // already in force must not stop being attributed because `TaxType` was added after it.
        self::assertSame(TaxType::WITHHOLDING, TaxType::of([], 'tax.withholding.services'));
        self::assertSame(TaxType::WITHHOLDING, TaxType::of([], 'withholding.services'));
        self::assertSame(TaxType::VAT, TaxType::of(['tax' => TaxType::VAT], 'anything.at.all'));

        // And a key that is not claiming a tax type is not mined for one.
        self::assertSame(TaxType::UNKNOWN, TaxType::of([], 'filing.vat.monthly'));
        self::assertSame(TaxType::UNKNOWN, TaxType::of([], 'levy.unclassified'));
    }

    // ── Permission ────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_reader_without_the_money_grant_gets_the_shape_and_not_the_figures(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $foreign = $this->aCustomer($this->connectionId, $this->companyId, country: 'IN');
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '1000.000', on: ['customer' => $foreign]);

        $withholding = $this->other($entity, [false, false])['taxes'][TaxType::WITHHOLDING];

        self::assertSame(Unavailable::NOT_PERMITTED, $withholding['base']->reason);
        self::assertSame(Unavailable::NOT_PERMITTED, $withholding['estimated']->reason);

        // The shape still answers: which permission, and what rules are in force, are the same
        // facts whoever is asking.
        self::assertStringContainsString('View tax', (string) $withholding['base']->detail);
        self::assertSame('finance.view_tax', $withholding['base']->meta['permission']);
    }

    /**
     * Holding one grant and not the other. What was bought is withheld from the figure that states
     * it, and the estimate was carrying it in its working and in the part it left out.
     */
    #[Test]
    public function a_reader_who_may_not_see_purchases_cannot_read_them_through_the_estimate(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->withholdingRate('10');
        $this->payableAbroad('1000.000', '2026-02-10');

        $unknown = $this->aCustomer($this->connectionId, $this->companyId, country: null);
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '750.000', on: ['customer' => $unknown]);

        $withholding = $this->other($entity, [false, true])['taxes'][TaxType::WITHHOLDING];

        self::assertSame(Unavailable::NOT_PERMITTED, $withholding['base']->reason);
        self::assertSame('100.000', $withholding['estimated']->decimal());
        self::assertSame('10', $withholding['estimated']->meta['parts'][0]['rate']);
        self::assertArrayNotHasKey('base', $withholding['estimated']->meta['parts'][0]);
        self::assertSame(1, $withholding['excluded_for_unknown_residence']['documents']);
        self::assertSame(Unavailable::NOT_PERMITTED, $withholding['excluded_for_unknown_residence']['amount']->reason);
        self::assertFigureNowhere('750', $withholding);
        self::assertFigureNowhere('1000', $withholding);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function withheld(LegalEntity $entity): array
    {
        return $this->other($entity)['taxes'][TaxType::WITHHOLDING];
    }

    /** A bill from a supplier abroad, posted on a day. */
    private function payableAbroad(string $amount, string $date): void
    {
        $this->aSale(
            $this->connectionId,
            $this->companyId,
            'in_invoice',
            $amount,
            date: $date,
            on: ['customer' => $this->aCustomer($this->connectionId, $this->companyId, country: 'IN')],
        );
    }

    /** @return array{rate: string, unit: string, tax: string} */
    private static function percent(string $rate): array
    {
        return ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::WITHHOLDING];
    }

    private function withholdingRate(
        string $rate,
        string $key = 'withholding.services',
        string $effectiveFrom = '2026-01-01',
        bool $publish = true,
    ): LegalRuleVersion {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            self::percent($rate),
            key: $key,
            effectiveFrom: $effectiveFrom,
            publish: $publish,
        );
    }

    /** A rate that covers a company with at least so many staff. */
    private function withholdingRateFor(string $rate, string $key, int $minimumStaff, bool $publish = true): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            self::percent($rate),
            key: $key,
            expression: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => $minimumStaff]],
            inputs: ['staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ]],
            publish: $publish,
        );
    }

    private function employs(LegalEntity $entity, int $count, string $from = '2026-01-01', ?string $to = null): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            'value' => ['count' => $count],
            'provenance' => LegalFactKey::OBSERVED,
            'effective_from' => $from,
            'effective_to' => $to,
            'recorded_at' => now(),
        ]);
    }

    /**
     * What is on record about an entity is read through the reader's own reach, which is nothing
     * until it is resolved. A request does that on its way in.
     */
    private function asAReaderWhoReaches(LegalEntity $entity): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$this->companyId]);

        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $entity->id]);
        app(LegalEntityContext::class)->resolveAll($reader->fresh());
    }

    /** @param array{0: bool, 1: bool} $mayRead */
    private function other(LegalEntity $entity, array $mayRead = [true, true]): array
    {
        return (new OtherTaxPosition)->for(
            $entity,
            self::FROM,
            self::TO,
            new TaxDisclosure(recorded: $mayRead[0], modelled: $mayRead[1]),
        );
    }

    private function entity(?string $currency = 'KWD'): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Other Taxes Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => $currency,
        ]);

        return $entity;
    }

    private function link(LegalEntity $entity, string $state, ?int $companyId = null): void
    {
        $companyId ??= $this->companyId;

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $companyId,
            'odoo_connection_id' => DB::table('companies')->where('id', $companyId)->value('odoo_connection_id'),
            'link_state' => $state,
            'verified_by' => $state === 'verified' ? $this->userWithEverything()->id : null,
            'verified_at' => $state === 'verified' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\OtherTaxPosition;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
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
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase;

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
        $this->aSale($this->connectionId, $this->companyId, 'in_invoice', '750.000', on: ['customer' => $unknown]);

        $withholding = $this->other($entity)['taxes'][TaxType::WITHHOLDING];

        self::assertSame('1000.000', $withholding['base']->money()?->toResponseString());

        $excluded = $withholding['excluded_for_unknown_residence'];
        self::assertNotNull($excluded);
        self::assertSame(1, $excluded['supplier_document_groups']);
        self::assertStringContainsString('cannot say whether they are resident', $excluded['reason']);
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
        self::assertStringContainsString('finance.view_tax', (string) $withholding['base']->detail);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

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
    }
}

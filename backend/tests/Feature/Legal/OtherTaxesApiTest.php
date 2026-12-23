<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * §10's other tax types on the wire.
 *
 * The engine's own suite proves the arithmetic and the refusals. This proves the contract: that
 * a tax this platform cannot measure is **present in the payload and named unavailable**, rather
 * than absent. A tax missing from a response reads as a tax with nothing owed, and that is the
 * one reading this endpoint must never permit.
 */
final class OtherTaxesApiTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase;

    private const PERIOD = ['from' => '2026-01-01', 'to' => '2026-03-31'];

    private Company $company;

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->company = $company;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    #[Test]
    public function every_tax_but_the_sales_tax_is_present_and_the_sales_tax_is_named_elsewhere(): void
    {
        $entity = $this->linkedEntity();

        $body = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
        ]))->getJson($this->url($entity))->assertOk()->json();

        self::assertSame(self::PERIOD, $body['data']['period']);

        self::assertSame(
            [TaxType::WITHHOLDING, TaxType::DIGITAL_SERVICES, TaxType::PAYROLL, TaxType::CUSTOMS, TaxType::CORPORATE_INCOME],
            array_keys($body['data']['taxes']),
            'every tax must be present even when it cannot be measured',
        );

        self::assertArrayNotHasKey(TaxType::VAT, $body['data']['taxes']);
        self::assertSame(TaxType::VAT, $body['data']['sales_tax_is_elsewhere']['tax']);
    }

    #[Test]
    public function payroll_and_customs_say_the_base_is_not_mirrored_and_the_tax_on_profit_whom_it_is_for(): void
    {
        $entity = $this->linkedEntity();

        $body = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
        ]))->getJson($this->url($entity))->assertOk()->json();

        foreach ([TaxType::PAYROLL, TaxType::CUSTOMS] as $tax) {
            $row = $body['data']['taxes'][$tax];
            self::assertSame('unavailable', $row['base']['state'], $tax);
            self::assertSame(Unavailable::BASE_NOT_MIRRORED, $row['base']['reason'], $tax);
            self::assertSame('unavailable', $row['estimated']['state'], $tax);
        }

        // The tax on profit is worked out from the profit, which these grants do not open.
        self::assertSame(Unavailable::NOT_PERMITTED, $body['data']['taxes'][TaxType::CORPORATE_INCOME]['estimated']['reason']);

        // And the sentence that stops a reader going to look for a broken sync.
        self::assertStringContainsString('Not because a sync has failed', $body['meta']['unmeasured_note']);
    }

    #[Test]
    public function the_withholding_figure_arrives_with_the_proxy_it_rests_on(): void
    {
        $entity = $this->linkedEntity();

        $foreign = $this->aCustomer(
            (int) $this->company->odoo_connection_id,
            (int) $this->company->id,
            country: 'IN',
        );
        $this->aSale(
            connectionId: (int) $this->company->odoo_connection_id,
            companyId: (int) $this->company->id,
            moveType: 'in_invoice',
            base: '1000.000',
            on: ['customer' => $foreign],
        );
        $this->withholdingRate('10');

        $body = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
        ]))->getJson($this->url($entity))->assertOk()->json();

        $row = $body['data']['taxes'][TaxType::WITHHOLDING];

        self::assertSame('estimated', $row['base']['state']);
        self::assertSame('1000.000', $row['base']['value']);
        self::assertSame('KWD', $row['base']['currency']);
        self::assertSame('100.000', $row['estimated']['value']);

        // Never published as a determination: the sentence that says country is a proxy travels
        // with the figure, at the top of the payload rather than in a tooltip somebody may not open.
        self::assertStringContainsString('proxy for tax residence', $body['meta']['withholding_note']);
        self::assertStringContainsString('permanent establishment', $body['meta']['withholding_note']);
    }

    #[Test]
    public function a_reader_with_neither_money_grant_is_refused_rather_than_served_refusals(): void
    {
        $entity = $this->linkedEntity();

        $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson($this->url($entity))
            ->assertForbidden();
    }

    #[Test]
    public function the_period_is_required_and_is_not_defaulted(): void
    {
        $entity = $this->linkedEntity();

        $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::TAX_VIEW_EXPOSURE,
        ]))
            ->getJson('/api/v1/legal/entities/'.$entity->id.'/other-taxes')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from', 'to']);
    }

    /**
     * The same fail-closed scope the rest of the center uses: an entity outside this reader's
     * scope was never in the query, so it answers 404 rather than 403 — which would confirm it
     * exists.
     */
    #[Test]
    public function an_entity_this_reader_cannot_see_is_not_there(): void
    {
        $other = Company::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id,
            'odoo_id' => 9_911,
            'name' => 'Another Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 9,
        ]);

        $entity = $this->linkedEntity($other, name: 'Out of scope FZ-LLC');

        $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::TAX_VIEW_EXPOSURE,
        ], [(int) $this->company->id]))
            ->getJson($this->url($entity))
            ->assertNotFound();
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** @param array<string, string> $period */
    private function url(LegalEntity $entity, array $period = self::PERIOD): string
    {
        return '/api/v1/legal/entities/'.$entity->id.'/other-taxes?'.http_build_query($period);
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<int>|null  $companyIds
     */
    private function reader(array $permissions, ?array $companyIds = null): User
    {
        return $this->userWith($permissions, $companyIds ?? [(int) $this->company->id]);
    }

    private function linkedEntity(
        ?Company $company = null,
        string $name = 'Other Taxes Fixture FZ-LLC',
        string $linkState = LegalEntityCompany::VERIFIED,
    ): LegalEntity {
        $company ??= $this->company;

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => 'KWD',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => $linkState,
            'verified_by' => $linkState === LegalEntityCompany::VERIFIED
                ? $this->userWith([], [], true)->id
                : null,
            'verified_at' => $linkState === LegalEntityCompany::VERIFIED ? now() : null,
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }

    private function withholdingRate(string $rate): void
    {
        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::WITHHOLDING],
            key: 'withholding.services',
            packCode: 'AE.withholding',
        );
    }
}

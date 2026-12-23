<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\RateDecision;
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
 * The tax position on the wire — V4 §§10 and 12, M4c.
 *
 * The arithmetic is `TaxPositionTest`'s and the rate decision is `RateDecisionTest`'s. This is
 * about the four things an endpoint adds to an engine, each of which can be got wrong on its own.
 *
 * **Who may read which half.** `legal.view` reaches the route; the recorded figures cost
 * `finance.view_tax` and the modelled ones `legal.view_financial_exposure`. A legal surface that
 * served posted tax for less than the finance grant would be a side door around it.
 *
 * **Which entity.** Bound from the path and narrowed by `LegalEntityScope`, so an entity this
 * reader does not reach answers 404 rather than a position about somebody else's filing.
 *
 * **Which period.** Required, never defaulted. The first thing anyone does with a tax figure is
 * copy it onto a return, and a figure under a period nobody chose is the worst thing to copy.
 *
 * **What a withheld figure looks like.** Named, with the grant that would open it. A figure that
 * vanishes from a payload reads as a figure that is nought.
 */
final class TaxPositionApiTest extends TestCase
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
    public function a_reader_with_both_grants_gets_the_record_the_estimate_and_the_trace(): void
    {
        $entity = $this->linkedEntity();
        $this->aSale(
            connectionId: (int) $this->company->odoo_connection_id,
            companyId: (int) $this->company->id,
            moveType: 'out_invoice',
            base: '1000.000',
            tax: '50.000',
        );
        $this->rate('5');

        $body = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
        ]))->getJson($this->url($entity))->assertOk()->json();

        self::assertSame((int) $entity->id, $body['data']['entity']['id']);
        self::assertSame(self::PERIOD, $body['data']['period']);
        self::assertSame('KWD', $body['data']['currency']);

        self::assertSame('50.000', $body['data']['figures']['tax_collected']['value']);
        self::assertSame('estimated', $body['data']['figures']['tax_estimated']['state']);
        // At KWD's own scale and carrying its currency, because a metric holding a bare decimal
        // serialises the digits and nothing else — no code, no scale.
        self::assertSame('50.000', $body['data']['figures']['tax_estimated']['value']);
        self::assertSame('KWD', $body['data']['figures']['tax_estimated']['currency']);
        self::assertSame(3, $body['data']['figures']['tax_estimated']['decimals']);

        // The trace is what makes the estimate checkable rather than merely plausible.
        self::assertSame('ok', $body['data']['classification']['state']);
        self::assertSame(RateDecision::DECIDED, $body['data']['classification']['shapes'][0]['state']);
        self::assertSame('vat.standard', $body['data']['classification']['shapes'][0]['rule_key']);

        self::assertTrue($body['meta']['may_read_recorded']);
        self::assertTrue($body['meta']['may_read_modelled']);
        self::assertSame(RateDecision::MAX_SIGNATURES, $body['meta']['max_shapes']);

        // Three sentences the screen prints rather than inventing: what the record is, what the
        // estimate is not, and why there are two bases.
        foreach (['recorded_note', 'estimate_note', 'base_note'] as $note) {
            self::assertNotSame('', trim((string) $body['meta'][$note]), $note);
        }
    }

    #[Test]
    public function the_recorded_half_costs_the_finance_grant_and_is_withheld_by_name_without_it(): void
    {
        $entity = $this->linkedEntity();
        $this->aSale(
            connectionId: (int) $this->company->odoo_connection_id,
            companyId: (int) $this->company->id,
            moveType: 'out_invoice',
            base: '1000.000',
            tax: '50.000',
        );
        $this->rate('5');

        $body = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
        ]))->getJson($this->url($entity))->assertOk()->json();

        // Posted tax is what `finance.view_tax` already gates in the report catalogue, and this
        // surface must not be a second address for it at a lower price.
        self::assertSame(Unavailable::NOT_PERMITTED, $body['data']['figures']['tax_collected']['reason']);
        self::assertArrayHasKey(
            'taxable_base',
            $body['data']['figures'],
            'Withheld by name. A figure that vanishes from the response reads as a figure that is zero.',
        );
        self::assertSame('not_permitted', $body['data']['classification']['state']);
        self::assertFalse($body['meta']['may_read_recorded']);

        // The estimate is still readable, because that is the other grant.
        self::assertSame('estimated', $body['data']['figures']['tax_estimated']['state']);
    }

    #[Test]
    public function the_modelled_half_costs_the_exposure_grant(): void
    {
        $entity = $this->linkedEntity();
        $this->aSale(
            connectionId: (int) $this->company->odoo_connection_id,
            companyId: (int) $this->company->id,
            moveType: 'out_invoice',
            base: '1000.000',
            tax: '50.000',
        );
        $this->rate('5');

        $body = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::TAX_VIEW_EXPOSURE,
        ]))->getJson($this->url($entity))->assertOk()->json();

        self::assertSame('50.000', $body['data']['figures']['tax_collected']['value']);
        self::assertSame(Unavailable::NOT_PERMITTED, $body['data']['figures']['tax_estimated']['reason']);
        self::assertSame(
            'legal.view_financial_exposure',
            $body['data']['figures']['tax_estimated']['meta']['permission'],
        );
        self::assertFalse($body['meta']['may_read_modelled']);
    }

    #[Test]
    public function a_reader_with_neither_figure_grant_is_refused_rather_than_served_refusals(): void
    {
        $entity = $this->linkedEntity();

        // A position where every figure is withheld answers no question the reader asked, and
        // returning 200 with a body of refusals would put an empty tax screen in the menu of an
        // account that has no business opening one.
        $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson($this->url($entity))
            ->assertForbidden();
    }

    #[Test]
    public function the_route_is_closed_to_a_reader_without_legal_view(): void
    {
        $entity = $this->linkedEntity();

        $this->actingAs($this->reader([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE]))
            ->getJson($this->url($entity))
            ->assertForbidden();
    }

    #[Test]
    public function an_entity_this_reader_does_not_reach_is_not_found(): void
    {
        // Another company's entity, and this reader holds neither company. `LegalEntityScope`
        // means it was never in the query — a 404 and not a 403, because a 403 would confirm that
        // an entity with that id exists.
        $other = Company::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id,
            'odoo_id' => 9_001,
            'name' => 'Another Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 9,
        ]);

        $entity = $this->linkedEntity($other, 'Somebody Else FZ-LLC');

        $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
        ], [(int) $this->company->id]))
            ->getJson($this->url($entity))
            ->assertNotFound();
    }

    #[Test]
    public function the_period_is_required_and_is_not_defaulted(): void
    {
        $entity = $this->linkedEntity();
        $reader = $this->reader([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE]);

        $this->actingAs($reader)
            ->getJson('/api/v1/legal/entities/'.$entity->id.'/tax-position')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from', 'to']);

        $this->actingAs($reader)
            ->getJson($this->url($entity, ['from' => '2026-03-31', 'to' => '2026-01-01']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to']);

        $this->actingAs($reader)
            ->getJson($this->url($entity, ['from' => 'last quarter', 'to' => '2026-01-01']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from']);
    }

    #[Test]
    public function a_period_longer_than_a_filing_period_is_refused_with_its_reason(): void
    {
        $entity = $this->linkedEntity();

        $this->actingAs($this->reader([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE]))
            ->getJson($this->url($entity, ['from' => '2020-01-01', 'to' => '2026-01-01']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to']);
    }

    #[Test]
    public function the_tax_grant_without_the_finance_grant_it_refines_reads_nothing(): void
    {
        // `finance.view_tax` refines `finance.view`, and `grantedPermissionKeys()` drops a
        // refinement whose parent is not held. Asserted at this surface because the whole
        // disclosure rests on `hasPermission` resolving that — a surface that asked a role's raw
        // key list instead would hand the recorded figures to a reader the catalogue does not
        // consider a finance reader at all.
        $entity = $this->linkedEntity();

        $this->actingAs($this->reader([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE]))
            ->getJson($this->url($entity))
            ->assertForbidden();
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** @param  array<string, string>  $period */
    private function url(LegalEntity $entity, array $period = self::PERIOD): string
    {
        return '/api/v1/legal/entities/'.$entity->id.'/tax-position?'.http_build_query($period);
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
        string $name = 'Tax Position Fixture FZ-LLC',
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

    private function rate(string $rate): void
    {
        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => $rate, 'unit' => 'percent'],
            key: 'vat.standard',
            packCode: 'AE.vat',
        );
    }
}

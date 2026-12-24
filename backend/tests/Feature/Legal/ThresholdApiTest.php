<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * Registration thresholds on the wire — V4 §10, M4e.
 *
 * The comparison is `ThresholdPositionTest`'s. This is about what an endpoint adds, and the one
 * piece of it that is not the tax position's: **the limit and the figure are two different
 * disclosures.** An approved limit is public legal knowledge, already readable through the rule
 * registry; a business's turnover is not. So `legal.view` buys the limits and `finance.view` buys
 * the figure beside them — and `crossed` goes with the figure, because one bit saying *this
 * business is over 375,000* is the same disclosure in one character.
 */
final class ThresholdApiTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase;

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
    public function a_finance_reader_sees_the_limit_the_figure_and_the_headroom(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('300000.000');
        $version = $this->threshold('375000');

        $body = $this->actingAs($this->reader([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW]))
            ->getJson($this->url($entity))->assertOk()->json();

        $row = $body['data']['thresholds'][0];

        self::assertSame('vat.registration', $row['rule_key']);
        self::assertSame((int) $version->id, $row['rule_version_id']);
        self::assertSame('375000', $row['amount']);
        self::assertSame('currency:KWD', $row['unit']);
        self::assertSame('rolling_12_months', $row['measured_over']);
        self::assertSame(DerivedFigure::TURNOVER, $row['measures']);
        self::assertSame('300000.000', $row['figure']['value']);
        self::assertFalse($row['crossed']);
        self::assertSame('75000.000', $row['headroom']);
        self::assertTrue($body['meta']['may_read_figures']);
        // Where the phone app of the release before looks for what the row's figure is called.
        self::assertSame($row['measures_name']['en'], $body['meta']['figures'][$row['measures']]['label']);
        self::assertSame($row['measures_name']['ar'], $body['meta']['figures'][$row['measures']]['label_ar']);

        // Two sentences the screen prints rather than invents, and the second is the one §10's
        // own qualification requires: no date is given for when a limit will be reached.
        foreach (['crossing_note', 'no_forecast_note'] as $note) {
            self::assertNotSame('', trim((string) $body['meta'][$note]), $note);
        }
    }

    #[Test]
    public function a_reader_without_finance_sees_the_limit_and_not_what_the_business_has_done(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('900000.000');
        $this->threshold('375000');

        $body = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson($this->url($entity))->assertOk()->json();

        $row = $body['data']['thresholds'][0];

        // The limit is public legal knowledge and is shown.
        self::assertSame('375000', $row['amount']);
        self::assertSame('rolling_12_months', $row['measured_over']);

        // The figure is not, and neither is the single bit derived from it: `crossed` would say
        // this business is over 375,000, which is the same disclosure in one character.
        self::assertSame(Unavailable::NOT_PERMITTED, $row['figure']['reason']);
        self::assertSame('finance.view', $row['figure']['meta']['permission']);
        self::assertNull($row['crossed']);
        self::assertNull($row['headroom']);
        self::assertNull($row['window_from']);
        self::assertFalse($body['meta']['may_read_figures']);
    }

    #[Test]
    public function the_route_is_closed_to_a_reader_without_legal_view(): void
    {
        $entity = $this->linkedEntity();

        $this->actingAs($this->reader([Permissions::FINANCE_VIEW]))
            ->getJson($this->url($entity))
            ->assertForbidden();
    }

    #[Test]
    public function an_entity_this_reader_does_not_reach_is_not_found(): void
    {
        $other = Company::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id,
            'odoo_id' => 9_101,
            'name' => 'Another Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 9,
        ]);

        $entity = $this->linkedEntity($other, 'Somebody Else FZ-LLC');

        $this->actingAs($this->reader(
            [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW],
            [(int) $this->company->id],
        ))->getJson($this->url($entity))->assertNotFound();
    }

    #[Test]
    public function no_threshold_rule_is_a_sentence_and_not_an_empty_list(): void
    {
        $entity = $this->linkedEntity();

        $body = $this->actingAs($this->reader([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW]))
            ->getJson($this->url($entity))->assertOk()->json();

        self::assertSame([], $body['data']['thresholds']);
        self::assertStringContainsString(
            'No approved rule states a registration threshold',
            (string) $body['data']['problem'],
        );
    }

    #[Test]
    public function the_route_takes_no_period_and_ignores_one_offered(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('100.000');
        $this->threshold('375000');

        // A threshold has no period of its own to be asked about: each rule states its window and
        // the only question is as at when, which is now. A caller passing one is answered the
        // same way rather than refused, because there is nothing it could have meant.
        $body = $this->actingAs($this->reader([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW]))
            ->getJson($this->url($entity).'?from=2020-01-01&to=2020-12-31')
            ->assertOk()->json();

        // Now, where the company is: late in the evening of the server that is the next day.
        self::assertSame(app(EntityClock::class)->today($entity)->toDateString(), $body['data']['as_of']);
        self::assertSame('100.000', $body['data']['thresholds'][0]['figure']['value']);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    private function url(LegalEntity $entity): string
    {
        return '/api/v1/legal/entities/'.$entity->id.'/thresholds';
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<int>|null  $companyIds
     */
    private function reader(array $permissions, ?array $companyIds = null): User
    {
        return $this->userWith($permissions, $companyIds ?? [(int) $this->company->id]);
    }

    private function sale(string $base): void
    {
        $this->aSale(
            connectionId: (int) $this->company->odoo_connection_id,
            companyId: (int) $this->company->id,
            moveType: 'out_invoice',
            base: $base,
            tax: null,
            date: now()->subMonth()->toDateString(),
        );
    }

    private function threshold(string $amount): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::REGISTRATION_THRESHOLD,
            [
                'amount' => $amount,
                'unit' => 'currency:KWD',
                'measured_over' => 'rolling_12_months',
                'measures' => DerivedFigure::TURNOVER,
            ],
            key: 'vat.registration',
            packCode: 'AE.vat',
            effectiveFrom: now()->subYears(2)->toDateString(),
        );
    }

    private function linkedEntity(
        ?Company $company = null,
        string $name = 'Threshold Fixture FZ-LLC',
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
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }
}

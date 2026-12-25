<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §24's four routes, and the permissions that decide what each reader sees.
 *
 * The HTTP layer is where the honesty rules either survive or quietly stop applying: a figure can be
 * `unavailable` in the domain and still be serialised as `null` next to a `0`, and a key withheld
 * for want of a permission can vanish from the response rather than saying it was withheld. Both of
 * those read on a screen as a measurement, so both are asserted here rather than inferred from the
 * unit tests.
 */
final class ComplianceModuleRouteTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------------------
    // The directory
    // -----------------------------------------------------------------------------------

    #[Test]
    public function the_directory_answers_every_module_with_its_state(): void
    {
        $this->entity();

        $response = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/compliance-modules');

        $response->assertOk();
        $response->assertJsonCount(19, 'data.modules');
        $response->assertJsonPath('meta.module_count', 19);
        $response->assertJsonPath('meta.external_sources_configured', false);

        $modules = collect($response->json('data.modules'))->keyBy('key');

        // A module with nowhere to put records says so, in both languages.
        $reports = $modules[ComplianceModuleRegistry::COMPLIANCE_REPORTS];
        self::assertNull($reports['record_model']);
        self::assertNotNull($reports['absent_because']);
        self::assertNotNull($reports['absent_because_ar']);

        // And one with a store does not carry a reason for being absent.
        $controls = $modules[ComplianceModuleRegistry::INTERNAL_CONTROLS];
        self::assertSame('ComplianceControl', $controls['record_model']);
        self::assertNull($controls['absent_because']);
    }

    #[Test]
    public function a_module_behind_a_narrower_key_is_named_but_marked_unpermitted(): void
    {
        // Named rather than hidden: a reader who cannot see a module should be told it exists and
        // that they need a key, not shown a shorter list they have no reason to question. The entry
        // carries no figures, so naming it discloses nothing but the module's existence.
        $this->entity();

        $response = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/compliance-modules');

        $modules = collect($response->json('data.modules'))->keyBy('key');

        self::assertFalse($modules[ComplianceModuleRegistry::SANCTIONS_SCREENING]['permitted']);
        self::assertSame(
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            $modules[ComplianceModuleRegistry::SANCTIONS_SCREENING]['required_permission'],
        );
        self::assertTrue($modules[ComplianceModuleRegistry::INTERNAL_CONTROLS]['permitted']);
    }

    #[Test]
    public function a_blocked_external_source_reaches_the_client_as_blocked_and_not_as_an_empty_list(): void
    {
        $this->entity();

        $response = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/compliance-modules');

        $modules = collect($response->json('data.modules'))->keyBy('key');
        $state = $modules[ComplianceModuleRegistry::SANCTIONS_SCREENING]['external_source_state'];

        self::assertFalse($state['configured']);
        self::assertNotSame('', trim((string) $state['detail']));
        self::assertNotSame('', trim((string) $state['detail_ar']));
    }

    #[Test]
    public function naming_an_entity_adds_applicability_and_the_decided_share(): void
    {
        $entity = $this->entity();
        $this->registration($entity, 'customs');

        $response = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/compliance-modules?legal_entity_id='.$entity->id);

        $response->assertOk();
        $response->assertJsonPath('data.legal_entity_id', (int) $entity->id);
        $response->assertJsonPath('data.decided_share.state', Metric::ESTIMATED);
        $response->assertJsonPath('data.decided_share.meta.denominator', 19);
        $response->assertJsonPath('data.decided_share.meta.excluded_unknown', 18);

        $modules = collect($response->json('data.modules'))->keyBy('key');

        self::assertSame('applicable', $modules[ComplianceModuleRegistry::CUSTOMS]['applicability']['state']);
        self::assertSame('unknown', $modules[ComplianceModuleRegistry::PRIVACY]['applicability']['state']);
    }

    #[Test]
    public function an_entity_outside_this_readers_scope_is_not_found_rather_than_refused(): void
    {
        // 404 and not 403. A 403 would confirm that the entity exists, which is the fact the scope
        // is there to withhold.
        [, $first, $second] = $this->seedCompanies();
        $jurisdiction = $this->jurisdiction();

        $this->linkedEntity($first, 'Mine', $jurisdiction);
        $theirs = $this->linkedEntity($second, 'Theirs', $jurisdiction);

        $reader = $this->reader([Permissions::LEGAL_VIEW], $first);

        $this->actingAs($reader)
            ->getJson('/api/v1/legal/compliance-modules?legal_entity_id='.$theirs->id)
            ->assertNotFound();
    }

    #[Test]
    public function the_directory_is_closed_to_a_reader_without_legal_view(): void
    {
        $this->entity();

        $this->actingAs($this->reader([]))
            ->getJson('/api/v1/legal/compliance-modules')
            ->assertForbidden();
    }

    // -----------------------------------------------------------------------------------
    // Screening
    // -----------------------------------------------------------------------------------

    #[Test]
    public function the_screening_route_answers_unavailable_rather_than_a_clean_bill(): void
    {
        $entity = $this->entity();

        $response = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ]))->getJson('/api/v1/legal/entities/'.$entity->id.'/sanctions-screening');

        $response->assertOk();
        $response->assertJsonPath('data.position.state', Metric::UNAVAILABLE);
        $response->assertJsonPath('data.position.value', null);
        $response->assertJsonPath('data.position.meta.runs_that_searched_a_dated_list', 0);
        $response->assertJsonPath('data.source.state', 'blocked');

        // The vocabulary travels, including the fact that only a dismissal clears a match. A client
        // that invented a "clear" filter would be inventing a state this platform does not have.
        $response->assertJsonPath('meta.cleared_adjudications', SanctionsVocabulary::CLEARED);
        $response->assertJsonPath('meta.stale_after_days', SanctionsVocabulary::STALE_AFTER_DAYS);
    }

    #[Test]
    public function the_screening_route_is_closed_without_the_sensitive_parties_key(): void
    {
        $entity = $this->entity();

        $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/entities/'.$entity->id.'/sanctions-screening')
            ->assertForbidden();
    }

    // -----------------------------------------------------------------------------------
    // Internal controls
    // -----------------------------------------------------------------------------------

    #[Test]
    public function the_controls_route_publishes_its_denominator_and_the_five_required_parts(): void
    {
        $this->entity();

        $response = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/internal-controls');

        $response->assertOk();
        $response->assertJsonPath('data.coverage.state', Metric::UNAVAILABLE);
        $response->assertJsonPath('data.coverage.value', null);
        $response->assertJsonCount(5, 'meta.required_parts');
        $response->assertJsonPath('meta.window_days', 365);
        self::assertNotSame('', trim((string) $response->json('meta.incomplete_note')));
    }

    // -----------------------------------------------------------------------------------
    // Legal costs
    // -----------------------------------------------------------------------------------

    #[Test]
    public function the_cost_route_publishes_three_keys_and_no_total(): void
    {
        $entity = $this->entity();
        $this->cost($entity, LegalCostVocabulary::INCURRED, '1200.000000', incurredOn: now()->subMonth()->toDateString());
        $this->cost($entity, LegalCostVocabulary::COMMITTED, '4500.000000', dueOn: now()->addMonths(2)->toDateString());

        $response = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ]))->getJson('/api/v1/legal/entities/'.$entity->id.'/legal-costs');

        $response->assertOk();
        $response->assertJsonPath('data.currency', 'KWD');
        $response->assertJsonPath('data.incurred.state', Metric::OK);
        $response->assertJsonPath('data.committed.state', Metric::OK);

        $data = $response->json('data');

        self::assertArrayNotHasKey('total', $data);
        self::assertArrayHasKey('forecast', $data);
        self::assertNotSame(
            $data['incurred']['value'],
            $data['committed']['value'],
            'The two recorded figures were serialised as the same number.',
        );

        // One month of history is not a history. Unavailable with its own reason, never a forecast
        // of nothing — which on a tile beside two real amounts would read as "no further cost".
        $response->assertJsonPath('data.forecast.state', Metric::UNAVAILABLE);
        $response->assertJsonPath('data.forecast.reason', Unavailable::INSUFFICIENT_HISTORY);
    }

    #[Test]
    public function the_cost_route_is_closed_without_the_financial_exposure_key(): void
    {
        $entity = $this->entity();

        $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/entities/'.$entity->id.'/legal-costs')
            ->assertForbidden();
    }

    #[Test]
    public function an_entity_whose_books_disagree_on_a_currency_reports_that_rather_than_a_figure(): void
    {
        /*
         * The honest state §35 asks for, in the one shape that is actually reachable: `LegalEntityScope`
         * needs a verified company link to reach an entity at all, so "no books" cannot arrive over
         * HTTP — but two verified links whose companies keep their books in different currencies can,
         * and that entity has no single currency to report a cost in. Picking one would publish a
         * figure about neither set of books.
         */
        $jurisdiction = $this->jurisdiction();
        [, $kuwaiti, $emirati] = $this->seedCompanies();
        $this->company = $kuwaiti;

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Two Sets Of Books',
            'country_code' => 'KW',
            'jurisdiction_id' => $jurisdiction->id,
        ]);

        foreach ([$kuwaiti, $emirati] as $company) {
            LegalEntityCompany::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id,
                'company_id' => $company->id,
                'odoo_connection_id' => $company->odoo_connection_id,
                'link_state' => LegalEntityCompany::VERIFIED,
                'verified_by' => $this->userWith([], [], true)->id,
                'verified_at' => now(),
            ]);
        }

        $reader = $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ], [(int) $kuwaiti->id, (int) $emirati->id]);

        $response = $this->actingAs($reader)
            ->getJson('/api/v1/legal/entities/'.$entity->id.'/legal-costs');

        $response->assertOk();
        $response->assertJsonPath('data.currency', null);
        $response->assertJsonPath('data.incurred', null);
        $response->assertJsonPath('data.committed', null);
        $response->assertJsonPath('data.forecast', null);
        // Both links are verified, and the answer says so: what is missing is one currency, and not the books.
        self::assertStringContainsString('its companies do not agree on one', (string) $response->json('meta.reason'));
        self::assertStringContainsString('ولا تتفق شركاته على واحدة', (string) $response->json('meta.reason_ar'));
    }

    // -----------------------------------------------------------------------------------
    // The Control Tower's own three keys, over HTTP
    // -----------------------------------------------------------------------------------

    #[Test]
    public function the_control_tower_route_publishes_the_two_new_figures_separately(): void
    {
        $entity = $this->entity();

        foreach (range(1, 12) as $month) {
            $this->cost(
                $entity,
                LegalCostVocabulary::INCURRED,
                '500.000000',
                incurredOn: BusinessTime::today()->startOfMonth()->subMonths($month)->addDays(5)->toDateString(),
                nth: $month,
            );
        }

        $response = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ]))->getJson('/api/v1/legal/control-tower');

        $response->assertOk();
        $response->assertJsonPath('data.figures.legal_cost_incurred.state', Metric::OK);
        $response->assertJsonPath('data.figures.legal_cost_forecast.state', Metric::ESTIMATED);
        $response->assertJsonPath('data.figures.legal_cost_forecast.meta.horizon_months', 3);
        $response->assertJsonPath('data.figures.critical_legal_risks.state', Metric::OK);
        $response->assertJsonPath('data.figures.critical_legal_risks.value', 0);

        $figures = $response->json('data.figures');

        self::assertArrayNotHasKey('legal_cost_total', $figures);
        self::assertNotSame('', trim((string) $response->json('meta.legal_cost_note')));
    }

    #[Test]
    public function the_control_tower_withholds_all_three_cost_keys_by_name(): void
    {
        $entity = $this->entity();
        $this->cost($entity, LegalCostVocabulary::INCURRED, '1200.000000', incurredOn: now()->subMonth()->toDateString());

        $response = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/control-tower');

        $response->assertOk();

        foreach (['legal_cost_incurred', 'legal_cost_committed', 'legal_cost_forecast'] as $key) {
            $response->assertJsonPath('data.figures.'.$key.'.state', Metric::UNAVAILABLE);
            $response->assertJsonPath('data.figures.'.$key.'.reason', Unavailable::NOT_PERMITTED);
            $response->assertJsonPath('data.figures.'.$key.'.value', null);
        }

        // Not money, so the key does not reach it.
        $response->assertJsonPath('data.figures.critical_legal_risks.state', Metric::OK);
    }

    // -----------------------------------------------------------------------------------
    // Fixtures
    // -----------------------------------------------------------------------------------

    private ?Company $company = null;

    /** @param list<string> $permissions */
    private function reader(array $permissions, ?Company $company = null): User
    {
        $company ??= $this->company;

        $this->seedPermissions();

        return $this->userWith(
            $permissions,
            $company === null ? [] : [(int) $company->id],
        );
    }

    private function cost(
        LegalEntity $entity,
        string $state,
        string $amount,
        ?string $incurredOn = null,
        ?string $dueOn = null,
        int $nth = 0,
    ): LegalCost {
        /** @var LegalCost $cost */
        $cost = LegalCost::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'category' => LegalCostVocabulary::ADVISOR_FEE,
            'state' => $state,
            'amount' => $amount,
            'currency' => 'KWD',
            'period_start' => now()->subYears(2)->toDateString(),
            'period_end' => now()->addYears(2)->toDateString(),
            'incurred_on' => $incurredOn,
            'due_on' => $dueOn,
            'reference' => 'SYNTH-ADV-'.$entity->id.'-'.$state.'-'.$nth,
            'description' => 'Synthetic advisory fee recorded for a test.',
            'description_ar' => 'أتعاب استشارية اختبارية مسجلة لغرض الاختبار.',
            'recorded_at' => now(),
        ]);

        return $cost;
    }

    private function registration(LegalEntity $entity, string $kind): LegalEntityRegistration
    {
        /** @var LegalEntityRegistration $registration */
        $registration = LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $entity->jurisdiction_id,
            'kind' => $kind,
            'number' => strtoupper($kind).'-SYNTH-'.$entity->id,
            'status' => 'active',
            'registered_on' => '2026-01-01',
            'effective_from' => '2026-01-01',
            'created_by' => $this->userWith([], [], true)->id,
        ]);

        return $registration;
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'KW'],
            [
                'level' => 'country',
                'country_code' => 'KW',
                'name' => 'Kuwait',
                'name_ar' => 'الكويت',
                'timezone' => 'Asia/Kuwait',
                'coverage_status' => 'active',
            ],
        );

        return $jurisdiction;
    }

    private function entity(): LegalEntity
    {
        [, $company] = $this->seedCompanies();
        $this->company = $company;

        return $this->linkedEntity($company, 'Premier Synthetic Holding', $this->jurisdiction());
    }

    private function linkedEntity(Company $company, string $name, Jurisdiction $jurisdiction): LegalEntity
    {
        $this->company ??= $company;

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) $jurisdiction->country_code,
            'jurisdiction_id' => $jurisdiction->id,
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }
}

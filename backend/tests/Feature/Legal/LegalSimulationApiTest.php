<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\LegalScenarioVersion;
use App\Domain\Legal\Simulation\SimulationGuard;
use App\Models\AuditLog;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\WhatIfScenario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * §20's simulator on the wire — V4 R20.1, R20.2, R20.3, R20.17, R20.23, R20.25, R20.26.
 *
 * What these cases hold, beyond the engines already tested: that a §20 scenario is a row of the
 * table the finance simulator already owns rather than a second store; that a reader may open the
 * legal half of a growth scenario without being shown this business's revenue; that a scenario
 * nobody shared answers 404 and not 403; and that an answer computed under rules since withdrawn is
 * refused rather than quietly recomputed under their successors.
 */
final class LegalSimulationApiTest extends TestCase
{
    use RefreshDatabase, SupersedesAnApprovedRule;

    private const AS_OF = '2026-06-15';

    private Jurisdiction $jurisdiction;

    /** @var list<int> */
    private array $companyIds = [];

    private ?User $writer = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->companyIds = [(int) $first->id, (int) $second->id];

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    // ───────────────────────────────── R20.2: the catalogue ──────────────────────────────────

    #[Test]
    public function the_scenario_catalogue_is_served_to_any_reader_of_the_centre(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/legal/simulation-types');

        $response->assertOk();

        self::assertCount(count(LegalScenarioType::ALL), $response->json('data'));
        self::assertSame(LegalScenarioVersion::CURRENT, $response->json('meta.definition_version'));

        // Keyed by type, so a client can look one up without scanning: the shape the expansion
        // dimension catalogue already serves.
        self::assertSame(LegalScenarioType::ALL, array_keys($response->json('data')));

        $modelled = array_filter($response->json('data'), fn (array $row): bool => $row['modelled'] === true);
        self::assertCount(12, $modelled);
        self::assertSame(LegalScenarioType::MODELLED, array_keys($modelled));

        // Every input of every type is served with its name in both languages, so that two clients
        // and the list of assumptions beside an answer call one thing by one name.
        foreach ($response->json('meta.fields') as $type => $fields) {
            foreach (array_keys($fields) as $field) {
                $label = $response->json('meta.field_labels.'.$field);
                self::assertNotSame('', trim((string) ($label['en'] ?? '')), $type.'.'.$field.' has no name');
                self::assertNotSame('', trim((string) ($label['ar'] ?? '')), $type.'.'.$field.' has no Arabic name');
            }
        }

        foreach ($response->json('data') as $type => $row) {
            if ($row['modelled'] === false) {
                self::assertNotSame('', trim((string) $row['reason']), $type.' says nothing');
                self::assertNotSame('', trim((string) $row['reason_ar']), $type.' says nothing in Arabic');
            }
        }
    }

    #[Test]
    public function the_catalogue_is_closed_to_a_reader_without_the_centre(): void
    {
        $this->actingAs($this->userWith([], $this->companyIds))
            ->getJson('/api/v1/legal/simulation-types')
            ->assertForbidden();
    }

    // ────────────────────────── R20.23 and R20.26: saving a question ─────────────────────────

    #[Test]
    public function a_scenario_is_saved_listed_and_read_back(): void
    {
        $writer = $this->writer();

        $created = $this->actingAs($writer)->postJson('/api/v1/legal/simulations', $this->payload());

        $created->assertCreated();
        self::assertSame(LegalScenarioType::THRESHOLD_CROSSING, $created->json('data.scenario_type'));
        self::assertSame(LegalScenarioVersion::CURRENT, $created->json('data.definition_version'));
        self::assertFalse($created->json('data.is_a_decided_outcome'));
        self::assertFalse($created->json('data.is_a_compliance_status'));

        $id = (int) $created->json('data.id');

        // The same table the finance simulator saves to, carrying both halves of the row.
        $row = WhatIfScenario::query()->findOrFail($id);
        self::assertNotNull($row->definition, 'the financial half of the row is empty');
        self::assertNotNull($row->legal_definition);

        $this->actingAs($writer)->getJson('/api/v1/legal/simulations')->assertOk()->assertJsonCount(1, 'data');

        $this->actingAs($writer)->getJson('/api/v1/legal/simulations/'.$id)
            ->assertOk()
            ->assertJsonPath('data.runnable', true)
            ->assertJsonPath('data.problems', []);
    }

    #[Test]
    public function a_scenario_type_this_platform_does_not_know_is_refused_by_name(): void
    {
        /*
         * "The selected scenario type is invalid" would tell nobody what to do next. The refusal
         * names what was asked for and lists what may be.
         */
        $response = $this->actingAs($this->writer())->postJson('/api/v1/legal/simulations', [
            ...$this->payload(),
            'scenario_type' => 'sell_the_company',
        ]);

        $response->assertStatus(422);
        self::assertSame('a_scenario_type_is_not_declared', $response->json('refusal.code'));
        self::assertStringContainsString('sell_the_company', (string) $response->json('refusal.en'));
        self::assertStringContainsString('sell_the_company', (string) $response->json('refusal.ar'));

        self::assertSame(0, WhatIfScenario::query()->whereNotNull('legal_scenario_type')->count());
    }

    #[Test]
    public function a_scenario_describing_an_unlawful_act_is_refused_and_never_stored(): void
    {
        $writer = $this->writer();

        $response = $this->actingAs($writer)->postJson('/api/v1/legal/simulations', [
            ...$this->payload(),
            'name' => 'Split the business to stay under the limit',
        ]);

        $response->assertStatus(422);
        self::assertSame('refused', $response->json('error'));
        self::assertSame(SimulationGuard::UNDER_DECLARATION, $response->json('refusals.0.class'));
        self::assertFalse($response->json('is_certified_lawful'));
        self::assertNotSame('', trim((string) $response->json('message_ar')));

        // Refused before the write, so there is no row to later rename innocently.
        self::assertSame(0, WhatIfScenario::query()->count());
        self::assertSame(1, AuditLog::query()->where('action', SimulationGuard::REFUSED)->count());
    }

    /**
     * The engine refuses each of these when it reads the row back, and by then its author has gone.
     *
     * @param  list<array{lever: string, change_percent: string}>  $assumptions
     */
    #[Test]
    #[TestWith([[], 'supposes_nothing', 'Say what would change'])]
    #[TestWith([[['lever' => 'selling_price', 'change_percent' => '5']], 'a_price_change_says_nothing_about_volume', 'needs a sales volume beside it'])]
    public function a_sales_scenario_that_could_never_be_answered_is_refused_before_it_is_kept(array $assumptions, string $code, string $says): void
    {
        $refused = $this->actingAs($this->writer())->postJson('/api/v1/legal/simulations', [
            ...$this->payload(),
            'scenario_type' => LegalScenarioType::SALES_GROWTH,
            'legal_definition' => ['as_of' => self::AS_OF, 'jurisdiction_ids' => [(int) $this->jurisdiction->id]],
            'assumptions' => $assumptions,
        ]);

        $refused->assertUnprocessable()->assertJsonPath('problems', [$code]);
        self::assertStringContainsString($says, (string) $refused->json('details.0.en'));
        self::assertSame(0, WhatIfScenario::query()->count());
    }

    #[Test]
    public function every_refusal_to_keep_a_scenario_says_why_in_both_languages(): void
    {
        $payload = $this->payload();
        unset($payload['legal_definition']['supposed_turnover'], $payload['legal_definition']['currency']);
        WhatIfScenario::query()->create([
            'user_id' => $this->writer()->id,
            'name' => $payload['name'],
            'definition' => [],
            'definition_version' => WhatIfScenario::DEFINITION_VERSION,
        ]);

        $refused = $this->actingAs($this->writer())->postJson('/api/v1/legal/simulations', [...$payload, 'legal_entity_id' => 990]);

        $refused->assertUnprocessable();

        // Two inputs are missing, and each is named: one code, two sentences.
        self::assertSame(
            ['a_required_input_is_missing', 'legal_entity_not_found', 'name_is_taken_by_a_finance_scenario'],
            $refused->json('problems'),
        );
        self::assertCount(4, $refused->json('details'));

        foreach ($refused->json('details') as $sentence) {
            self::assertStringNotContainsString('_', $sentence['en']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $sentence['ar']);
        }
    }

    #[Test]
    public function saving_a_scenario_costs_more_than_reading_one(): void
    {
        $this->actingAs($this->reader())
            ->postJson('/api/v1/legal/simulations', $this->payload())
            ->assertForbidden();
    }

    // ───────────────────────────── R20.3 and R20.17: the answer ──────────────────────────────

    #[Test]
    public function the_outcome_answers_from_the_rules_in_force_and_records_what_it_read(): void
    {
        $writer = $this->writer();
        $threshold = $this->threshold('375000');

        $id = (int) $this->actingAs($writer)
            ->postJson('/api/v1/legal/simulations', $this->payload())->json('data.id');

        $response = $this->actingAs($writer)->getJson('/api/v1/legal/simulations/'.$id.'/outcome');

        $response->assertOk();
        self::assertFalse($response->json('meta.is_a_decided_outcome'));
        self::assertFalse($response->json('meta.is_a_compliance_status'));
        self::assertTrue($response->json('data.legal_impact.0.crossed'));
        self::assertSame((int) $threshold->id, $response->json('data.legal_impact.0.rule_version_id'));

        // The rule version the answer rested on, recorded on the scenario — which is what makes the
        // next read able to refuse rather than answer under a successor.
        $row = WhatIfScenario::query()->findOrFail($id);
        self::assertSame([(int) $threshold->id], $row->pinned_rule_versions);
        self::assertNotNull($row->last_run_at);

        // And the figures are not served raw: the response carries the simulated basis, which is
        // what the clients badge.
        self::assertStringContainsString('Simulated', (string) $response->json('data.basis'));
        self::assertNotSame('', trim((string) $response->json('data.basis_ar')));
    }

    #[Test]
    public function an_answer_whose_rule_has_since_been_withdrawn_is_refused_with_the_reason(): void
    {
        /*
         * The central case of this workstream, through the wire this time. A successor rule may set
         * a different limit; recomputing under it would change the owner's answer under the same
         * heading, and they would read the difference as a change in their own business.
         */
        $writer = $this->writer();
        $original = $this->threshold('375000');

        $id = (int) $this->actingAs($writer)
            ->postJson('/api/v1/legal/simulations', $this->payload())->json('data.id');

        $this->actingAs($writer)->getJson('/api/v1/legal/simulations/'.$id.'/outcome')->assertOk();

        $this->supersede($original, '500000');

        $refused = $this->actingAs($writer)->getJson('/api/v1/legal/simulations/'.$id.'/outcome');

        $refused->assertStatus(422);
        self::assertSame(
            'a_pinned_rule_version_is_no_longer_in_force',
            $refused->json('problems.0.code'),
        );
        self::assertSame('vat.registration', $refused->json('problems.0.rules.0.rule_key'));
        self::assertStringContainsString((string) $original->rule?->title, (string) $refused->json('problems.0.en'));
        self::assertNotSame('', trim((string) $refused->json('problems.0.ar')));

        // The scenario is still readable and still says why, so this is a thing to re-examine
        // rather than a thing that has vanished.
        $this->actingAs($writer)->getJson('/api/v1/legal/simulations/'.$id)
            ->assertOk()
            ->assertJsonPath('data.runnable', false);
    }

    #[Test]
    public function a_growth_scenario_opens_for_a_legal_reader_with_the_revenue_withheld(): void
    {
        /*
         * R20.11 crossed with §5's figure-by-figure guarding. A statutory limit is public legal
         * knowledge; this business's revenue is not. A reader holding the centre and not finance
         * therefore gets the limits and a named withholding, not a closed door and not a nought.
         */
        $this->threshold('375000');

        $id = (int) $this->actingAs($this->writer())->postJson('/api/v1/legal/simulations', [
            ...$this->payload(),
            'scenario_type' => LegalScenarioType::SALES_GROWTH,
            'legal_definition' => ['as_of' => self::AS_OF, 'jurisdiction_ids' => [(int) $this->jurisdiction->id]],
            'assumptions' => [['lever' => 'sales_volume', 'change_percent' => '20']],
        ])->json('data.id');

        $legalOnly = $this->userWith([Permissions::LEGAL_VIEW], $this->companyIds);
        WhatIfScenario::query()->findOrFail($id)->forceFill(['shared' => true])->saveQuietly();

        $response = $this->actingAs($legalOnly)->getJson('/api/v1/legal/simulations/'.$id.'/outcome');

        $response->assertOk();
        self::assertSame('not_permitted', $response->json('data.financial.revenue.reason'));
        self::assertNull($response->json('data.financial.revenue.value'));
        self::assertStringContainsString('your role does not show you their figures', (string) $response->json('data.financial.revenue.detail'));

        // What was supposed is the question, and a question that is shared is shared whole.
        self::assertSame(
            [['sales_volume', 'change', '20'], ['period', 'period', $response->json('data.assumptions.1.value')]],
            array_map(static fn (array $one): array => [$one['input'], $one['kind'], $one['value']], $response->json('data.assumptions')),
        );
        self::assertSame(['from', 'to'], array_keys($response->json('data.assumptions.1.value')));

        // The tax on a profit nobody may see is withheld for that reason, and for no other.
        self::assertSame('not_permitted', $response->json('data.tax.liability.reason'));

        // The legal half still answered: the limit is there, and the comparison honestly says it
        // could not be made rather than reporting the business under the limit.
        self::assertNotNull($response->json('data.legal_impact.0.rule_version_id'));
        self::assertNull($response->json('data.legal_impact.0.crossed'));
    }

    #[Test]
    public function a_scenario_the_reader_may_not_open_answers_404_and_not_403(): void
    {
        $id = (int) $this->actingAs($this->writer())
            ->postJson('/api/v1/legal/simulations', $this->payload())->json('data.id');

        $stranger = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES],
            $this->companyIds,
        );

        $this->actingAs($stranger)->getJson('/api/v1/legal/simulations/'.$id)->assertNotFound();
        $this->actingAs($stranger)->getJson('/api/v1/legal/simulations/'.$id.'/outcome')->assertNotFound();
        $this->actingAs($stranger)->postJson('/api/v1/legal/simulations/'.$id.'/approval')->assertNotFound();

        // And a finance scenario is not reachable through the legal routes at all: these routes see
        // only rows carrying a legal half.
        $finance = WhatIfScenario::query()->create([
            'user_id' => $this->writer()->id,
            'name' => 'A purely financial supposition',
            'shared' => true,
            'definition' => ['version' => 1, 'assumptions' => [], 'range' => [], 'currency' => null],
        ]);

        $this->actingAs($this->writer())->getJson('/api/v1/legal/simulations/'.$finance->id)->assertNotFound();
    }

    // ───────────────────────────────── R20.25: adoption ──────────────────────────────────────

    #[Test]
    public function a_plan_is_put_up_for_a_decision_and_is_not_decided_here(): void
    {
        $this->threshold('375000');

        $id = (int) $this->actingAs($this->writer())
            ->postJson('/api/v1/legal/simulations', $this->payload())->json('data.id');

        $response = $this->actingAs($this->writer())->postJson('/api/v1/legal/simulations/'.$id.'/approval');

        $response->assertCreated();
        self::assertSame('legal.planning_scenario.approve', $response->json('data.operation'));
        self::assertNotSame('', (string) $response->json('data.payload_digest'));
        self::assertStringContainsString('not a finding that the law agrees', (string) $response->json('data.note'));

        // Asking is not being granted: the scenario is still a draft until somebody decides on the
        // shared approval surface.
        $this->actingAs($this->writer())->getJson('/api/v1/legal/simulations/'.$id)
            ->assertOk()
            ->assertJsonPath('data.planning_status', 'draft');
    }

    // ────────────────────────────────────── fixtures ─────────────────────────────────────────

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'name' => 'Crossing the registration limit next year',
            'description' => 'What registering would require, and what it would cost.',
            'scenario_type' => LegalScenarioType::THRESHOLD_CROSSING,
            'legal_definition' => [
                'as_of' => self::AS_OF,
                'jurisdiction_ids' => [(int) $this->jurisdiction->id],
                'supposed_turnover' => '400000',
                'currency' => 'AED',
            ],
        ];
    }

    private function threshold(string $amount): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::REGISTRATION_THRESHOLD,
            ['amount' => $amount, 'unit' => 'currency:AED', 'measured_over' => 'rolling_12_months'],
            key: 'vat.registration',
            packCode: 'AE.vat',
        );
    }

    private function supersede(LegalRuleVersion $original, string $amount): LegalRuleVersion
    {
        return $this->supersedeApprovedRule($original, [
            'amount' => $amount,
            'unit' => 'currency:AED',
            'measured_over' => 'rolling_12_months',
        ]);
    }

    private function reader(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW], $this->companyIds);
    }

    /**
     * One writer per test, memoised on the instance and not statically.
     *
     * A `static` here would survive into the next test method — the same process, a truncated
     * database — and hand back a User row that no longer exists.
     */
    private function writer(): User
    {
        return $this->writer ??= $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_ENTITIES,
            Permissions::FINANCE_VIEW,
        ], $this->companyIds);
    }
}

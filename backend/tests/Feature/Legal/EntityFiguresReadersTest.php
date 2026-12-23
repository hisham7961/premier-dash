<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Audit\AuditPeriod;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\OwnershipFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Packs\NextVersion;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Models\Company;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\BuildsASale;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * The figures of a legal entity go to whoever holds every company behind them.
 *
 * An entity is reached through any one of its companies, or by being let into it. What its books add
 * up to is of all of them, so either way in would open the books of a company somebody was never
 * given: the total less one's own part is the other part.
 *
 * Here one company of an entity sold 73,511 and bought 52,130, and the other sold 1,204. Every page of
 * the legal centre is opened by somebody who holds only the second one and by somebody who holds
 * neither, and none may say what the first one did, whole or as part of a sum.
 */
final class EntityFiguresReadersTest extends TestCase
{
    use AsksAScenario, BuildsASale, RefreshDatabase;

    /** What the withheld company did, what it did together with the other, the tax on each, and its name. */
    private const TELLTALE = ['73511', '74715', '7351.1', '7471.5', '7219.3', '7339.7', '52130', '5213', 'Unreachable Company'];

    private Jurisdiction $place;

    private LegalEntity $entity;

    private Company $withheld;

    private Company $held;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-20 09:00:00');
        $this->seedPermissions();
        [, $this->withheld, $this->held] = $this->seedCompanies();
        $this->withheld->forceFill(['name' => 'Unreachable Company'])->save();
        $this->held->forceFill(['name' => 'Held Company', 'currency_code' => 'KWD'])->save();
        $this->owner = $this->userWith([], [], true);

        $this->place = $this->place('KW', 'Kuwait');
        $this->entity = $this->entityIn('Fixture Trading Co', $this->place, (int) $this->withheld->id, 'KWD');
        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->held->id, 'odoo_connection_id' => $this->held->odoo_connection_id,
            'link_state' => 'verified', 'verified_by' => $this->owner->id, 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $this->entity->id);

        $this->pack($this->place, 'value_added_tax', [
            'vat.standard' => [RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'vat']],
            'vat.registration' => [RuleOutcome::REGISTRATION_THRESHOLD, [
                'amount' => '75000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months', 'measures' => DerivedFigure::TURNOVER,
            ]],
        ]);

        $in = (int) $this->withheld->odoo_connection_id;
        // A little less tax than the rule comes to, so that looking back over the books finds something.
        $this->aSale($in, (int) $this->withheld->id, 'out_invoice', '73511.000', '7219.300', date: '2026-05-10');
        $this->aSale($in, (int) $this->withheld->id, 'in_invoice', '52130.000', '5213.000', date: '2026-05-12');
        $this->aSale($in, (int) $this->held->id, 'out_invoice', '1204.000', '120.400', date: '2026-05-11');
        $this->readBack($in);
    }

    /** @return array<string, array{0: bool}> */
    public static function whoMayNot(): array
    {
        return ['somebody who holds one of its companies' => [true], 'somebody let into the entity itself' => [false]];
    }

    #[Test]
    #[DataProvider('whoMayNot')]
    public function no_page_of_the_legal_centre_says_what_a_company_somebody_does_not_hold_did(bool $holdsOne): void
    {
        $reader = $this->reader($holdsOne);
        $said = [];
        $asked = 0;

        foreach ($this->addresses() as $name => $address) {
            $answer = $this->actingAs($reader)->getJson($address);
            $asked += $answer->status() < 400 ? 1 : 0;

            foreach ($this->toldIn((string) $answer->getContent()) as $figure) {
                $said[] = $name.' says '.$figure;
            }
        }

        self::assertSame([], $said);
        self::assertGreaterThan(90, $asked, 'Most of these addresses are meant to answer.');
    }

    /** The same addresses, so that the pages above are silent and not empty. */
    #[Test]
    public function whoever_holds_both_companies_reads_the_figures_of_both(): void
    {
        $reader = $this->userWith(DB::table('permissions')->pluck('key')->all(), [(int) $this->withheld->id, (int) $this->held->id]);

        foreach ([$this->owner, $reader] as $person) {
            $this->startOver();
            $told = array_filter(array_map(fn (string $address): array => $this->toldIn((string) $this->actingAs($person)->getJson($address)->getContent()), $this->addresses()));

            self::assertContains('74715', $told['api.v1.legal.entities.thresholds']);
            self::assertContains('74715', $told['api.v1.legal.entities.thresholds.forecast']);
            self::assertContains('7471.5', $told['api.v1.legal.entities.tax-position']);
            self::assertContains('52130', $told['api.v1.legal.entities.other-taxes']);
            self::assertContains('74715', $told['api.v1.legal.entities.twin']);
            self::assertContains('Unreachable Company', $told['api.v1.legal.entities.show']);
        }
    }

    /** What is withheld is said to be, and what is public law or one's own is still shown. */
    #[Test]
    #[DataProvider('whoMayNot')]
    public function what_is_kept_back_says_so_and_is_never_shown_as_nought(bool $holdsOne): void
    {
        $reader = $this->actingAs($this->reader($holdsOne));
        $at = '/api/v1/legal/entities/'.$this->entity->id;
        $asked = '?companies=all&entities=all&from=2026-04-01&to=2026-06-30';

        $tax = $reader->getJson($at.'/tax-position'.$asked)->assertOk();
        self::assertSame([[Metric::UNAVAILABLE, Unavailable::NOT_PERMITTED, null]], array_values(array_unique(array_map(
            static fn (array $figure): array => [$figure['state'], $figure['reason'], $figure['value']], $tax->json('data.figures'),
        ), SORT_REGULAR)));
        $tax->assertJsonPath('data.classification.state', 'not_permitted')->assertJsonPath('data.classification.shapes', []);
        // How many kinds of sale there were, and which of them no rule settled, says what was sold.
        self::assertSame([null], array_values(array_unique(Arr::only($tax->json('data.basis'), [
            'sale_shapes', 'sale_shapes_decided', 'sale_shapes_decided_without_a_value', 'sale_shapes_relieved', 'sale_shapes_undecided', 'undecided_by_reason',
        ]), SORT_REGULAR)));
        self::assertSame([Unavailable::NOT_PERMITTED], array_column(array_filter(
            $tax->json('data.missing_data'), static fn (array $item): bool => $item['what'] === 'books',
        ), 'reason'));

        // The limit is public law. How near the business is to it is not.
        $limit = $reader->getJson($at.'/thresholds'.$asked)->assertOk()->assertJsonPath('meta.may_read_figures', false)->json('data.thresholds.0');
        self::assertSame(['75000', Unavailable::NOT_PERMITTED, null, null], [$limit['amount'], $limit['figure']['reason'], $limit['crossed'], $limit['headroom']]);
        $reader->getJson($at.'/thresholds/forecast'.$asked)->assertForbidden();

        $reader->getJson($at.'/other-taxes'.$asked)->assertOk();

        // One's own invoices are counted, and the rest are not counted as if they were none.
        $invoices = $reader->getJson($at.'/invoice-readiness'.$asked)->assertOk();
        self::assertSame($holdsOne ? 1 : null, $invoices->json('data.checked'));
        self::assertSame($holdsOne ? 1 : 2, $invoices->json('data.withheld_companies'));
        self::assertSame($holdsOne ? ['Held Company'] : [], array_values(array_unique(array_column(array_column($invoices->json('data.invoices.data'), 'company'), 'name'))));

        // The entity is theirs to open. What its other companies are called is not theirs to read.
        $names = array_column($reader->getJson($at.'?companies=all&entities=all')->assertOk()->json('data.company_links'), 'company_name');
        self::assertEqualsCanonicalizing([null, $holdsOne ? 'Held Company' : null], $names);
    }

    /** The look back over an entity's years adds up every company, and is kept for others to read. */
    #[Test]
    #[DataProvider('whoMayNot')]
    public function a_look_back_is_begun_and_its_figures_are_read_by_whoever_holds_every_company(bool $holdsOne): void
    {
        $runs = '/api/v1/legal/entities/'.$this->entity->id.'/audit-runs';
        $may = ['frequency' => AuditPeriod::MONTH, 'from' => '2026-05-01', 'to' => '2026-05-31'];
        $scope = '?companies=all&entities=all';
        $run = (int) $this->actingAs($this->owner)->postJson($runs.$scope, $may)->assertCreated()->json('data.id');
        $whole = $this->getJson($runs.'/'.$run.$scope)->assertOk()->assertJsonPath('meta.may.run', true);
        self::assertContains('ok', array_column($whole->json('data.findings'), 'figures_state'));
        self::assertNotSame([], $this->toldIn((string) $whole->getContent()), 'the fixture is meant to find something in the books');

        $this->startOver();
        $reader = $this->actingAs($this->reader($holdsOne));
        $before = DB::table('legal_audit_runs')->count();

        $reader->postJson($runs.$scope, $may)->assertForbidden()->assertJsonPath('details.0.code', 'not_every_company_is_open');
        $reader->postJson($runs.'/'.$run.'/passes'.$scope)->assertForbidden();
        self::assertSame($before, DB::table('legal_audit_runs')->count());

        $part = $reader->getJson($runs.'/'.$run.$scope)->assertOk()->assertJsonPath('meta.may.run', false)
            ->assertJsonPath('data.withheld.0.needs', 'every_company_of_the_entity');
        self::assertSame(['not_permitted'], array_values(array_unique(array_column($part->json('data.findings'), 'figures_state'))));
        self::assertSame([null], array_values(array_unique(array_column($part->json('data.findings'), 'figures'), SORT_REGULAR)));
        self::assertSame([], $this->toldIn((string) $part->getContent()));
    }

    /**
     * What a rule says of an entity does not depend on who asked for it to be worked out.
     *
     * The rule reads the turnover the reader may not. The answer is the entity's and is told; what
     * it rested on is masked, in the page and in the row.
     */
    #[Test]
    public function a_duty_is_answered_the_same_whoever_asks_and_its_trace_keeps_the_figure(): void
    {
        $this->pack($this->place, 'corporate_tax', ['report.of.large.businesses' => [
            RuleOutcome::FILING_REQUIREMENT, ['form' => 'F-1', 'frequency' => 'year'],
            ['compare' => ['input' => 'sold', 'op' => '>=', 'value' => '70000']],
            ['sold' => ['type' => 'decimal', 'source' => 'derived', 'derived_key' => DerivedFigure::TURNOVER, 'period' => 'rolling_12_months', 'unit' => 'currency:KWD']],
        ]]);

        $answers = [];

        foreach (['nobody' => null, 'owner' => $this->owner, 'one company' => $this->reader(true), 'let in' => $this->reader(false)] as $who => $asking) {
            $this->startOver();
            // As in a request whose work is done before it is answered: the person asking is still there.
            $this->app->make(CompanyContext::class)->resolve($asking);
            $this->app->make(LegalEntityContext::class)->runOnly(
                (int) $this->entity->id, fn () => $this->app->make(ObligationEngine::class)->evaluateEntity($this->entity),
            );
            $duty = LegalObligation::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->entity->id)->where('topic', 'corporate_tax')->sole();
            $answers[$who] = [$duty->applicability, $duty->applicability_reason['trace']['evidence'] ?? null];
        }

        self::assertSame([['yes', LegalFactKey::MASK]], array_values(array_unique($answers, SORT_REGULAR)));
        self::assertStringNotContainsString('74715', DB::table('legal_obligations')->get()->toJson().DB::table('legal_obligation_contributions')->get()->toJson());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: string, 4: string|null}> what is asked, how, what is so, what is not, and what the reader lacks */
    public static function whatADraftMayAsk(): array
    {
        $sold = ['type' => 'decimal', 'source' => 'derived', 'derived_key' => DerivedFigure::TURNOVER, 'period' => 'rolling_12_months', 'unit' => 'currency:KWD'];

        return [
            'what both companies sold, by somebody who holds one' => [$sold, '>=', '74715', '74716', null],
            'what they sold, by somebody who may not see finance' => [$sold, '>=', '74715', '74716', Permissions::FINANCE_VIEW],
            'who holds the entity' => [['type' => 'string', 'source' => 'fact', 'fact_key' => LegalFactKey::SHAREHOLDER], '=', 'Invented Holder', 'Another Holder', Permissions::LEGAL_VIEW_SENSITIVE_PARTIES],
            'how much is held from abroad' => [[
                'type' => 'decimal', 'source' => 'derived', 'derived_key' => OwnershipFigure::HELD_ABROAD, 'unit' => OwnershipFigure::UNIT,
            ], '>=', '100', '101', Permissions::LEGAL_VIEW_SENSITIVE_PARTIES],
        ];
    }

    /**
     * Whoever writes a draft writes its limit, and may ask what it would change as often as they like.
     *
     * If the answer turned with the limit, a few questions would spell out what the closed company
     * sold, and a list of names would find a holder.
     *
     * @param  array<string, mixed>  $asks
     */
    #[Test]
    #[DataProvider('whatADraftMayAsk')]
    public function a_draft_reworded_until_its_answer_turns_tells_nobody_what_they_may_not_read(array $asks, string $op, string $is, string $isNot, ?string $lacks): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::SHAREHOLDER, 'value' => ['name' => 'Invented Holder', 'percentage' => '100', 'country' => 'AE'],
            'provenance' => LegalFactKey::OBSERVED, 'effective_from' => '2026-01-01', 'recorded_at' => now(),
        ]);
        $reader = $lacks === null ? $this->reader(true) : $this->userWith(
            DB::table('permissions')->where('key', '!=', $lacks)->pluck('key')->all(), [(int) $this->withheld->id, (int) $this->held->id],
        );
        $asking = static fn (string $value): array => ['compare' => ['input' => 'asked', 'op' => $op, 'value' => $value]];
        $draft = $this->approvedRule(
            $this->place, RuleOutcome::FILING_REQUIREMENT, ['form' => 'F-1', 'frequency' => 'year'], key: 'a.draft', packCode: 'KW.corporate_tax',
            topic: 'corporate_tax', expression: $asking($is), inputs: ['asked' => $asks], activate: false, publish: false,
        );
        $told = [];

        foreach (['so' => $is, 'not so' => $isNot] as $which => $value) {
            [, $problems] = $this->app->make(LegalRuleRegistry::class)->reviseVersion($draft->fresh(), ['expression' => $asking($value)]);
            self::assertSame([], $problems);

            foreach (['owner' => $this->owner, 'reader' => $reader] as $who => $person) {
                $told[$who][$which] = $this->whatWouldChange($draft, $person);
            }
        }

        self::assertSame(['begins'], array_column(array_column($told['owner']['so'], 'move'), 'code'));
        self::assertSame([], $told['owner']['not so'], 'the two wordings are meant to differ for whoever may read what they ask');

        self::assertSame($told['reader']['so'], $told['reader']['not so']);
        self::assertSame(['withheld'], array_column(array_column($told['reader']['so'], 'move'), 'code'));
        self::assertCount(1, $told['reader']['so'][0]['withheld']);
        // It is on record, so nobody is told that it is not.
        self::assertSame([], $told['reader']['so'][0]['missing']);
    }

    /** The duties say already how the rule in force is answered, and nobody chose its question. */
    #[Test]
    public function a_draft_that_asks_what_the_rule_in_force_asks_is_answered_as_that_one_is(): void
    {
        $live = $this->pack($this->place, 'corporate_tax', ['report.of.large.businesses' => [
            RuleOutcome::FILING_REQUIREMENT, ['form' => 'F-1', 'frequency' => 'year'],
            ['compare' => ['input' => 'sold', 'op' => '>=', 'value' => '70000']],
            ['sold' => ['type' => 'decimal', 'source' => 'derived', 'derived_key' => DerivedFigure::TURNOVER, 'period' => 'rolling_12_months', 'unit' => 'currency:KWD']],
        ]])['report.of.large.businesses'];
        [$next, $problems] = $this->app->make(NextVersion::class)->from($live->packVersion, ['version_label' => '2027.01', 'effective_from' => '2027-01-01'], $this->ruleCurator());
        self::assertSame([], $problems);
        $draft = $next->ruleVersions()->sole();

        self::assertSame([], $this->whatWouldChange($draft, $this->reader(true)));

        [, $problems] = $this->app->make(LegalRuleRegistry::class)->reviseVersion($draft, ['outcome' => ['form' => 'F-2', 'frequency' => 'year']]);
        self::assertSame([], $problems);
        self::assertSame(['on_other_terms'], array_column(array_column($this->whatWouldChange($draft, $this->reader(true)), 'move'), 'code'));
    }

    /** @return list<array<string, mixed>> the duties of this entity a draft would move, as one person is told */
    private function whatWouldChange(LegalRuleVersion $draft, User $asking): array
    {
        $this->startOver();
        $pack = CountryPackVersion::query()->findOrFail($draft->country_pack_version_id);

        return $this->actingAs($asking)
            ->getJson('/api/v1/legal/packs/'.$pack->country_pack_id.'/versions/'.$pack->id.'/impact?companies=all&entities='.$this->entity->id)
            ->assertOk()->assertJsonPath('data.looked_at', 1)->json('data.moved.0.duties') ?? [];
    }

    /** The answers are kept with a run, so taking a company away has to reach what was kept. */
    #[Test]
    public function a_kept_run_of_a_scenario_closes_when_one_of_the_companies_is_taken_away(): void
    {
        $planner = $this->planner([(int) $this->withheld->id, (int) $this->held->id]);
        $scope = '?companies=all&entities=all';
        $scenario = $this->saved($planner, LegalScenarioType::SALES_GROWTH, [
            'jurisdiction_ids' => [$this->place->id],
        ], ['legal_entity_id' => $this->entity->id, 'range' => 'custom', 'start' => '2026-01-01', 'end' => '2026-12-31', 'assumptions' => [['lever' => 'sales_volume', 'change_percent' => '10']]], $scope);
        $first = $this->outcomeOf($planner, $scenario, $scope)->assertOk();
        self::assertNotSame([], $this->toldIn((string) $first->getContent()), 'the plan starts from what both companies sold');
        $run = '/api/v1/legal/simulations/'.$scenario.'/runs/'.$first->json('meta.run.id').$scope;
        $this->getJson($run)->assertOk()->assertJsonPath('meta.reproduced_exactly', true);

        $planner->companyAccess()->where('company_id', $this->withheld->id)->delete();
        $this->startOver();

        $closed = $this->actingAs(User::query()->findOrFail($planner->id))->getJson($run)->assertUnprocessable()
            ->assertJsonPath('problems.0.code', 'this_run_rested_on_figures_you_may_no_longer_see');
        self::assertSame([], $this->toldIn((string) $closed->getContent()));
    }

    /** @return array<string, string> route name => an address of it */
    private function addresses(): array
    {
        $found = [];

        foreach (Route::getRoutes() as $route) {
            /** @var RoutingRoute $route */
            $name = (string) $route->getName();

            if (! str_starts_with($name, 'api.v1.legal.') || ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $missing = array_diff($route->parameterNames(), ['entity', 'legalEntity']);

            if ($missing === []) {
                $found[$name] = '/'.strtr($route->uri(), ['{entity}' => (string) $this->entity->id, '{legalEntity}' => (string) $this->entity->id]).'?'.$this->asked();
            }
        }

        return $found;
    }

    private function asked(): string
    {
        return http_build_query([
            'companies' => 'all', 'entities' => 'all', 'entity' => $this->entity->id, 'company_id' => $this->held->id,
            'from' => '2026-04-01', 'to' => '2026-06-30', 'year' => 2026, 'as_of' => '2026-06-20', 'on' => '2026-06-20',
            'jurisdiction_id' => $this->place->id, 'jurisdiction_ids' => [$this->place->id], 'tax_type' => 'vat', 'kind' => 'vat_return', 'q' => 'fixture',
        ]);
    }

    /** @return list<string> */
    private function toldIn(string $answer): array
    {
        $plain = str_replace(',', '', (string) json_encode(json_decode($answer, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return array_values(array_filter(self::TELLTALE, static fn (string $figure): bool => str_contains($plain, $figure)));
    }

    private function reader(bool $holdsOne): User
    {
        $everything = DB::table('permissions')->pluck('key')->all();
        $reader = $this->userWith($everything, $holdsOne ? [(int) $this->held->id] : []);

        if (! $holdsOne) {
            UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $this->entity->id]);
        }

        return $reader;
    }

    /** Another person's request begins with nothing held over from the last one's. */
    private function startOver(): void
    {
        $this->app->forgetScopedInstances();

        foreach (Route::getRoutes() as $route) {
            $route->flushController();
        }
    }

    private function readBack(int $connection): void
    {
        foreach (['invoices', 'invoice_items', 'invoice_taxes', 'accounting_entry_lines', 'sales_orders', 'purchase_orders'] as $step) {
            DB::table('sync_checkpoints')->insert([
                'odoo_connection_id' => $connection, 'model' => 'fixture', 'step_key' => $step, 'backfill_complete' => true,
                'interval_seconds' => 900, 'last_success_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}

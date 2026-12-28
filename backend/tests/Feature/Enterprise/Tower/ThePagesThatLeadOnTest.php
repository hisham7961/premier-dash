<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyIncident;
use App\Models\StrategyKeyResult;
use App\Models\StrategyObjective;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOutcome;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanReading;
use App\Models\StrategyPlanVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\TowerOfTheWorld;
use Tests\TestCase;

final class ThePagesThatLeadOnTest extends TestCase
{
    use RefreshDatabase;
    use TowerOfTheWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTower();
    }

    public function test_an_approved_target_stands_with_what_it_is_now_and_no_plan_is_said_to_be_missing(): void
    {
        self::assertStringContainsString('no approved plan with a target', json_encode($this->page('targets', $this->ownBooks)['gaps']));
        $this->plan($this->ownBooks, StrategyPlan::IN_FORCE, 'Shops opened');
        $this->plan($this->ownBooks, StrategyPlan::DRAFT, 'Shops dreamed of');
        $told = $this->askAgain('targets', $this->ownBooks)->assertOk()->json('data');
        $rows = array_column($told['blocks'], null, 'key')['results']['rows'];
        self::assertCount(1, $rows, 'What nobody approved is no target.');
        self::assertStringContainsString('Shops opened', json_encode($rows));
        self::assertStringContainsString('/strategy/plans/', $rows[0]['link']);
    }

    public function test_an_improvement_names_the_finding_and_the_chance_it_comes_from(): void
    {
        $found = $this->found($this->ownBooks);
        $chance = $this->unattended($this->ownBooks, fn (): StrategyOpportunity => StrategyOpportunity::query()->create(['legal_entity_id' => $this->ownBooks->id, 'key' => str_repeat('b', 64), 'type' => 'market', 'scope' => 'market', 'stage' => 'discover', 'titled' => ['en' => 'Refills in the shop', 'ar' => 'إعادة التعبئة'], 'found_on' => '2026-05-01', 'last_seen_on' => '2026-05-15', 'confidence' => ['level' => 'low', 'because' => []]]));
        $id = $this->begin('Fewer reminders', worth: '30', as: ['links' => [['kind' => 'incident', 'id' => $found->id], ['kind' => 'opportunity', 'id' => $chance->id]]])['id'];
        $links = array_column($this->read($id)['links'], null, 'kind');
        self::assertSame(['Something was found', 'Refills in the shop'], [$links['incident']['name']['text'], $links['opportunity']['name']['text']]);
        self::assertSame(["/strategy/incidents/{$found->id}?entity={$this->ownBooks->id}", "/strategy/pipeline/{$chance->id}?entity={$this->ownBooks->id}"], [$links['incident']['link'], $links['opportunity']['link']]);
    }

    public function test_proposed_approved_carried_out_and_verified_are_apart_and_a_loss_stands_first(): void
    {
        $lost = $this->begin('Campaign tool', 'marketing', '120')['id'];
        $this->carriedOut($lost, '120');
        $this->measured($lost, '20', cost: '50');
        $this->verified($lost, '20', cost: '50')->assertOk();
        $won = $this->begin('Help desk seats', worth: '90')['id'];
        $this->carriedOut($won, '90');
        $this->measured($won, '90');
        $this->verified($won, '90')->assertOk()->assertJsonPath('data.outcome', 'won');
        $only = $this->begin('Parcel boxes', worth: '30')['id'];
        DB::table('enterprise_values')->update(['written_at' => '2026-05-15 10:00:00']);
        $told = $this->page('decisions', $this->ownBooks);
        $steps = array_values(array_filter($told['blocks']['steps']['rows'], static fn (array $one): bool => str_contains(json_encode($one), 'mprovement')));
        self::assertCount(1, $steps);
        $cells = array_map(static fn (mixed $one): mixed => $one['value'] ?? null, $steps[0]['cells']);
        self::assertEquals(['proposed' => 1, 'verified' => 2], array_intersect_key($cells, ['proposed' => 1, 'verified' => 1]), json_encode($cells));
        $came = array_column($told['blocks']['outcomes']['rows'], 'link');
        self::assertStringContainsString('/improvements/'.$lost, $came[0]);
        self::assertStringContainsString('/improvements/'.$won, $came[1]);
        self::assertStringNotContainsString('/improvements/'.$only, json_encode($came));
    }

    public function test_each_decision_of_the_board_stands_at_its_step_or_beside_them_and_its_outcome_as_it_was_judged(): void
    {
        $outcomes = $this->unattended($this->ownBooks, function (): array {
            $its = ['legal_entity_id' => $this->ownBooks->id];
            $of = [];

            foreach ([['in_progress', '2026-05-01'], ['closed', '2026-05-01'], ['closed', '2026-05-02'], ['closed', null], ['rejected', null], ['deferred', null], ['deferred', null], ['outcome_measured', 'better'], ['outcome_measured', 'worse']] as [$state, $as]) {
                $isMeasured = $state === StrategyDecision::OUTCOME_MEASURED;
                $one = StrategyDecision::query()->create($its + ['kind' => 'other', 'question' => 'Invented '.$as, 'language' => 'en', 'state' => $state, 'asked_by' => $this->insider->id, 'began_on' => $isMeasured ? '2026-05-01' : $as, 'deferred_until' => $state === StrategyDecision::DEFERRED ? '2026-09-01' : null, 'state_before' => $state === StrategyDecision::DEFERRED ? StrategyDecision::DRAFT : null]);

                if ($isMeasured) {
                    $version = StrategyDecisionVersion::query()->create($its + ['decision_id' => $one->id, 'version' => 1, 'question' => 'Invented', 'options' => [], 'writers' => [$this->insider->id]]);
                    $of[$as] = StrategyOutcome::query()->create($its + [
                        'decision_id' => $one->id, 'decision_version_id' => $version->id, 'measure' => ['name' => 'Visitors', 'metric' => 'own'], 'days_from' => '2026-05-01', 'days_to' => '2026-05-10',
                        'after' => ['value' => '10', 'metric' => null], 'expected' => '100', 'variance' => $as === 'worse' ? '-90' : '20', 'outcome' => $as, 'created_at' => '2026-05-12 09:00:00',
                    ]);
                }
            }

            return $of;
        });
        $told = $this->page('decisions', $this->ownBooks, ['start' => '2026-05-01', 'end' => '2026-05-31'])['blocks'];
        $board = array_find($told['steps']['rows'], static fn (array $one): bool => $one['key'] === 'board')['cells'];
        self::assertEquals(['proposed' => 0, 'approved' => 1, 'carried_out' => 2, 'seen' => 2, 'verified' => 0], array_map(static fn (array $one): int => (int) $one['value'], array_diff_key($board, ['by' => 1])));
        self::assertStringContainsString('refused (1), put off (2) or ended without being carried out (1)', $told['steps']['says']['text']);

        $rows = $told['outcomes']['rows'];
        self::assertSame(['outcome-'.$outcomes['worse']->id, 'outcome-'.$outcomes['better']->id], array_column($rows, 'key'), 'The bad first.');
        self::assertSame([['Worse than expected', 'act', '2026-05-12'], ['Better than expected', 'good', '2026-05-12']], array_map(static fn (array $one): array => [$one['cells']['outcome']['said']['text'], $one['cells']['outcome']['tone'], $one['cells']['day']], $rows));
    }

    public function test_a_risk_of_the_law_and_an_incident_stand_by_their_graveness_and_the_law_only_for_whoever_may_read_it(): void
    {
        $this->found($this->ownBooks, 'critical');
        $risk = LegalRisk::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->ownBooks->id, 'title' => 'An invented licence is late', 'title_ar' => 'رخصة متأخرة', 'description' => 'Invented.', 'description_ar' => 'مختلق.', 'severity' => 'high', 'likelihood' => 'likely',
            'provenance' => 'observed', 'determination' => 'possible', 'remediation_state' => 'open', 'detected_on' => '2026-01-01', 'statutory_deadline' => null, 'recorded_at' => now(),
        ]);
        $told = $this->page('risks', $this->ownBooks);
        self::assertSame('/legal/risks/'.$risk->id.'?entity='.$this->ownBooks->id, $told['blocks']['law']['rows'][0]['link']);
        $blind = $this->letInto($this->userWith(array_values(array_diff([P::ENTERPRISE_VIEW, ...self::SEES_THE_TOWER], [P::LEGAL_VIEW])), []), $this->ownBooks);
        $told = $this->page('risks', $this->ownBooks, by: $blind);
        self::assertStringNotContainsString('An invented licence', json_encode($told));
        self::assertContains('law', array_column($told['withheld'], 'block'));
    }

    public function test_what_may_bring_something_stands_with_its_worth_until_it_begins_and_only_for_whoever_may_read_it(): void
    {
        self::assertStringContainsString('No opportunity and no improvement', json_encode($this->page('chances', $this->ownBooks)['blocks']['none']));
        $small = $this->begin('Parcel boxes', worth: '30')['id'];
        $large = $this->begin('Help desk seats', worth: '90')['id'];
        $begun = $this->begin('Campaign tool', 'marketing', '120')['id'];
        $this->carriedOut($begun, '120');
        $rows = $this->askAgain('chances', $this->ownBooks)->assertOk()->json('data.blocks');
        $rows = array_column($rows, null, 'key')['improvements']['rows'];
        self::assertSame(['improvement-'.$large, 'improvement-'.$small], array_column($rows, 'key'), 'The largest first, and what was carried out is no chance any more.');
        self::assertStringContainsString('90 KWD', self::cell($rows[0]['cells']['worth']));

        $blind = $this->letInto($this->userWith([P::ENTERPRISE_VIEW, P::STRATEGY_VIEW], []), $this->ownBooks);
        self::assertStringNotContainsString('Help desk seats', json_encode($this->page('chances', $this->ownBooks, by: $blind)));
    }

    /** 5,000 of them, of three kinds of graveness: worked out in two seconds, and told from what is kept in one. */
    public function test_with_five_thousand_open_findings_the_first_page_answers_in_time(): void
    {
        $like = (array) DB::table('strategy_incidents')->where('id', $this->found($this->ownBooks)->id)->first();
        unset($like['id']);

        foreach (array_chunk(range(1, 5000), 500) as $some) {
            DB::table('strategy_incidents')->insert(array_map(static fn (int $n): array => [...$like, 'key' => hash('sha256', 'n'.$n), 'cause' => 'invented_'.$n, 'severity' => ['critical', 'high', 'medium'][$n % 3]], $some));
        }

        self::assertSame(5001, StrategyIncident::query()->withoutGlobalScopes()->count());
        DB::statement('ANALYZE strategy_incidents');
        $this->ask('today', $this->ours)->assertOk();

        foreach (['today', 'alerts', 'risks'] as $page) {
            Cache::flush();
            $began = microtime(true);
            $told = $this->ask($page, $this->ownBooks)->assertOk()->json('data');
            $first = microtime(true) - $began;
            $this->travel(20)->seconds();
            $began = microtime(true);
            $again = $this->askAgain($page, $this->ownBooks)->assertOk()->json('data');
            $kept = microtime(true) - $began;
            self::assertLessThan(2.0, $first, $page.' worked out');
            self::assertLessThan(1.0, $kept, $page.' kept');
            self::assertSame($told['as_of'], $again['as_of'], 'It says from when it is.');
        }

        self::assertSame('1666', self::tiles($this->page('alerts', $this->ownBooks), 'counts')['critical']);
    }

    private function plan(LegalEntity $company, string $state, string $name): void
    {
        $this->unattended($company, function () use ($company, $state, $name): void {
            $its = ['legal_entity_id' => $company->id];
            $plan = StrategyPlan::query()->create($its + ['name' => 'Invented plan of '.$name, 'started_by' => $this->insider->id]);
            $version = StrategyPlanVersion::query()->create($its + ['strategy_plan_id' => $plan->id, 'version' => 1, 'origin' => 'person', 'name' => 'Invented plan', 'language' => 'en', 'made_by' => $this->insider->id, 'writers' => [(int) $this->insider->id]]);
            StrategyObjective::query()->create($its + ['strategy_plan_version_id' => $version->id, 'key' => 'one', 'name' => 'Invented', 'position' => 0]);
            StrategyKeyResult::query()->create($its + ['strategy_plan_version_id' => $version->id, 'key' => 'two', 'objective_key' => 'one', 'name' => $name, 'position' => 0, 'measure' => 'counted', 'over' => 'day', 'better' => 'up', 'unit' => 'shops', 'baseline' => Metric::ok(0)->toKept(), 'baseline_on' => '2026-01-01', 'target' => '4', 'target_on' => '2026-12-31']);
            StrategyPlanReading::query()->create($its + ['strategy_plan_id' => $plan->id, 'key_result_key' => 'two', 'measured' => 'counted:shops:', 'on_day' => '2026-05-10', 'figure' => Metric::ok(3)->toKept(), 'noted_by' => $this->insider->id, 'created_at' => now()]);
            $plan->forceFill(['state' => $state, 'in_force_version_id' => $state === StrategyPlan::IN_FORCE ? $version->id : null])->saveQuietly();
        });
    }
}

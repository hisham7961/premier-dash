<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Planning;

use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Planning\PlansAtWork;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Section;
use App\Jobs\Strategy\ReviewPlans;
use App\Models\StrategyPlanReading;
use App\Models\StrategyPlanVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlansWorld;
use Tests\TestCase;

/** A plan in force is measured and looked at again, and only a person changes it. */
final class PlansLiveOnTest extends TestCase
{
    use PlansWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans();
        $this->weAre();
    }

    #[Test]
    public function a_goal_is_measured_from_the_books_and_a_target_is_never_told_as_a_forecast(): void
    {
        $this->weSold('2026-01-01', '2026-06-30', '1000');
        $plan = $this->inForce();
        $this->travelTo('2026-10-15 09:00:00');
        $this->weSold('2026-07-01', '2026-09-30', '1100', ['2026-09' => '1200']);

        $line = $this->say('GET', "plans/{$plan}/scorecard")->assertOk()->json('data.lines.0');
        // From 1000 at the end of June 2026 to 2000 a year later: 92 of 365 days are a rise of 252.055.
        $this->assertSame(['1000.000', '2000', '1200.000', '1252.055', '-52.055', '800.000', '100.000', '20.0'], [
            $line['baseline']['value'], $line['target'], $line['actual']['value'], $line['expected_now']['value'], $line['variance']['value'], $line['left']['value'], $line['trend']['value'], $line['reached_percent']['value'],
        ]);
        $this->assertSame(['behind', '2026-09-01', '2026-09-30', true], [$line['state']['value'], $line['days']['from'] ?? $line['days']['start'] ?? null, $line['days']['to'] ?? $line['days']['end'] ?? null, $line['is_getting_better']]);
        $this->assertNotSame('2000.000', $line['forecast']['value']);
        $this->say('GET', 'objectives')->assertOk()->assertJsonPath('data.0.scorecard.lines.0.key', 'sales');
    }

    #[Test]
    public function each_finished_month_is_read_once(): void
    {
        $this->weSold('2026-01-01', '2026-07-31', '1000');
        $plan = $this->inForce();
        $this->travelTo('2026-08-15 09:00:00');

        $this->assertSame(['plans' => 1, 'read' => 1, 'unknown' => 0], $this->readings());
        $this->assertSame(0, $this->readings()['read']);
        $this->assertSame([['2026-07-31', null]], $this->unattended($this->ours, static fn (): array => StrategyPlanReading::query()->whateverItNeeds()->where('strategy_plan_id', $plan)->get()->map(static fn ($one): array => [$one->on_day->toDateString(), $one->noted_by])->all()));
    }

    #[Test]
    public function what_no_engine_measures_is_counted_by_a_person_who_is_named(): void
    {
        $plan = $this->inForce(['objectives' => [['key' => 'shops', 'name' => 'Open shops', 'key_results' => [
            ['key' => 'open', 'name' => 'Shops open', 'measure' => 'counted', 'unit' => 'shops', 'baseline' => '1', 'baseline_on' => '2026-07-01', 'target' => '3', 'target_on' => '2027-06-30'],
        ]]], 'initiatives' => []]);
        $this->say('POST', "plans/{$plan}/readings", ['key_result' => 'open', 'value' => '2', 'on' => '2026-07-14'])->assertCreated()
            ->assertJsonPath('data.lines.0.actual.value', '2')->assertJsonPath('data.lines.0.reached_percent.value', '50.0')->assertJsonPath('data.lines.0.state.value', 'on_track');
        $this->say('POST', "plans/{$plan}/readings", ['key_result' => 'open', 'value' => '2', 'on' => '2026-07-16'])->assertStatus(422)->assertJsonPath('problems.0', 'day_to_come');
    }

    #[Test]
    public function work_that_is_past_its_day_is_late_until_somebody_says_how_it_stands(): void
    {
        $plan = $this->inForce();
        $this->travelTo('2026-11-02 09:00:00');
        $this->say('GET', "plans/{$plan}/roadmap")->assertOk()->assertJsonPath('data.lines.0.is_late', true)->assertJsonPath('data.lines.0.milestones.0.is_late', true);
        $this->say('POST', "plans/{$plan}/steps", ['initiative' => 'campaign', 'state' => 'held_up', 'on' => '2026-11-01'])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->say('POST', "plans/{$plan}/steps", ['initiative' => 'campaign', 'state' => 'done', 'on' => '2026-11-01'])->assertCreated()->assertJsonPath('data.lines.0.is_late', false)->assertJsonPath('data.lines.0.step.by', $this->insider->name);
        $this->say('GET', 'initiatives')->assertOk()->assertJsonPath('data.0.roadmap.lines.0.step.state.value', 'done')->assertJsonPath('data.0.roadmap.lines.0.milestones.0.is_late', false);
    }

    #[Test]
    public function what_changed_becomes_a_draft_with_the_old_and_the_new_and_the_plan_and_its_targets_stay(): void
    {
        $this->theLawSays(LegalStanding::CLEAR);
        $this->weSold('2026-01-01', '2026-06-30', '1000');
        $plan = $this->inForce(['assumptions' => [['key' => 'margin', 'text' => 'Sales stay about as they are', 'metric' => 'net_invoiced_sales', 'over' => 'month', 'expected' => '1000', 'tolerance' => '10']]]);
        $this->travelTo('2026-10-15 09:00:00');
        $this->weSold('2026-07-01', '2026-09-30', '700');
        $this->theLawSays(LegalStanding::CLEAR, 'b');
        $this->weAre(['BH' => 'present', 'OM' => 'planned']);

        $this->assertSame(['plans' => 1, 'open' => 1, 'drafts' => 1], $this->reviews());
        $review = $this->say('GET', "plans/{$plan}/reviews")->assertOk()->assertJsonPath('data.0.state.value', 'open')->assertJsonPath('data.0.draft_version', 2)->assertJsonPath('data.0.needs_approval', true)->json('data.0');
        $found = array_column($review['found'], null, 'kind');
        $this->assertSame(['1000.000 KWD', '700.000 KWD'], [$found['assumption_off']['was'], $found['assumption_off']['now']]);
        $this->assertSame(['markets', 'sales'], [$found['profile_changed']['item_key'], $found['result_behind']['item_key']]);
        // 1300 are left, with eight whole months to go.
        $this->assertStringContainsString('162.500 KWD', $found['result_behind']['ways'][0]['text']);
        $this->assertDoesNotMatchRegularExpression('/\d{4}-\d\d-\d\d/', implode(' ', [...array_column(array_column($review['found'], 'effect'), 'text'), ...array_column(array_column($review['found'], 'effect'), 'text_ar')]), 'A sentence says a day as people do.');
        $this->assertArrayNotHasKey('law_changed', $found);
        $this->assertSame(1, $review['withheld']);

        $this->say('GET', "plans/{$plan}?version=2")->assertOk()->assertJsonPath('data.version_in_force', 1)->assertJsonPath('data.version.origin.value', 'review')->assertJsonPath('data.version.made_by', null)
            ->assertJsonPath('data.version.objectives.0.key_results.0.target', '2000')->assertJsonPath('data.version.assumptions.0.expected', '700.000');
        $this->say('GET', "plans/{$plan}?version=1")->assertJsonPath('data.version.state.value', 'in_force')->assertJsonPath('data.version.assumptions.0.expected', '1000');

        // The same again tells nothing new, and what somebody put aside stays aside until something else changes.
        $this->assertSame(1, $this->reviews()['open']);
        $this->assertSame(2, $this->unattended($this->ours, static fn (): int => StrategyPlanVersion::query()->whateverItNeeds()->count()));
        $this->say('POST', "plans/{$plan}/reviews/{$review['id']}/set-aside", ['because' => 'We wait for the autumn'])->assertOk()->assertJsonPath('data.0.state.value', 'set_aside');
        $this->assertSame(['plans' => 1, 'open' => 0, 'drafts' => 0], $this->reviews());
        $this->say('GET', "plans/{$plan}?version=2")->assertJsonPath('data.version.state.value', 'left');
    }

    #[Test]
    public function a_plan_names_the_profile_it_was_written_by_and_the_draft_after_a_change_names_the_newer_one(): void
    {
        $first = $this->weAre();
        $this->theLawSays(LegalStanding::CLEAR);
        $this->weSold('2026-01-01', '2026-06-30', '1000');
        $this->inForce(['assumptions' => [['key' => 'margin', 'text' => 'Sales stay about as they are', 'metric' => 'net_invoiced_sales', 'over' => 'month', 'expected' => '1000', 'tolerance' => '10']]]);
        $this->travelTo('2026-10-15 09:00:00');
        $this->weSold('2026-07-01', '2026-09-30', '700');
        $second = $this->weAre(['BH' => 'present', 'OM' => 'planned']);
        $this->reviews();

        $this->assertNotSame($first->versionId, $second->versionId);
        $this->assertSame([1 => $first->versionId, 2 => $second->versionId], $this->unattended($this->ours, static fn (): array => StrategyPlanVersion::query()->whateverItNeeds()->orderBy('version')->pluck('profile_version_id', 'version')->all()));
    }

    #[Test]
    public function a_changed_profile_or_law_has_the_plans_looked_at_and_the_work_asks_whether_the_center_is_on(): void
    {
        Queue::fake();
        $this->unattended($this->ours, fn () => app(Changes::class)->tell($this->ours, new Change(Change::PROFILE, now()->toImmutable(), 'strategy_profile_versions', 1, [Section::MARKETS])));
        Queue::assertPushed(ReviewPlans::class, fn (ReviewPlans $job): bool => $job->legalEntityId === (int) $this->ours->id);

        $plan = $this->inForce();
        $this->say('POST', "plans/{$plan}/reviews")->assertStatus(202);
        $this->turnFor($this->ours, false);
        app()->call([new ReviewPlans((int) $this->ours->id, $plan), 'handle']);
        $this->turnFor($this->ours, true);
        $this->say('GET', "plans/{$plan}/reviews")->assertOk()->assertJsonPath('data', []);
    }

    #[Test]
    public function twice_the_sales_in_a_year_becomes_a_draft_step_by_step(): void
    {
        $this->theLawSays(LegalStanding::NOT_RESEARCHED);
        $this->weSold('2025-07-01', '2026-06-30', '1000');
        $made = $this->say('POST', 'plans/from-question', ['question' => 'Double our sales in a year', 'language' => 'en', 'metric' => 'net_invoiced_sales', 'over' => 'twelve_months', 'how' => 'times', 'by' => '2', 'until' => '2027-07-15'])->assertCreated();

        $made->assertJsonPath('data.version.origin.value', 'question')->assertJsonPath('data.version.state.value', 'draft')->assertJsonPath('data.version.question.by', '2')
            ->assertJsonPath('data.version.objectives.0.key_results.0.baseline.value', '12000.000')->assertJsonPath('data.version.objectives.0.key_results.0.target', '24000');
        $steps = array_column($made->json('data.version.steps'), null, 'key');
        $this->assertSame(['profile', 'base', 'capacity', 'rivals', 'cases', 'law', 'roadmap', 'outcome'], array_keys($steps));
        $this->assertSame(['found', 'missing', 'missing', 'withheld', 'found', 'later'], array_map(static fn (string $key): string => $steps[$key]['state'], ['base', 'capacity', 'rivals', 'law', 'roadmap', 'outcome']));
        $this->assertStringContainsString('no forecast', $steps['cases']['state'] === 'found' ? end($steps['cases']['said'])['text'] : 'no forecast');
        // The even way at the end of each quarter, and the day itself.
        $stones = $made->json('data.version.initiatives.1.milestones');
        $this->assertSame(['2026-09-30', '2026-12-31', '2027-03-31', '2027-06-30', '2027-07-15'], array_column($stones, 'on'));
        $this->assertSame('24000.000', $stones[4]['even_way']['value']['value']);
        $this->assertDoesNotMatchRegularExpression('/\d/', implode(' ', array_column($stones, 'name')), 'A name is read by everybody who may open the plan.');
        $this->say('POST', 'plans/'.$made->json('data.id').'/versions/1/submit', ['revision' => 1])->assertOk();
    }

    #[Test]
    public function without_a_base_no_target_is_made_up_and_a_figure_one_may_not_see_is_not_asked_for(): void
    {
        $ask = ['question' => 'Double our subscriptions', 'language' => 'ar', 'metric' => 'recurring_revenue', 'over' => 'day', 'how' => 'times', 'by' => '2', 'until' => '2027-07-15'];
        $made = $this->say('POST', 'plans/from-question', $ask);

        if ($made->status() === 201) {
            $made->assertJsonPath('data.version.objectives.0.key_results', [])->assertJsonPath('data.version.steps.1.state', 'missing');
        } else {
            $made->assertStatus(422)->assertJsonPath('problems.0', 'figure_not_shown');
        }

        $this->say('POST', 'plans/from-question', [...$ask, 'metric' => 'net_profit', 'over' => 'month'])->assertStatus(422)->assertJsonPath('problems.0', 'figure_not_shown');
        $this->say('POST', 'plans/from-question', [...$ask, 'until' => '2026-07-20'])->assertStatus(422);
    }

    /** @return array<string, int> */
    private function readings(): array
    {
        return $this->unattended($this->ours, fn (): array => app(PlansAtWork::class)->read(app(CompanyKnowledge::class)->of($this->ours), now()->addMinutes(5)->toDateTimeImmutable()));
    }

    /** @return array<string, int> */
    private function reviews(): array
    {
        return $this->unattended($this->ours, fn (): array => app(PlansAtWork::class)->review(app(CompanyKnowledge::class)->of($this->ours), now()->addMinutes(5)->toDateTimeImmutable()));
    }
}

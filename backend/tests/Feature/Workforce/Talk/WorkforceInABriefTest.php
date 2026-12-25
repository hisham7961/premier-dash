<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Talk;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Office\BriefMaker;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Workforce\Orders\Stage;
use App\Models\StrategyAnalysis;
use App\Models\StrategyAnalysisItem;
use App\Models\StrategyBrief;
use App\Models\StrategyOpportunity;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TalkInAnOffice;
use Tests\TestCase;

/** What the workforce adds to the brief of a company, and that without it the brief is what it was. */
final class WorkforceInABriefTest extends TestCase
{
    use RefreshDatabase;
    use TalkInAnOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTalk();
    }

    #[Test]
    public function it_counts_what_was_done_what_holds_up_and_what_comes_next(): void
    {
        $layla = $this->employ($this->oursOffice);

        foreach (['completed', 'completed', 'failed', 'blocked', 'needs_answer', 'queued'] as $stage) {
            $this->order($this->oursOffice, $layla, ['stage' => $stage, 'stage_at' => now(), 'stage_reason' => 'invented']);
        }

        // What an assistant does for its person is counted nowhere.
        $this->order($this->oursOffice, $this->assistantOf($this->insider), ['stage' => 'failed', 'stage_at' => now(), 'stage_reason' => 'invented', 'private_to' => $this->insider->id]);

        $facts = $this->section($this->brief())['facts'];
        $said = array_column(array_column($facts, 'said'), 'with', 'key');
        self::assertEquals([
            'strategy_office.workforce.finished' => ['number' => 2], 'strategy_office.workforce.did_not_succeed' => ['number' => 1], 'strategy_office.workforce.held_up' => ['number' => 1],
            'strategy_office.workforce.waits_for_you' => ['number' => 1], 'strategy_office.workforce.comes_next' => ['number' => 1],
            // No project, no plan and no opportunity stands here, and that is said.
            'strategy_office.workforce.no_risks' => [], 'strategy_office.workforce.no_chances' => [],
        ], $said);
        self::assertSame([[P::WORKFORCE_VIEW]], array_values(array_unique(array_column($facts, 'needs'), SORT_REGULAR)));
    }

    #[Test]
    public function finished_work_is_counted_on_the_day_it_was_finished_and_closing_it_later_changes_nothing(): void
    {
        $layla = $this->employ($this->oursOffice);
        $finished = fn (): ?int => array_column(array_column($this->section($this->brief())['facts'] ?? [], 'said'), 'with', 'key')['strategy_office.workforce.finished']['number'] ?? null;
        $order = $this->take($this->given($layla));
        $this->complete($order, (int) $this->cameOut($order)->id);
        self::assertSame(1, $finished());

        $this->travel(3)->days();
        self::assertNull($finished());
        self::assertSame([], $this->board()->move($order->refresh(), Stage::Closed, $this->as($this->insider)));
        self::assertNull($finished());
    }

    #[Test]
    public function while_the_center_or_the_office_is_off_the_brief_is_word_for_word_what_it_was(): void
    {
        $this->order($this->oursOffice, $this->employ($this->oursOffice), ['stage' => 'failed', 'stage_at' => now(), 'stage_reason' => 'invented']);
        $told = static fn (StrategyBrief $made): array => [($brief = $made->fresh() ?? $made)->sections, $brief->charts, $brief->coverage, $brief->needs, $brief->severity];

        $with = $told($this->brief());
        $this->turnTheWorkforce(false);
        $centerOff = $told($this->brief());
        $this->turnTheWorkforce(true);
        $this->putOffice($this->oursOffice, WorkforceOffice::OFF);
        $officeOff = $told($this->brief());

        // As it is made where nobody but the parts of the strategic center was ever tagged.
        $this->app->when(BriefMaker::class)->needs('$added')->give([]);
        $before = $told($this->brief());

        self::assertSame($before, $centerOff);
        self::assertSame($before, $officeOff);
        self::assertNotSame($before, $with);
        self::assertSame($before[2]['asked'] + 1, $with[2]['asked']);
    }

    #[Test]
    public function risks_and_chances_are_told_from_the_records_each_with_its_way_there(): void
    {
        $office = $this->oursOffice;
        $project = fn (string $title, array $more): int => (int) $this->pastTheDoors(fn () => WorkforceProject::query()->create(['office_id' => $office->id, 'title' => $title, 'request' => $title, 'state_at' => now(), 'asked_by' => $this->insider->id, 'responsible_user_id' => $this->insider->id] + $more)->id);
        $stuck = $project('An invented launch', ['state' => 'stuck', 'why' => 'invented', 'whole_id' => $this->order($office)->id]);
        $late = $project('An invented report', ['state' => 'proposed', 'due_on' => now()->subDays(3)->toDateString()]);
        $project('On its way', ['state' => 'proposed', 'due_on' => now()->addDays(9)->toDateString()]);
        $project('Over', ['state' => 'cancelled', 'why' => 'invented', 'due_on' => now()->subDays(9)->toDateString()]);
        $open = StrategyOpportunity::query()->create(['legal_entity_id' => $this->ours->id, 'titled' => ['en' => 'An invented market', 'ar' => 'سوق مفترضة'], 'key' => str_repeat('a', 64), 'type' => 'market', 'scope' => 'market', 'confidence' => ['level' => 'low', 'because' => []], 'found_on' => now()->toDateString(), 'last_seen_on' => now()->toDateString(), 'needs' => [P::SALES_VIEW]]);

        $its = ['legal_entity_id' => $this->ours->id];
        $plan = StrategyPlan::query()->create($its + ['name' => 'The plan', 'started_by' => $this->owner->id]);
        StrategyPlanVersion::query()->create($its + ['strategy_plan_id' => $plan->id, 'version' => 1, 'origin' => 'person', 'name' => 'The plan', 'language' => 'en', 'made_by' => $this->owner->id, 'writers' => [], 'state' => 'in_force', 'submitted_by' => $this->owner->id, 'submitted_at' => now(), 'decided_by' => $this->insider->id, 'decided_at' => now(), 'digest' => str_repeat('b', 64),
            'risks' => [['key' => 'a', 'text' => 'A light one', 'likelihood' => 'low', 'effect' => 'low'], ['key' => 'b', 'text' => 'One supplier', 'likelihood' => 'high', 'effect' => 'high']]]);
        $analysis = StrategyAnalysis::query()->create($its + ['kind' => 'swot', 'name' => 'Invented', 'state' => 'live', 'frame' => [], 'made_by' => $this->owner->id]);
        foreach ([['threat', 'kept', 'A rival opens nearby'], ['threat', 'suggested', 'Nobody confirmed this'], ['opportunity', 'kept', 'A road is built']] as $at => [$place, $state, $text]) {
            StrategyAnalysisItem::query()->create($its + ['strategy_analysis_id' => $analysis->id, 'place' => $place, 'text' => $text, 'language' => 'en', 'standing' => 'owner_stated', 'on_day' => now()->toDateString(), 'found_by' => 'person', 'state' => $state, 'identity' => str_repeat((string) $at, 64), 'created_at' => now()]);
        }

        $facts = collect($this->section($this->brief())['facts']);
        $of = static fn (string $key) => $facts->filter(static fn (array $one): bool => $one['said']['key'] === 'strategy_office.workforce.'.$key)->values();
        self::assertSame(["/workforce/projects/{$stuck}?office={$office->id}", "/workforce/projects/{$late}?office={$office->id}"], [$of('risk_stuck')[0]['link'], $of('risk_late')[0]['link']]);
        self::assertSame(['An invented market', "/strategy/pipeline/{$open->id}?entity={$this->ours->id}"], [$of('chance_open')[0]['said']['with']['title']['en'], $of('chance_open')[0]['link']]);
        // Whoever may not read sales is not told of an opportunity that rests on them.
        self::assertContains(P::SALES_VIEW, $of('chance_open')[0]['needs']);
        self::assertSame([['One supplier', 'A light one'], "/strategy/plans/{$plan->id}"], [$of('risk_plan')->pluck('said.with.text')->all(), $of('risk_plan')[0]['link']]);
        // What an engine found and nobody kept is no threat yet.
        self::assertSame([['A rival opens nearby'], ['A road is built']], [$of('risk_analysis')->pluck('said.with.text')->all(), $of('chance_analysis')->pluck('said.with.text')->all()]);
        self::assertCount(7, $facts->filter(static fn (array $one): bool => preg_match('/risk|chance/', $one['said']['key']) === 1));
    }

    private function brief(): StrategyBrief
    {
        return $this->unattended($this->ours, fn (): StrategyBrief => app(BriefMaker::class)->make(app(CompanyKnowledge::class)->of($this->ours), 'daily', DateRange::of(now(BusinessTime::zone())->toDateString(), now(BusinessTime::zone())->toDateString()), StrategyBrief::BY_A_PERSON));
    }

    /** @return array<string, mixed> */
    private function section(StrategyBrief $brief): array
    {
        return array_values(array_filter($brief->sections, static fn (array $one): bool => $one['section'] === 'workforce'))[0] ?? self::fail('the workforce said nothing');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Officer;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\Rounds;
use App\Domain\Strategy\Officer\Terms;
use App\Domain\Strategy\Planning\ReviewsPlansWeekly;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Section;
use App\Jobs\Strategy\TakeInAPageAboutUs;
use App\Jobs\Strategy\TakeInAPublicPage;
use App\Models\ResearchPageVersion;
use App\Models\StrategyMention;
use App\Models\StrategyOfficerStep;
use App\Models\StrategyPlanVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\Support\InventedWeb;
use Tests\Support\PlansWorld;
use Tests\TestCase;

/** What follows from a change is work nobody asked for, and is done within the mandate, on record and one at a time like the rest. */
final class WorkAfterAChangeTest extends TestCase
{
    use InventedWeb;
    use PlansWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans();
        $this->weAre();
    }

    #[Test]
    public function a_changed_profile_has_the_plans_reviewed_as_a_step_on_record(): void
    {
        $this->aPlanThatLagsBehind();
        $this->tellOfAChange();

        $this->assertSame(2, $this->versions());
        $this->assertSame([StrategyOfficerStep::DONE], $this->steps('strategy.plans.review'));
        // Each of the others has its place on the same record, and none that needs a change was begun without one.
        $this->assertSame([1, 1, 1], array_map(fn (string $part): int => count($this->steps($part)), ['strategy.rivals.think', 'strategy.markets.think', 'strategy.presence.think']));
    }

    #[Test]
    public function a_change_writes_no_draft_where_drafts_are_off_or_the_mandate_has_ended(): void
    {
        $this->aPlanThatLagsBehind();
        $this->mandate(['drafts' => 'off']);
        $this->tellOfAChange();
        $this->assertSame([1, []], [$this->versions(), $this->steps('strategy.plans.review')]);

        $this->mandate([], until: '2026-10-20');
        $this->assertSame(2, $this->versions(), 'A mandate that lets more be done has what was missed looked at.');

        $this->travelTo('2026-10-21 09:00:00');
        $before = $this->unattended($this->ours, static fn (): int => StrategyOfficerStep::query()->count());
        $this->weAre(['BH' => 'present', 'SA' => 'planned']);
        $this->tellOfAChange();
        $this->assertSame([2, $before], [$this->versions(), $this->unattended($this->ours, static fn (): int => StrategyOfficerStep::query()->count())]);
    }

    #[Test]
    public function a_change_waits_for_a_yes_where_the_duty_asks_and_a_no_is_not_asked_about_again_that_day(): void
    {
        $this->aPlanThatLagsBehind();
        $this->mandate(['drafts' => 'asks']);
        $this->tellOfAChange();
        $this->tellOfAChange();
        $this->assertSame([1, [StrategyOfficerStep::WAITS_FOR_A_YES]], [$this->versions(), $this->steps('strategy.plans.review')]);

        $step = $this->unattended($this->ours, static fn (): StrategyOfficerStep => StrategyOfficerStep::query()->where('part', 'strategy.plans.review')->sole());
        $this->unattended($this->ours, fn () => $this->assertSame([], app(Rounds::class)->answer($step, false, $this->owner)));
        $this->tellOfAChange();
        $this->assertSame([1, [StrategyOfficerStep::LEFT_OUT]], [$this->versions(), $this->steps('strategy.plans.review')]);

        $this->travel(1)->days();
        $this->tellOfAChange();
        $step = $this->unattended($this->ours, static fn (): StrategyOfficerStep => StrategyOfficerStep::query()->where('part', 'strategy.plans.review')->where('state', StrategyOfficerStep::WAITS_FOR_A_YES)->sole());
        $this->unattended($this->ours, fn () => $this->assertSame([], app(Rounds::class)->answer($step, true, $this->owner)));
        $this->artisan('premier:strategy-turns')->assertSuccessful();
        $this->assertSame(2, $this->versions());
    }

    #[Test]
    public function a_page_that_was_read_is_compared_unasked_only_where_changes_are_looked_for_without_a_yes(): void
    {
        $this->web(['paper.example.test/soap' => ['body' => '<title>Rosalie cream</title><p>We tried the Rose cream of Rosalie and it was sold out in every shop we went to this week.</p>']]);
        $version = (int) $this->readPage('https://paper.example.test/soap')->version?->id;

        foreach (['asks', 'off'] as $mode) {
            $this->mandate(['change_detection' => $mode]);
            $heard = $this->queriesOf(fn () => [TakeInAPageAboutUs::dispatchSync((int) $this->ours->id, $version), TakeInAPublicPage::dispatchSync((int) $this->ours->id, 'research_page_versions', $version)]);
            $this->assertSame([], array_filter($heard, static fn (string $sql): bool => str_contains($sql, 'strategy_mentions') || str_contains($sql, 'strategy_parties')), $mode);
        }

        $this->assertSame(0, $this->unattended($this->ours, static fn (): int => StrategyMention::query()->count()));
        $this->mandate(['change_detection' => 'alone']);
        $heard = $this->queriesOf(fn () => TakeInAPublicPage::dispatchSync((int) $this->ours->id, 'research_page_versions', $version));
        $this->assertNotSame([], array_filter($heard, static fn (string $sql): bool => str_contains($sql, 'strategy_parties')));
    }

    #[Test]
    public function no_piece_opens_a_public_page_where_public_research_is_off_and_none_does_before_a_yes_where_it_asks(): void
    {
        foreach (['strategy.know.assets', 'strategy.look.watch', 'strategy.rivals.read', 'strategy.presence.read', 'strategy.look.discovery', 'strategy.look.runs', 'strategy.markets.official', 'strategy.presence.door', 'strategy.presence.mentions'] as $part) {
            $this->assertContains(Duties::PUBLIC_RESEARCH, Duties::allOf($part), $part);
        }

        $at = "/api/v1/strategy/companies/{$this->ours->id}/assets";
        $id = $this->callAs($this->owner, 'POST', $at, ['address' => 'https://rosalie.example.test/', 'kind' => 'website'])->json('data.id');
        $this->callAs($this->owner, 'PATCH', "{$at}/{$id}", ['looked_every' => 'week'])->assertOk();
        $this->web(['rosalie.example.test/' => ['body' => '<title>Rosalie</title><p>Everything for dry and tired skin, made with care in small batches.</p>']]);
        $kept = static fn (): int => ResearchPageVersion::query()->withoutGlobalScopes()->count();

        $this->mandate(['public_research' => 'off']);
        $this->artisan('premier:strategy-turns')->assertSuccessful();
        $this->assertSame([0, []], [$kept(), $this->steps('strategy.know.assets')]);

        $this->mandate(['public_research' => 'asks']);
        $this->artisan('premier:strategy-turns')->assertSuccessful();
        $this->assertSame([0, [StrategyOfficerStep::WAITS_FOR_A_YES]], [$kept(), $this->steps('strategy.know.assets')]);

        $this->mandate([]);
        $this->artisan('premier:strategy-turns')->assertSuccessful();
        $this->assertSame([1, [StrategyOfficerStep::DONE]], [$kept(), $this->steps('strategy.know.assets')]);
    }

    #[Test]
    public function a_stop_or_a_pause_ends_a_piece_at_the_next_thing_it_would_look_at(): void
    {
        $this->theLawSays(LegalStanding::CLEAR);
        $this->weSold('2026-01-01', '2026-06-30', '1000');
        $this->inForce();
        $this->inForce(['name' => 'Second plan']);
        $asked = 0;
        // It is wanted for the first plan, and not any more when the second one comes.
        $turn = new Turn($this->ours, '2026-W29', now()->addMinutes(10)->toDateTimeImmutable(), 1, static function () use (&$asked): bool {
            return ++$asked < 2;
        });
        $told = $this->unattended($this->ours, static fn (): TurnTold => app(ReviewsPlansWeekly::class)->take($turn));
        $this->assertSame([TurnTold::PARTLY, 1, 'strategy_plans.turns.left'], [$told->state, $told->counts['plans'], $told->couldNot[0]->key]);

        // A piece hands its turn on, and not only the time of it: whoever has the time alone hears of no stop.
        foreach (Finder::create()->files()->in(app_path('Domain/Strategy'))->name('*.php') as $file) {
            $file->getFilename() === 'Turn.php' || $this->assertStringNotContainsString('$turn->until', $file->getContents(), $file->getFilename());
        }

        foreach (app()->tagged(TakesATurn::class) as $part) {
            $this->assertTrue(Duties::knows($part->name()), $part->name());
        }
    }

    #[Test]
    public function the_assistant_tells_work_under_way_as_agreed_and_as_under_way_and_a_goal_nobody_measured_as_no_result(): void
    {
        $asker = $this->userWith(array_values(array_unique([...StrategyGround::mayRestOn(), P::STRATEGY_USE_AI, P::AI_USE])), [(int) $this->books['ours']->id]);
        $plan = $this->inForce();
        $note = fn (string $state) => $this->callAs($this->insider, 'POST', $this->at("plans/{$plan}/steps"), ['initiative' => 'campaign', 'state' => $state, 'on' => '2026-07-14'])->assertCreated();
        $line = fn (string $what): array => array_values(array_intersect_key(collect($this->plansTold($asker)['rows'])->pluck('group')->firstWhere('what', $what), ['kind' => 1, 'state' => 1]));

        $this->assertSame(['Approved decision', trans('strategy_plans.steps_of_work.not_begun')], $line('Run a campaign'));
        $note('underway');
        $this->assertSame(['Approved decision', trans('strategy_plans.steps_of_work.underway')], $line('Run a campaign'));
        $note('done');
        $this->assertSame(['Carried out', trans('strategy_plans.steps_of_work.done')], $line('Run a campaign'));
        $this->assertCount(1, $line('Sales in a month'), 'Nothing was sold and read, so it is no measured result.');

        foreach (range(1, 5) as $one) {
            $this->begun(['name' => 'Second plan '.$one]);
        }

        $told = $this->plansTold($asker);
        $this->assertSame([true, '6', 4], [$told['there_is_more'], $told['findings'][0]['count'], collect($told['rows'])->filter(static fn (array $row): bool => str_contains($row['group']['what'], 'plan') || $row['group']['what'] === 'Grow the shop')->count()]);
    }

    /** @return array<string, mixed> */
    private function plansTold($reader): array
    {
        $this->actingAs($reader);
        app(CompanyContext::class)->resolve($reader);
        app(LegalEntityContext::class)->resolve($reader, [(int) $this->ours->id]);

        return app()->make(ToolRegistry::class)->invoke('strategy_plans', [], new ToolContext($reader, app(CompanyContext::class), 'en'))->data;
    }

    private function aPlanThatLagsBehind(): void
    {
        $this->theLawSays(LegalStanding::CLEAR);
        $this->weSold('2026-01-01', '2026-06-30', '1000');
        $this->inForce(['assumptions' => [['key' => 'margin', 'text' => 'Sales stay about as they are', 'metric' => 'net_invoiced_sales', 'over' => 'month', 'expected' => '1000', 'tolerance' => '10']]]);
        $this->travelTo('2026-10-15 09:00:00');
        $this->weSold('2026-07-01', '2026-09-30', '700');
        $this->weAre(['BH' => 'present', 'OM' => 'planned']);
    }

    private function tellOfAChange(): void
    {
        $this->unattended($this->ours, fn () => app(Changes::class)->tell($this->ours, new Change(Change::PROFILE, now()->toImmutable(), 'strategy_profile_versions', 1, [Section::MARKETS])));
    }

    private function versions(): int
    {
        return $this->unattended($this->ours, static fn (): int => StrategyPlanVersion::query()->whateverItNeeds()->count());
    }

    /** @return list<string> */
    private function steps(string $part): array
    {
        return $this->unattended($this->ours, static fn (): array => StrategyOfficerStep::query()->where('part', $part)->orderBy('id')->pluck('state')->all());
    }

    /** @return list<string> */
    private function queriesOf(\Closure $work): array
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $work();
        $heard = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return $heard;
    }

    /** @param  array<string, string>  $duties */
    private function mandate(array $duties, ?string $until = null): void
    {
        $terms = Terms::usual()->toKept();
        $asked = $this->callAs($this->owner, 'POST', $this->at('officer/mandates'), [...$terms, 'duties' => [...$terms['duties'], ...$duties], 'responsible_id' => $this->owner->id, 'because' => 'We agreed.', 'until' => $until])->assertCreated()->json('data');
        $this->callAs($this->owner, 'POST', $this->at('officer/mandates/'.$asked['id'].'/approve'), ['digest' => $asked['approval']['digest']])->assertOk();
    }
}

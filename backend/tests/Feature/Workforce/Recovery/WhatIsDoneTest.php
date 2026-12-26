<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Recovery;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Gateway\Breaker;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Recovery;
use App\Domain\Workforce\Costs\WhyNot;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Recovery\AfterAFailure;
use App\Domain\Workforce\Recovery\Breakers;
use App\Domain\Workforce\Recovery\StuckWork;
use App\Domain\Workforce\Recovery\WhatIsDone;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\Methods;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\AsksTheAssistant;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\RhythmOfAnOffice;
use Tests\Support\SpendsOnResearch;
use Tests\TestCase;

/** Each line of {@see WhatIsDone::TABLE}, brought about for the runner as it is joined, and what it does then. */
final class WhatIsDoneTest extends TestCase
{
    use AsksTheAssistant;
    use PaysForTheWorkforce;
    use RefreshDatabase;
    use RhythmOfAnOffice;
    use SpendsOnResearch;

    /** @var array<string, string> which test brings each line about */
    private const TRIED = [
        'model_does_not_answer' => 'a_model_that_is_down_costs_the_words_and_not_the_result',
        'data_missing_or_old' => 'what_is_missing_is_asked_for_and_never_made_up',
        'failed' => 'what_fails_is_tried_so_often_and_then_a_person_decides',
        'results_disagree' => 'two_results_that_disagree_stand_beside_each_other',
        'late_or_held_up_by_another' => 'late_work_is_told_to_whoever_manages_and_can_be_handed_on',
        'over_the_budget' => 'without_money_only_what_costs_none_goes_on',
        'quality_fails_again' => 'an_employee_whose_results_come_back_is_told_of_and_not_changed',
        'worker_or_server_stopped' => 'a_worker_that_dies_is_followed_by_one_that_goes_on',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheRhythm([P::AI_USE]);
        Breaker::reset();
    }

    private function work(): void
    {
        $this->artisan('premier:workforce-turns')->assertSuccessful();
        $this->aWorkerComes();
    }

    #[Test]
    public function every_line_has_a_test_and_words_in_both_languages(): void
    {
        self::assertSame(array_keys(WhatIsDone::TABLE), array_keys(self::TRIED));
        foreach (self::TRIED as $test) {
            self::assertTrue(method_exists($this, $test), $test);
        }
        foreach (WhatIsDone::told() as $line) {
            self::assertStringNotContainsString('workforce_ops.', $line['what']['en'].$line['done']['en'].$line['what']['ar'].$line['done']['ar']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $line['done']['ar']);
        }
        self::assertInstanceOf(AfterAFailure::class, app(Recovery::class));
    }

    #[Test]
    public function what_is_refused_again_and_again_goes_round_stands_with_nobody_or_does_not_answer_raises_an_alarm_of_its_own(): void
    {
        $rings = fn (): array => array_column($this->callAs($this->owner, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/health")->assertOk()->json('data.alarms'), 'count', 'key');
        [$lost, $round] = [$this->queued($this->oursOffice), $this->queued($this->oursOffice)];
        $this->artisan('premier:workforce-turns');
        self::assertSame([], $rings());

        $this->pastTheDoors(function () use ($lost, $round): void {
            $held = ['state' => 'running', 'lease' => fake()->uuid(), 'began_at' => now()->subHours(3), 'heard_at' => now()->subHours(2)];
            WorkforceRun::query()->where('order_id', $lost->id)->update([...$held, 'version_id' => $lost->deployment->version_id, 'lease_until' => now()->subHours(2)]);
            WorkforceRun::query()->where('order_id', $round->id)->update([...$held, 'version_id' => $round->deployment->version_id, 'lease_until' => now()->addMinutes(5), 'taken_up' => 3]);
            DB::table('workforce_skill_uses')->insert(array_map(fn (): array => ['office_id' => $this->oursOffice->id, 'skill_key' => 'sales', 'version' => 1, 'on_behalf_of' => $this->insider->id, 'deployment_id' => $lost->deployment_id, 'state' => 'refused', 'why' => 'beyond_its_terms', 'took_ms' => 1, 'used_at' => now()], range(1, 10)));
        });
        config(['premier.ai.breaker' => ['enabled' => true, 'failures' => 2, 'cooldown_seconds' => 600, 'window_seconds' => 900]]);
        Breaker::recordFailure('unreachable');
        Breaker::recordFailure('unreachable');

        self::assertSame(['loops' => 1, 'refused' => 10, 'waits' => 1, 'models' => 2], $rings());
        Breaker::reset();
    }

    #[Test]
    public function a_model_that_is_down_costs_the_words_and_not_the_result(): void
    {
        config(['premier.ai.breaker' => ['enabled' => true, 'failures' => 2, 'cooldown_seconds' => 600, 'window_seconds' => 900]]);
        $this->anApprovedModel();
        $http = new Factory;
        $http->fake(['127.0.0.1:4000/*' => Factory::failedConnection('Connection refused')]);
        $this->app->instance(Factory::class, $http);

        $this->budget($this->oursOffice, '10.00', ['paid_sources' => ['scripted']]);
        $this->budgetFor($this->ours, ['paid_sources' => ['scripted']]);
        $order = $this->queued($this->oursOffice, terms: ['model' => ['policy' => 'any', 'allowed' => ['test-model']]], order: ['expects' => ['words' => true]]);
        $this->work();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        $step = $this->lastRun($order)->steps->firstWhere('kind', 'words');
        self::assertSame(['skipped', 'provider_does_not_answer'], [$step->state, $step->why]);
        self::assertSame(['120.500', null], [$this->results($order)->sole()->result()->figures[0]['figure']->value, $this->results($order)->sole()->model]);
        self::assertGreaterThan(0, $http->recorded()->count());

        // After the second it is left in peace, and what failed meanwhile does not come back before that is over.
        $who = $this->pastTheDoors(static fn () => $order->deployment()->with('version')->first());
        $ask = function () use ($who): void {
            $this->queued($this->oursOffice, for: $who, order: ['expects' => ['words' => true]]);
            $this->work();
        };
        $ask();
        self::assertSame('open', Breaker::state()['state']);
        $sent = $http->recorded()->count();
        $until = app(Breakers::class)->closedUntil(null);
        $ask();
        self::assertSame($sent, $http->recorded()->count());
        $remedy = $this->pastTheDoors(static fn () => app(Recovery::class)->for($order->forceFill(['attempts' => 1]), 'provider_does_not_answer'));
        self::assertTrue($until->lessThanOrEqualTo($remedy->at));
    }

    #[Test]
    public function what_is_missing_is_asked_for_and_never_made_up(): void
    {
        $this->skillsDo(['sales' => new SkillResult(SkillResult::NEEDS_INPUT, 'say_which_period', unknown: ['input:period'])], ['sales' => ['input' => ['type' => 'object', 'properties' => ['period' => ['type' => 'string', 'maxLength' => 40]]]]]);
        $order = $this->queued($this->oursOffice);
        $this->work();
        self::assertSame(Stage::NeedsAnswer, $this->stageOf($order), (string) $order->stage_reason);
        self::assertCount(0, $this->results($order));

        // Of what is only read in part, the part is said with the result.
        $this->skillsDo(['sales' => new SkillResult(SkillResult::DONE, figures: self::found()->figures, coverage: ['covered' => 20, 'of' => 31, 'what' => 'days'])]);
        $partly = $this->queued($this->oursOffice);
        $this->work();
        $made = $this->results($partly)->sole()->content;
        self::assertSame([20, 31], [$made['coverage'][0]['covered'], $made['coverage'][0]['of']]);
    }

    #[Test]
    public function what_fails_is_tried_so_often_and_then_a_person_decides(): void
    {
        $this->skillsDo(['sales' => static fn (): never => throw new RuntimeException('Invented')]);
        $order = $this->queued($this->oursOffice);
        foreach ([1, 2, 3] as $attempt) {
            $this->work();
            $attempt < 3 && $this->travelTo($this->pastTheDoors(static fn () => $order->refresh()->retry_at)->addSecond());
        }
        self::assertSame([Stage::Failed, 'went_wrong', 3], [$this->stageOf($order), $order->stage_reason, $order->attempts]);
        $this->travel(2)->days();
        $this->work();
        self::assertSame(3, $this->pastTheDoors(static fn (): int => WorkforceRun::query()->where('order_id', $order->id)->count()));

        $this->skillsDo(['sales' => self::found()]);
        $this->inOffice($this->oursOffice, $this->insider, function (WorkforceOffice $office, User $by) use ($order): void {
            self::assertSame([$order->id], StuckWork::of($office)->pluck('id')->all());
            self::assertSame([], app(OrderBoard::class)->goOn(WorkforceOrder::query()->findOrFail($order->id), ActingFor::person($by, $office), $order->refresh()->lock_version));
        });
        $this->work();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
    }

    #[Test]
    public function what_did_not_answer_five_times_is_left_in_peace_by_every_office(): void
    {
        $skills = $this->skillsDo(['sales' => new SkillResult(SkillResult::FAILED, 'source_does_not_answer')]);
        foreach (range(1, 5) as $i) {
            $this->queued($i % 2 === 0 ? $this->oursOffice : $this->twoBooksOffice);
            $this->work();
        }
        self::assertSame(5, $skills->times('sales'));
        self::assertSame(['sales'], array_keys($this->pastTheDoors(static fn (): array => app(Breakers::class)->open())));
        $retry = $this->pastTheDoors(static fn () => WorkforceOrder::query()->whateverItNeeds()->orderByDesc('id')->first()->retry_at);
        self::assertGreaterThanOrEqual(15 * 60 - 1, now()->diffInSeconds($retry));
    }

    #[Test]
    public function two_results_that_disagree_stand_beside_each_other(): void
    {
        $skills = $this->skillsDo(['sales' => self::found('100.000')]);
        $one = $this->queued($this->oursOffice);
        $this->work();
        $skills->do['sales'] = static fn (): SkillResult => self::found('90.000');
        $two = $this->queued($this->oursOffice);
        $this->work();
        $joins = $this->employ($this->oursOffice, ['skills' => []], ['template_key' => Methods::all()['join_results']->roles[0], 'template_version' => 1]);
        $order = $this->order($this->oursOffice, $joins, ['stage' => 'queued', 'input' => ['method' => 'join_results'], 'expects' => ['result' => 'Both']]);
        $this->pastTheDoors(fn () => array_map(fn (WorkforceOrder $needed) => $order->waitsFor()->attach($needed->id, ['kind' => 'result', 'office_id' => $this->oursOffice->id]), [$one, $two]));
        $this->work();
        $made = $this->results($order)->sole()->content;
        self::assertSame(['100.000', '90.000'], array_map(static fn (array $of): string => $of['figure']['value'] ?? $of['value'], $made['figures']));
        self::assertSame(['disagree.net_sales', 'high'], [$made['findings'][0]['key'], $made['findings'][0]['severity']]);
    }

    #[Test]
    public function late_work_is_told_to_whoever_manages_and_can_be_handed_on(): void
    {
        $other = $this->worker($this->oursOffice);
        $order = $this->order($this->oursOffice, $this->analyst, ['stage' => 'queued', 'skill_key' => 'sales', 'due_on' => now()->subDays(2)->toDateString(), 'due_at' => now()->subHours(26), 'due_zone' => 'Asia/Kuwait', 'expects' => ['result' => 'What was earned']]);
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        // The owner may stop the office and answers for none of it; the insider heard on the day itself.
        self::assertSame(['Work is more than a day late'], $this->toldTo($this->owner, NotificationTypes::WORKFORCE_TROUBLE)->all());
        $can = $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office): array => StuckWork::others($office, WorkforceOrder::query()->whereKey($order->id)->get()->toBase()));
        self::assertSame([$other->id], array_map(static fn (WorkforceDeployment $one): int => $one->id, $can[$order->id]));
    }

    #[Test]
    public function without_money_only_what_costs_none_goes_on(): void
    {
        config(['premier.ai.breaker.enabled' => false]);
        $this->anApprovedModel(local: false);
        $http = new Factory;
        $http->preventStrayRequests()->fake();
        $this->app->instance(Factory::class, $http);

        // Nobody set a budget: no model is asked, and what is worked out from records is there all the same.
        $order = $this->queued($this->oursOffice, terms: ['model' => ['policy' => 'any', 'allowed' => ['test-model']]], order: ['expects' => ['words' => true]]);
        $this->work();
        self::assertSame([Stage::Completed, 'skipped'], [$this->stageOf($order), $this->lastRun($order)->steps->firstWhere('kind', 'words')->state]);
        self::assertSame(0, $http->recorded()->count());

        // The time this piece of work was given is used up in its first step. The second is not begun, and somebody is asked.
        $this->skillsDo(['executive_brief' => function (): SkillResult {
            $this->travel(4)->minutes();

            return self::found();
        }, 'business_signals' => self::found('3', 'signals')]);
        $over = $this->queued($this->oursOffice, 'area_brief', order: ['limits' => ['seconds' => 200]]);
        $this->work();
        self::assertSame([Stage::Blocked, WhyNot::OUT_OF_TIME], [$this->stageOf($over), $over->stage_reason]);
        self::assertSame([1, 0], [$this->skillsHere->times('executive_brief'), $this->skillsHere->times('business_signals')]);
    }

    #[Test]
    public function an_employee_whose_results_come_back_is_told_of_and_not_changed(): void
    {
        $this->checksSay(false);
        foreach (range(1, 3) as $i) {
            $this->queued($this->oursOffice, for: $this->analyst);
            $this->work();
            $this->work();
        }
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        self::assertContains('Results of an employee are sent back again and again', $this->toldTo($this->owner, NotificationTypes::WORKFORCE_TROUBLE));
        self::assertSame(['active', 2], $this->pastTheDoors(fn (): array => [$this->analyst->refresh()->state, $this->analyst->level]));
    }

    #[Test]
    public function a_worker_that_dies_is_followed_by_one_that_goes_on(): void
    {
        // Far from midnight: what was read on one day is read again on the next.
        $this->travelTo(CarbonImmutable::parse('2027-07-14 09:00', 'Asia/Kuwait'));
        $this->skillsDo(['executive_brief' => self::found(), 'business_signals' => static function (): SkillResult {
            static $times = 0;

            return ++$times === 1 ? throw new \Error('The worker is gone') : self::found('3', 'signals');
        }]);
        $order = $this->queued($this->oursOffice, 'area_brief');
        // Cut off between two steps: nobody says goodbye, the lease simply runs out.
        $this->pastTheDoors(static fn () => WorkforceRun::saved(static function (WorkforceRun $run): void {
            if (Cache::pull('dies') !== null) {
                throw new \Error('Gone');
            }
        }));
        $this->work();
        $run = $this->lastRun($order);
        $this->pastTheDoors(static fn () => WorkforceRun::query()->whereKey($run->id)->where('state', '<>', 'ended')->update(['lease_until' => now()->subMinute()->utc()]));
        for ($i = 0; $i < 4 && $this->stageOf($order) !== Stage::Completed; $i++) {
            $this->travel(10)->minutes();
            $this->work();
        }
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        self::assertSame(1, $this->skillsHere->times('executive_brief'));
    }
}

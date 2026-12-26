<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Office;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Contracts\StateMapping;
use App\Domain\Workforce\Office\Seen;
use App\Domain\Workforce\Office\Stands;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Staff\WorksToday;
use App\Jobs\Workforce\CarryARun;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use App\Models\WorkforceReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksAtAnOffice;
use Tests\TestCase;

/** An office lives through its days: each state is brought about by what really happens, and goes again with it. */
final class HowSomebodyStandsTest extends TestCase
{
    use LooksAtAnOffice;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::WORKFORCE_STOP, P::WORKFORCE_ASSIGN]);
        $this->checksSay(true);
        $this->reviewsAreKept();
        $this->testsSay(true);
        Queue::fake([CarryARun::class]);
    }

    #[Test]
    public function a_piece_of_work_is_seen_from_its_queue_to_what_came_of_it(): void
    {
        $seen = [];
        $this->skillsDo(['sales' => function () use (&$seen): SkillResult {
            $seen[] = $this->look();

            return self::found();
        }]);
        $order = $this->queued($this->oursOffice);
        $layla = $this->oneOf($order);
        $this->furnish();

        $before = $this->figure($layla);
        self::assertSame(['queued', 'sits_at_desk', 'none', false, 1], [$before['state'], $before['posture'], $before['mark'], $before['is_at_work'], $before['waiting']]);

        $this->work();
        $busy = self::among($seen[0], $layla);
        self::assertSame(['working', 'works_at_desk', 'busy', true, (int) $order->id, 'Look at the margin'], [$busy['state'], $busy['posture'], $busy['mark'], $busy['is_at_work'], $busy['doing']['order'], $busy['doing']['title']]);
        $steps = $this->lastRun($order)->steps_known;
        self::assertSame([$steps, true], [$busy['doing']['steps_known'], $busy['doing']['steps_done'] < $steps], 'Progress is steps that were done, of those there are.');
        self::assertSame($busy['desk']['seat'], $busy['seat']);
        self::assertSame([1, 5], [$seen[0]['counts']['at_work'], $seen[0]['poll_after']]);

        self::assertSame(Stage::Completed, $this->stageOf($order));
        $after = $this->figure($layla);
        self::assertSame(['done', 'sits_at_desk', 'done', false, (int) $order->id], [$after['state'], $after['posture'], $after['mark'], $after['is_at_work'], $after['doing']['order']]);

        $this->travel(11)->minutes();
        $idle = $this->look();
        self::assertSame(['available', null, 0], [self::among($idle, $layla)['state'], self::among($idle, $layla)['doing'], $idle['counts']['at_work']]);
        self::assertSame(20, $idle['poll_after']);
    }

    /** @return iterable<string, array{0: SkillResult, 1: string, 2: string}> */
    public static function endsWithoutAResult(): iterable
    {
        yield 'it asks' => [self::found(), 'waiting_answer', 'waits_at_desk'];
        yield 'it needs a yes' => [new SkillResult(SkillResult::REFUSED, 'needs_approval', unknown: ['approval:7']), 'waiting_approval', 'waits_at_desk'];
    }

    #[Test]
    #[DataProvider('endsWithoutAResult')]
    public function whoever_needs_somebody_waits_and_types_nothing(SkillResult $gives, string $state, string $posture): void
    {
        $this->skillsDo(['sales' => $gives], $state !== 'waiting_answer' ? [] : ['sales' => ['input' => ['type' => 'object', 'required' => ['days'], 'properties' => ['days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365]]]]]);
        $order = $this->queued($this->oursOffice);
        $this->furnish();
        $this->work();

        $one = $this->figure($this->oneOf($order));
        self::assertSame([$state, $posture, 'waits', false], [$one['state'], $one['posture'], $one['mark'], $one['is_at_work']], (string) $order->refresh()->stage_reason);
    }

    #[Test]
    public function nobody_is_drawn_at_work_without_a_run_that_is_heard_of(): void
    {
        $seen = null;
        $this->skillsDo(['sales' => function () use (&$seen): SkillResult {
            $this->travel(4)->minutes();
            $seen = $this->look();
            $this->travelBack();

            return self::found();
        }]);
        $order = $this->queued($this->oursOffice);
        $this->furnish();
        $this->work();
        $silent = self::among($seen, $this->oneOf($order));
        self::assertSame(['unknown', 'sits_at_desk', 'old', 'nothing_heard', false], [$silent['state'], $silent['posture'], $silent['mark'], $silent['why']['key'], $silent['is_at_work']]);
        self::assertNotNull($silent['last_heard']);

        // The board alone says that this runs. No run stands behind it.
        $omar = $this->employ($this->oursOffice, as: ['name_en' => 'Omar']);
        $this->order($this->oursOffice, $omar, ['stage' => 'running', 'stage_at' => now(), 'stage_reason' => 'after_another']);
        self::assertSame(['unknown', false], [$this->figure($omar)['state'], $this->figure($omar)['is_at_work']]);
    }

    /** @return iterable<string, array{0: string}> */
    public static function scopes(): iterable
    {
        yield 'one piece of work' => [WorkforceHold::RUN];
        yield 'a department' => [WorkforceHold::DEPARTMENT];
        yield 'an office' => [WorkforceHold::OFFICE];
        yield 'everything' => [WorkforceHold::EVERYTHING];
    }

    #[Test]
    #[DataProvider('scopes')]
    public function what_a_hold_stopped_comes_to_rest_and_is_at_rest(string $scope): void
    {
        $seen = $hold = null;
        $this->skillsDo(['sales' => function () use (&$seen, &$hold, $scope, &$order): SkillResult {
            $hold = $this->hold($scope, match ($scope) {
                WorkforceHold::RUN => (int) $order->id,
                WorkforceHold::DEPARTMENT => (int) $this->oneOf($order)->department_id,
                default => null,
            });
            $seen = $this->look();

            return self::found();
        }]);
        $order = $this->queued($this->oursOffice);
        $layla = $this->oneOf($order);
        $this->pastTheDoors(fn () => $layla->update(['department_id' => WorkforceDepartment::query()->create(['office_id' => $this->oursOffice->id, 'key' => 'finance', 'name_en' => 'Finance', 'name_ar' => 'المالية'])->id]));
        $this->furnish();
        $this->work();

        self::assertSame(['stopping', 'stands_by', 'stopped', false, 'held_'.$scope], [...self::standing(self::among($seen, $layla)), self::among($seen, $layla)['why']['key']]);
        $held = $this->figure($layla);
        self::assertSame(['paused', 'stands_by', 'stopped', false], self::standing($held));
        self::assertSame($scope === WorkforceHold::OFFICE || $scope === WorkforceHold::EVERYTHING ? [$scope] : [], array_column($this->look()['office']['holds'], 'scope'));

        $this->lift($hold);
        self::assertNotSame('paused', $this->figure($layla)['state']);
    }

    #[Test]
    public function whoever_is_paused_leaves_an_empty_chair_and_comes_back_to_it(): void
    {
        $layla = $this->employ($this->oursOffice);
        $this->furnish();
        $desk = $this->figure($layla)['desk'];
        self::assertSame('available', $this->figure($layla)['state']);

        $hold = $this->hold(WorkforceHold::EMPLOYEE, (int) $layla->id);
        $gone = $this->figure($layla);
        self::assertSame(['off', 'away', 'off', false], self::standing($gone));
        self::assertSame([null, null, $desk], [$gone['room'], $gone['seat'], $gone['desk']], 'The desk stays theirs, and nobody sits at it.');

        $this->lift($hold);
        self::assertSame(['available', $desk], [$this->figure($layla)['state'], $this->figure($layla)['desk']]);
    }

    #[Test]
    public function one_who_does_not_work_today_is_not_in_the_office_and_one_being_prepared_is_not_in_the_picture(): void
    {
        $later = $this->employ($this->oursOffice);
        $this->pastTheDoors(static fn () => $later->update(['from_on' => now()->addDays(9)->toDateString()]));
        $draft = $this->employ($this->oursOffice, state: WorkforceDeployment::DRAFT);

        self::assertSame(['off', 'begins_later'], [$this->figure($later)['state'], $this->figure($later)['why']['key']]);
        self::assertNull($this->figure($draft));
        self::assertSame('off', $this->of($draft)->state);
    }

    #[Test]
    public function that_one_is_paused_says_nothing_of_another_with_the_same_days(): void
    {
        $paused = $this->employ($this->oursOffice, state: WorkforceDeployment::SUSPENDED);
        $later = $this->employ($this->oursOffice, as: ['name_en' => 'Sami']);
        $this->pastTheDoors(static fn () => collect([$paused, $later])->each->update(['from_on' => now()->addDays(9)->toDateString()]));

        self::assertSame(['off', 'employee_suspended'], [$this->figure($paused)['state'], $this->figure($paused)['why']['key']]);
        self::assertSame(['off', 'begins_later'], [$this->figure($later)['state'], $this->figure($later)['why']['key']]);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string, 3: string}> */
    public static function stages(): iterable
    {
        yield 'failed' => ['failed', 'failed', 'stands_by', 'failed'];
        yield 'blocked' => ['blocked', 'blocked', 'stands_by', 'stopped'];
        yield 'paused' => ['paused', 'paused', 'stands_by', 'stopped'];
        yield 'handed in for its look' => ['in_review', 'reviewing', 'waits_at_desk', 'review'];
        yield 'waits for other work' => ['waiting', 'queued', 'sits_at_desk', 'none'];
        yield 'called off' => ['cancelled', 'available', 'sits_at_desk', 'none'];
    }

    #[Test]
    #[DataProvider('stages')]
    public function a_stage_of_the_board_is_seen_by_its_own_state(string $stage, string $state, string $posture, string $mark): void
    {
        $layla = $this->employ($this->oursOffice);
        $this->order($this->oursOffice, $layla, ['stage' => $stage, 'stage_at' => now(), 'stage_reason' => 'after_another']);
        $this->furnish();

        self::assertSame([$state, $posture, $mark, false], self::standing($this->figure($layla)));
    }

    #[Test]
    public function of_several_pieces_of_work_what_runs_is_seen_and_the_rest_lies_on_the_desk(): void
    {
        $seen = null;
        $this->skillsDo(['sales' => function () use (&$seen): SkillResult {
            $seen = $this->look();

            return self::found();
        }]);
        $order = $this->queued($this->oursOffice);
        $layla = $this->oneOf($order);
        $this->order($this->oursOffice, $layla, ['stage' => 'failed', 'stage_at' => now(), 'stage_reason' => 'after_another']);
        $this->order($this->oursOffice, $layla, ['stage' => 'waiting', 'stage_at' => now(), 'stage_reason' => 'after_another']);
        $this->furnish();
        $this->work();

        $busy = self::among($seen, $layla);
        self::assertSame(['working', 1], [$busy['state'], $busy['waiting']]);
        self::assertSame([explode(':', $busy['desk']['seat'])[0] => 1], (array) $seen['counts']['pieces']);
        self::assertSame('failed', $this->figure($layla)['state'], 'What nobody settled comes before what waits and what is done.');
    }

    #[Test]
    public function a_look_that_waits_for_an_employee_is_waiting_work_and_no_look(): void
    {
        [$layla, $audits] = [$this->employ($this->oursOffice), $this->employ($this->oursOffice, as: ['name_en' => 'Salma'])];
        $order = $this->order($this->oursOffice, $layla, ['stage' => 'in_review', 'stage_at' => now(), 'stage_reason' => 'after_another']);
        $this->pastTheDoors(function () use ($order, $layla, $audits): void {
            $made = WorkforceDeliverable::query()->create(['office_id' => $order->office_id, 'order_id' => $order->id, 'number' => 1, 'content' => [], 'digest' => str_repeat('a', 64), 'plan_version' => 1, 'deployment_id' => $layla->id, 'version_id' => $layla->version_id, 'state' => 'in_review']);
            WorkforceReview::query()->create(['office_id' => $order->office_id, 'order_id' => $order->id, 'deliverable_id' => $made->id, 'kind' => 'due', 'level' => 'reviewer', 'why' => 'its_level', 'reviewer_deployment_id' => $audits->id, 'answers_to' => $this->insider->id, 'worker_id' => $layla->id, 'digest' => str_repeat('a', 64), 'plan_version' => 1]);
        });

        $picture = $this->look();
        self::assertSame(['queued', 'a_look_waits_for_it', false], [self::among($picture, $audits)['state'], self::among($picture, $audits)['why']['key'], self::among($picture, $audits)['is_at_work']]);
        self::assertSame(1, $picture['counts']['reviews_waiting']);
    }

    #[Test]
    public function a_look_at_closed_work_is_shown_as_work_and_not_as_a_look(): void
    {
        [$layla, $audits] = [$this->employ($this->oursOffice), $this->employ($this->oursOffice, as: ['name_en' => 'Salma'])];
        $needs = [P::FINANCE_VIEW_PROFIT];
        $order = $this->order($this->oursOffice, $layla, ['stage' => 'in_review', 'stage_at' => now(), 'needs' => $needs]);
        $this->pastTheDoors(function () use ($order, $layla, $audits, $needs): void {
            $made = WorkforceDeliverable::query()->create(['office_id' => $order->office_id, 'order_id' => $order->id, 'number' => 1, 'content' => [], 'digest' => str_repeat('a', 64), 'plan_version' => 1, 'deployment_id' => $layla->id, 'version_id' => $layla->version_id, 'state' => 'in_review', 'needs' => $needs]);
            WorkforceReview::query()->create(['office_id' => $order->office_id, 'order_id' => $order->id, 'deliverable_id' => $made->id, 'kind' => 'due', 'level' => 'reviewer', 'why' => 'its_level', 'reviewer_deployment_id' => $audits->id, 'answers_to' => $this->insider->id, 'worker_id' => $layla->id, 'digest' => str_repeat('a', 64), 'plan_version' => 1, 'needs' => $needs]);
        });
        $told = static fn (array $picture): array => [self::among($picture, $audits)['state'], self::among($picture, $audits)['why']['key'], self::among($picture, $audits)['is_withheld'], $picture['counts']['reviews_waiting']];

        self::assertSame(['queued', 'withheld', true, 0], $told($this->look()));
        self::assertSame(['queued', 'a_look_waits_for_it', false, 1], $told($this->look($this->owner)));
        self::assertSame([null, true], $this->inOffice($this->oursOffice, $this->insider, static function (WorkforceOffice $office, User $reader) use ($audits): array {
            $alone = app(StateMapping::class)->ofAnEmployee($audits, $reader);

            return [$alone->why, $alone->isWithheld];
        }), 'One who is asked for alone is told as in the picture.');
    }

    /** @return iterable<string, array{0: bool}> */
    public static function firstOrLast(): iterable
    {
        yield 'the assistant came first' => [true];
        yield 'the assistant came last' => [false];
    }

    #[Test]
    #[DataProvider('firstOrLast')]
    public function an_assistant_whose_person_left_is_off_and_the_others_of_the_office_are_not(bool $first): void
    {
        $person = $this->userWith([P::STRATEGY_VIEW, P::LEGAL_VIEW, P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $assistant = null;
        $taken = function () use (&$assistant, $person): void {
            $assistant = $this->employ($this->oursOffice, as: ['name_en' => 'Hala', 'kind' => WorkforceEmployee::PERSONAL, 'for_user_id' => $person->id]);
        };
        $first && $taken();
        $others = [$this->employ($this->oursOffice, as: ['name_en' => 'Sami']), $this->employ($this->oursOffice, as: ['name_en' => 'Tala'])];
        $first || $taken();
        $this->furnish();
        $person->update(['is_active' => false]);

        $picture = $this->look();
        $hers = self::among($picture, $assistant);
        self::assertSame(['off', 'its_person_is_not_here', 'The person this assistant works for is no longer in this office.'], [$hers['state'], $hers['why']['key'], $hers['why']['en']]);
        foreach ($others as $one) {
            self::assertSame(['available', null], [self::among($picture, $one)['state'], self::among($picture, $one)['why']]);
        }
        self::assertSame([1, 2], [$picture['counts']['states']['off'], $picture['counts']['states']['available']]);
    }

    #[Test]
    public function every_reason_not_to_work_today_has_its_own_words(): void
    {
        foreach (['begins_later', ...WorksToday::OVER] as $reason) {
            foreach (['en', 'ar'] as $locale) {
                self::assertTrue(trans()->has('workforce_office.why.'.$reason, $locale, false), $reason.' in '.$locale);
            }
        }
    }

    #[Test]
    public function whoever_does_not_reach_the_office_any_more_is_not_in_it(): void
    {
        $gone = $this->userWith([P::STRATEGY_VIEW, P::LEGAL_VIEW, P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $this->pastTheDoors(fn () => WorkforcePerson::query()->create(['office_id' => $this->oursOffice->id, 'user_id' => $gone->id, 'part' => 'member', 'standing' => 'available', 'standing_at' => now()]));
        $task = $this->order($this->oursOffice, null, ['stage' => 'running', 'stage_at' => now()]);
        $this->pastTheDoors(fn () => $task->task()->withoutGlobalScopes()->update(['assigned_to' => $gone->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now()]));
        $this->furnish();
        $told = function () use ($gone): array {
            $this->app->forgetScopedInstances();
            $picture = $this->look();
            $house = array_find($this->actingAs($this->insider, 'sanctum')->getJson('/api/v1/workforce/mine/houses')->json('data'), fn (array $one): bool => $one['office_id'] === (int) $this->oursOffice->id);

            return [self::among($picture, $gone)['state'] ?? null, $picture['counts']['at_work'], $picture['counts']['people'], $house['at_work'], $house['of']];
        };
        self::assertSame(['working', 1, 1, 1, 1], $told());

        $gone->update(['is_active' => false]);
        self::assertSame([null, 0, 0, 0, 0], $told(), 'The account was turned off.');

        $gone->update(['is_active' => true]);
        self::assertSame(1, $told()[2]);
        $gone->companyAccess()->delete();
        self::assertSame([null, 0, 0, 0, 0], $told(), 'The company was taken from them.');
    }

    #[Test]
    public function people_are_seen_as_they_said_or_at_what_they_began(): void
    {
        $me = $this->pastTheDoors(fn (): WorkforcePerson => WorkforcePerson::query()->create(['office_id' => $this->oursOffice->id, 'user_id' => $this->insider->id, 'part' => 'manager', 'title_en' => 'Head', 'title_ar' => 'رئيس']));
        $this->furnish();
        self::assertSame(['unknown', 'away', 'none', false], self::standing($this->figure($this->insider)), 'Nobody said that they are there.');

        foreach (['available' => ['available', 'sits_at_desk', 'none', false], 'busy' => ['working', 'sits_at_desk', 'busy', false], 'away' => ['off', 'away', 'off', false], 'off' => ['off', 'away', 'off', false]] as $said => $seen) {
            $this->pastTheDoors(static fn () => $me->update(['standing' => $said, 'standing_at' => now(), 'standing_until' => null]));
            self::assertSame($seen, self::standing($this->figure($this->insider)), $said);
        }

        $this->pastTheDoors(static fn () => $me->update(['standing' => 'away', 'standing_until' => now()->addHour()]));
        $order = $this->order($this->oursOffice, null, ['stage' => 'running', 'stage_at' => now(), 'stage_reason' => 'after_another']);
        $this->pastTheDoors(fn () => $order->task()->withoutGlobalScopes()->update(['assigned_to' => $this->insider->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now()]));
        self::assertSame('off', $this->figure($this->insider)['state'], 'Their word holds, whatever lies on their desk.');

        $this->travel(61)->minutes();
        $works = $this->figure($this->insider);
        self::assertSame(['working', 'works_at_desk', 'busy', true, (int) $order->id, 'human'], [...self::standing($works), $works['doing']['order'], $works['being']]);
    }

    #[Test]
    public function the_lists_and_the_picture_are_told_by_the_same_table(): void
    {
        foreach (['blocked', 'needs_answer', 'in_review', 'queued'] as $stage) {
            $one = $this->employ($this->oursOffice);
            $this->order($this->oursOffice, $one, ['stage' => $stage, 'stage_at' => now(), 'stage_reason' => 'after_another']);
            self::assertSame($this->figure($one)['state'], $this->of($one)->state);
        }
    }

    #[Test]
    public function every_row_is_written_down_and_drawn_by_what_the_engine_knows(): void
    {
        $written = [];
        preg_match_all('/^\| `([a-z_]+)` \|[^|]+\| `([a-z_]+)` \| `([a-z_]+)` \| `([a-z_]+)` \| ([a-z]+) \|$/m', (string) file_get_contents(base_path('../docs/v6/OFFICE_DESIGN_AND_STATE_MAPPING.md')), $rows, PREG_SET_ORDER);

        foreach ($rows as [, $row, $state, $posture, $mark, $place]) {
            $written[$row] = [$state, $posture, $mark, $place];
        }

        $table = [];

        foreach (Seen::cases() as $one) {
            $table[$one->value] = [$one->state(), $one->posture(), $one->mark(), $one->place()];
            self::assertContains($one->state(), Stands::STATES);
        }

        self::assertSame($table, $written, 'The same rows in the same order: the first that is true holds.');
        self::assertSame([], array_diff(Stands::STATES, array_column($table, 0)), 'Every state can come about.');

        $contract = (string) file_get_contents(resource_path('js/office/contract.js'));
        self::assertSame(1, preg_match('/POSTURES = \{(.*?)\n\};/s', $contract, $postures));
        self::assertSame(1, preg_match("/MARKS = \[([^\]]+)\]/", $contract, $marks));

        foreach ($table as $row => [, $posture, $mark, $place]) {
            self::assertStringContainsString("'{$mark}'", $marks[1], $row);
            self::assertSame(1, preg_match("/^    {$posture}: \[([^\]]*)\]/m", $postures[1], $kinds), $row);
            // What is done at a desk is done where one works, at a table where one meets, before the wall standing.
            self::assertStringContainsString(['desk' => "'work'", 'table' => "'meet'", 'board' => "'stand'", 'none' => ''][$place], $kinds[1], $row);
        }

        foreach (['en', 'ar'] as $locale) {
            foreach (Stands::STATES as $state) {
                self::assertTrue(trans()->has('workforce_office.states.'.$state, $locale, false), $state);
            }
        }
    }

    /** @return array{0: string, 1: string, 2: string, 3: bool} */
    private static function standing(array $figure): array
    {
        return [$figure['state'], $figure['posture'], $figure['mark'], $figure['is_at_work']];
    }

    private function of(WorkforceDeployment $one): Stands
    {
        return $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $reader): Stands => app(StateMapping::class)->ofAnEmployee($one, $reader));
    }

    private function oneOf(WorkforceOrder $order): WorkforceDeployment
    {
        return $this->pastTheDoors(static fn (): WorkforceDeployment => WorkforceDeployment::query()->findOrFail($order->deployment_id));
    }

    private function work(): void
    {
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
    }
}

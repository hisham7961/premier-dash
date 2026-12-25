<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\RunCarrier;
use App\Domain\Workforce\Work\RunTurns;
use App\Jobs\Workforce\CarryARun;
use App\Models\Approval;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use App\Models\WorkforceRunStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** One piece of work from the queue to its end, and every end there is. */
final class CarriedOutTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices();
        $this->checksSay(true);
        $this->reviewsAreKept();
        Queue::fake([CarryARun::class]);
    }

    #[Test]
    public function it_is_done_step_by_step_and_completed_by_a_result_that_passed(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->oursOffice);
        $this->begin($order);
        $this->begin($order);
        self::assertSame(1, $this->pastTheDoors(static fn (): int => WorkforceRun::query()->count()));

        $this->aWorkerComes();

        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        $run = $this->lastRun($order);
        self::assertSame(['ended', 'completed', 1, 4, 4], [$run->state, $run->outcome, $run->attempt, $run->steps_done, $run->steps_known]);
        self::assertSame(['recall', 'skill', 'result', 'check'], $run->steps->pluck('kind')->all());
        self::assertSame(['done'], $run->steps->pluck('state')->unique()->values()->all());
        $made = $this->results($order)->sole();
        self::assertSame(['passed', 1, $run->id], [$made->state, $made->number, $made->run_id]);
        self::assertSame('120.500', $made->result()->figures[0]['figure']->value);
        self::assertStringContainsString('120.50 KWD', $made->content['answer'][0]['en']);
        self::assertStringNotContainsString('workforce_work.', json_encode($made->content, JSON_UNESCAPED_UNICODE));
        self::assertSame($made->digest, $made->result()->digest());

        // A worker that comes once more finds nothing, and nothing is asked again.
        $this->aWorkerComes();
        self::assertSame(1, $this->skillsHere->times('sales'));
    }

    #[Test]
    public function what_goes_wrong_is_tried_again_after_a_growing_pause_and_then_it_failed(): void
    {
        $this->skillsDo(['sales' => static fn (): never => throw new RuntimeException('Invented')]);
        $order = $this->queued($this->oursOffice);
        $pauses = [];

        foreach ([1, 2, 3] as $attempt) {
            $this->begin($order);
            $this->aWorkerComes();
            $run = $this->lastRun($order);
            self::assertSame($attempt, $run->attempt);

            if ($attempt < 3) {
                self::assertSame([Stage::RetryScheduled, 'retry', 'went_wrong'], [$this->stageOf($order), $run->outcome, $run->why]);
                $pauses[] = now()->diffInSeconds($order->retry_at);
                $this->artisan('premier:workforce-turns');
                self::assertSame(Stage::RetryScheduled, $this->stageOf($order));
                $this->travelTo($order->retry_at->addSecond());
                $this->artisan('premier:workforce-turns');
                self::assertSame(Stage::Queued, $this->stageOf($order));
            }
        }

        self::assertGreaterThan($pauses[0] * 3, $pauses[1]);
        self::assertSame([Stage::Failed, 'went_wrong'], [$this->stageOf($order), $order->stage_reason]);
        self::assertCount(0, $this->results($order));
    }

    #[Test]
    public function what_a_skill_is_not_let_to_do_stops_the_work_with_its_reason_and_only_an_optional_step_is_left_out(): void
    {
        $this->skillsDo(['executive_brief' => self::found(), 'business_signals' => SkillResult::without(SkillResult::REFUSED, 'not_permitted')]);
        $order = $this->queued($this->oursOffice, 'area_brief');
        $this->begin($order);
        $this->aWorkerComes();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        $said = $this->results($order)->sole()->content;
        self::assertEquals([['part' => 'business_signals', 'key' => 'not_permitted']], $said['unknown']);
        self::assertSame(['done', 'refused'], array_column($said['parts'], 'state'));

        $this->skillsDo(['executive_brief' => SkillResult::without(SkillResult::REFUSED, 'not_permitted'), 'business_signals' => self::found()]);
        $order = $this->queued($this->oursOffice, 'area_brief');
        $this->begin($order);
        $this->aWorkerComes();
        self::assertSame([Stage::Blocked, 'not_permitted'], [$this->stageOf($order), $order->stage_reason]);
        self::assertSame(0, $this->skillsHere->times('business_signals'));
        self::assertSame('refused', $this->lastRun($order)->steps->firstWhere('kind', 'skill')->state);
    }

    #[Test]
    public function an_approval_names_the_act_a_rule_wants_a_yes_for_and_none_where_a_question_was_asked(): void
    {
        foreach ([['why:policy_wants_approval', ['read_records']], ['why:something_else', []]] as [$why, $acts]) {
            $this->skillsDo(['sales' => new SkillResult(SkillResult::REFUSED, 'needs_approval', unknown: ['approval:workforce.work.approve', $why])]);
            $order = $this->queued($this->oursOffice);
            $this->begin($order);
            $this->aWorkerComes();
            self::assertSame(Stage::NeedsApproval, $this->stageOf($order));
            self::assertSame($acts, Approval::query()->withoutGlobalScopes()->pending()->where('subject_id', $order->id)->sole()->payload['acts']);
        }
    }

    #[Test]
    public function it_waits_for_an_approval_an_answer_or_a_review_and_never_counts_as_done_before(): void
    {
        $this->skillsDo(['sales' => new SkillResult(SkillResult::REFUSED, 'needs_approval', unknown: ['approval:7'])]);
        $order = $this->queued($this->oursOffice);
        $this->begin($order);
        $this->aWorkerComes();
        self::assertSame([Stage::NeedsApproval, 'needs_approval'], [$this->stageOf($order), $this->lastRun($order)->outcome]);

        $this->skillsDo(['sales' => self::found()], ['sales' => ['review' => 'qualified']]);
        $order = $this->queued($this->oursOffice);
        $this->begin($order);
        $this->aWorkerComes();
        self::assertSame([Stage::InReview, 'in_review'], [$this->stageOf($order), $this->results($order)->sole()->state]);
        self::assertSame('qualified', $this->reviewsAsked[0]['kind']);
    }

    #[Test]
    public function a_result_that_does_not_pass_is_worked_over_once_and_then_somebody_looks(): void
    {
        $this->checksSay(false);
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->oursOffice);
        $this->begin($order);
        $this->aWorkerComes();
        self::assertSame([Stage::RetryScheduled, 'it_did_not_pass'], [$this->stageOf($order), $order->stage_reason]);
        $this->travelTo($order->retry_at->addSecond());
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();

        self::assertSame(Stage::InReview, $this->stageOf($order));
        self::assertSame(['sent_back', 'in_review'], $this->results($order)->pluck('state')->all());
        // It was read anew, and not put together out of the same.
        self::assertSame(2, $this->skillsHere->times('sales'));
        self::assertSame('figures_differ', $this->results($order)->last()->checks[0]['why']);
    }

    #[Test]
    public function a_worker_that_dies_at_any_step_is_followed_by_one_that_goes_on_behind_it(): void
    {
        foreach (['recall', 'skill', 'result', 'check'] as $at => $kind) {
            $this->skillsDo(['sales' => self::found()]);
            $order = $this->queued($this->oursOffice);
            $this->begin($order);
            $this->diesWhen($kind, $order);
            self::assertSame(Stage::Running, $this->stageOf($order), $kind);

            // While it may still be alive nobody touches it.
            $this->aWorkerComes();
            self::assertSame(1, $this->lastRun($order)->steps->where('state', WorkforceRunStep::RUNNING)->count(), $kind);
            $this->travel(4)->minutes();
            $this->aWorkerComes();

            $run = $this->lastRun($order);
            self::assertSame([Stage::Completed, 1, 1, 1], [$this->stageOf($order), $run->number, $run->taken_up, $run->attempt], $kind);
            self::assertSame($kind === 'skill' ? 2 : 1, $run->steps->firstWhere('kind', $kind)->tries >= 2 ? $this->skillsHere->times('sales') : 0, $kind);
            self::assertCount(1, $this->results($order), $kind);
        }
    }

    #[Test]
    public function what_leaves_something_behind_is_not_done_twice_when_it_was_cut_off(): void
    {
        $this->skillsDo(['open_task' => self::found()], ['open_task' => ['effect' => 'draft']]);
        $order = $this->queued($this->oursOffice, 'skill:open_task');
        $this->begin($order);
        $this->diesWhen('skill', $order);
        $this->travel(4)->minutes();
        $this->aWorkerComes();
        self::assertSame([Stage::Blocked, 'cut_off_in_the_middle'], [$this->stageOf($order), $order->stage_reason]);
        self::assertSame(1, $this->skillsHere->times('open_task'));
        self::assertSame('unclear', $this->lastRun($order)->steps->firstWhere('kind', 'skill')->state);
    }

    #[Test]
    public function told_to_stop_it_ends_at_the_next_step_and_what_was_made_too_late_is_kept_back(): void
    {
        $order = null;
        $this->skillsDo(['sales' => function () use (&$order): SkillResult {
            $by = $this->pastTheDoors(fn (): ActingFor => ActingFor::person($this->insider, $this->oursOffice));
            self::assertSame([], $this->boardOf()->cancel($order, $by, 'No longer wanted'));
            self::assertSame(Stage::Stopping, $this->stageOf($order));

            return self::found();
        }]);
        $order = $this->queued($this->oursOffice);
        $this->begin($order);
        $this->aWorkerComes();
        self::assertSame(Stage::Cancelled, $this->stageOf($order));
        self::assertSame(['ended', 'cancelled'], [$this->lastRun($order)->state, $this->lastRun($order)->outcome]);
        self::assertSame(['kept_back', 'came_too_late'], [$this->results($order)->sole()->state, $this->results($order)->sole()->why]);
        self::assertSame(WorkforceDeliverable::KEPT_BACK, $this->results($order)->sole()->state);
    }

    private function begin(WorkforceOrder $order): void
    {
        $this->pastTheDoors(function () use ($order): void {
            $order->refresh()->load(['deployment.version', 'behalf', 'office']);
            self::assertNotNull(app(Runner::class)->begin($order, ActingFor::employee($order->deployment, $order->behalf, $order->office, [], $order))->run);
        });
    }

    /** The worker is gone in the middle of a step: that it began is written, and nothing after it. */
    private function diesWhen(string $kind, WorkforceOrder $order): void
    {
        $level = DB::transactionLevel();
        WorkforceRunStep::saved(static function (WorkforceRunStep $step) use ($kind): void {
            if ($step->kind === $kind && $step->state === WorkforceRunStep::DONE && $step->tries === 1) {
                throw new KilledHere;
            }
        });

        try {
            $this->aWorkerCarries();
            self::fail('Nothing was cut off.');
        } catch (KilledHere) {
            self::assertSame($level, DB::transactionLevel());
        } finally {
            WorkforceRunStep::flushEventListeners();
        }
    }

    private function aWorkerCarries(): void
    {
        $mine = app(RunTurns::class)->claim();
        app(RunCarrier::class)->carry($mine['run'], $mine['lease']);
    }
}

final class KilledHere extends RuntimeException {}

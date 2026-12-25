<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Orders\OrderMoves;
use App\Domain\Workforce\Orders\Stage;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** Every move of a piece of work, by everybody who could try it. */
final class MovesOfAnOrderTest extends TestCase
{
    use RefreshDatabase;
    use WorkInAnOffice;

    #[Test]
    public function every_move_happens_whole_or_not_at_all_for_every_kind_of_actor(): void
    {
        $this->openTheWork();
        $layla = $this->employ($this->oursOffice);
        $hands = [Actor::PERSON => Actor::person($this->insider), Actor::EMPLOYEE => Actor::employee($layla), Actor::PLATFORM => Actor::platform()];
        $made = $refused = 0;

        foreach (Stage::cases() as $from) {
            $order = $this->standing($layla, $from);
            $facts = ['note' => 'Invented', 'answer' => $this->say($order, WorkforceOrderNote::ANSWER), 'approval' => $this->approval($order), 'deliverable' => 7, 'retry_at' => now()->addHour()];
            $this->passed[(int) $order->id] = 7;
            $before = [$this->now($order)->getAttributes(), $this->now($order)->task->getAttributes(), count($this->told($order)), DB::table('audit_logs')->count()];

            foreach (Stage::cases() as $to) {
                foreach ($hands as $actor) {
                    DB::beginTransaction();
                    $problems = $this->board()->move($this->now($order), $to, $actor, 'invented_reason', $facts);
                    $now = $this->now($order);
                    // Only the work of a person is finished by a word.
                    $may = OrderMoves::may($from, $to, $actor) && ! ($to === Stage::Closed && $from !== Stage::Completed);
                    $case = "{$from->value} to {$to->value} by {$actor->kind}: ".implode(', ', $problems);

                    if ($may) {
                        $this->assertSame([], $problems, $case);
                        $this->assertSame([$to, $to->task(), $order->lock_version + 1], [$now->stage, $now->task->state, $now->lock_version], $case);
                        $this->assertSame([$before[2] + 1, $before[3] + 1], [count($this->told($order)), DB::table('audit_logs')->count()], $case);
                        $made++;
                    } else {
                        $this->assertSame(['this_cannot_happen_now'], $problems, $case);
                        $this->assertEquals([$before[0], $before[1], $before[2], $before[3]], [$now->getAttributes(), $now->task->getAttributes(), count($this->told($order)), DB::table('audit_logs')->count()], $case);
                        $refused++;
                    }

                    DB::rollBack();
                }
            }
        }

        $this->assertSame(18 * 18 * 3, $made + $refused);
        $this->assertGreaterThan(200, $made);
    }

    #[Test]
    public function an_end_is_left_only_by_a_person_who_opens_it_again(): void
    {
        foreach ([Stage::Completed, Stage::Closed, Stage::Cancelled] as $end) {
            $this->assertSame([], OrderMoves::from($end, Actor::employee((new WorkforceDeployment)->forceFill(['id' => 1]))));
            $this->assertNotContains(Stage::Reopened, OrderMoves::from($end, Actor::platform()));
            $this->assertContains(Stage::Reopened, OrderMoves::from($end, Actor::person((new User)->forceFill(['id' => 1]))));
        }

        // Nobody gives an employee the word over its own approval, its pause or its end.
        foreach (Stage::cases() as $from) {
            $byItself = OrderMoves::from($from, Actor::employee((new WorkforceDeployment)->forceFill(['id' => 1])));
            $this->assertSame([], array_intersect(array_column($byItself, 'value'), ['paused', 'closed', 'reopened', 'retry_scheduled', 'stopping']));
            $from === Stage::NeedsApproval && $this->assertSame([Stage::Cancelled], $byItself);
        }
    }

    #[Test]
    public function nothing_is_completed_without_the_result_that_passed(): void
    {
        $this->openTheWork();
        $order = $this->take($this->given($this->employ($this->oursOffice)));
        $complete = fn (array $facts, ?Actor $by = null): array => $this->board()->move($this->now($order), Stage::Completed, $by ?? Actor::platform(), 'finished', $facts);

        // None was made, one is claimed that did not pass, another one passed, a person says so, an employee says so.
        $this->assertSame(['no_result_has_passed'], $complete([]));
        $this->assertSame(['no_result_has_passed'], $complete(['deliverable' => 7]));
        $this->passed[(int) $order->id] = 7;
        $this->assertSame(['no_result_has_passed'], $complete(['deliverable' => 8]));
        $this->assertSame(['no_result_has_passed'], $complete(['note' => 'It is done']));
        $this->assertSame(['no_result_has_passed'], $complete(['note' => 'It is done'], Actor::person($this->owner)));
        $this->assertSame(['no_result_has_passed'], $complete(['approval' => $this->approval($order)], Actor::employee($this->now($order)->deployment()->withoutGlobalScopes()->first())));
        // Nor by closing it, which is for what a person did with their own hands.
        $this->assertSame(['this_cannot_happen_now'], $this->board()->close($this->now($order), $this->as($this->owner), 'It is done'));
        $this->assertStands('running', $order);

        $this->assertSame([], $complete(['deliverable' => 7]));
        $this->assertStands('completed', $order);
        $this->assertSame([null, (int) $order->deployment_id], [$this->now($order)->task->completed_by, (int) $this->now($order)->task->completed_by_deployment_id]);
    }

    #[Test]
    public function what_is_open_stays_open_through_a_pause_and_a_new_plan(): void
    {
        $this->openTheWork();
        $order = $this->take($this->given($layla = $this->employ($this->oursOffice)));
        $this->assertSame([], $this->board()->move($order, Stage::NeedsApproval, $this->as($layla, $order), 'leaves_the_company'));
        $early = $this->approval($order, ['decided_at' => now()->subDay()]);

        $this->assertSame([], $this->board()->pause($order, $this->as($this->insider), 'Not today'));
        $this->assertSame(['it_waits_for_an_approval'], $this->board()->move($order, Stage::Queued, Actor::person($this->insider)));
        $this->assertSame([], $this->board()->goOn($order, $this->as($this->insider)));
        $this->assertStands('needs_approval', $order, 'still_open');

        $go = fn (int $approval): array => $this->board()->move($order, Stage::Queued, Actor::platform(), facts: ['approval' => $approval]);
        // Given before it was asked for, for an older aim, for other work, turned down, or by somebody who may not.
        $this->assertSame(['it_waits_for_an_approval'], $go($early));
        $this->assertSame(['it_waits_for_an_approval'], $go($this->approval($order, ['subject_version' => '9'])));
        $this->assertSame(['it_waits_for_an_approval'], $go($this->approval($this->given($layla, ['title' => 'Another']))));
        $this->assertSame(['it_waits_for_an_approval'], $go($this->approval($order, ['status' => Approval::REJECTED])));
        $this->assertSame(['it_waits_for_an_approval'], $go($this->approval($order, ['decided_by' => $this->half->id])));
        $this->assertSame([], $go($this->approval($order)));
        $this->assertStands('queued', $order);
    }

    #[Test]
    public function a_question_is_answered_and_the_work_goes_on_with_the_answer(): void
    {
        $this->openTheWork();
        $order = $this->take($this->given($layla = $this->employ($this->oursOffice)));
        $this->assertSame(['nothing_was_asked'], $this->board()->answer($order, $this->as($this->insider), 'Both'));
        $this->assertSame([], $this->board()->move($order, Stage::NeedsAnswer, $this->as($layla, $order), 'which_brand', ['note' => 'Which brand?']));
        $this->assertStands('needs_answer', $order);
        // An answer from before the question answers nothing, and an empty one is none.
        $this->assertSame(['it_waits_for_an_answer'], $this->board()->move($order, Stage::Queued, Actor::person($this->insider)));
        $this->assertSame(['say_the_answer'], $this->board()->answer($order, $this->as($this->insider), '  '));

        $this->begun = [];
        $this->assertSame([], $this->board()->answer($order, $this->as($this->insider), 'Both of them'));
        $this->assertStands('queued', $order);
        $this->assertSame([[(int) $order->id], 'order.stage:queued'], [$this->begun, last($this->told($order))]);
    }

    private function standing(WorkforceDeployment $layla, Stage $stage): WorkforceOrder
    {
        return $this->order($this->oursOffice, $layla, [
            'stage' => $stage->value, 'stage_reason' => 'invented_reason', 'retry_at' => $stage === Stage::RetryScheduled ? now() : null, 'expects' => ['result' => 'A page'],
        ]);
    }
}

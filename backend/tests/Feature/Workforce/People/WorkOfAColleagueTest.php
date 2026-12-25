<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\People;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderNote;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** Work in the hands of a person: they take it or not, ask, show what speaks for it, and say what was done outside. */
class WorkOfAColleagueTest extends TestCase
{
    use RefreshDatabase;
    use WorkInAnOffice;

    private WorkforceDeployment $layla;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheWork();
        $this->layla = $this->employ($this->oursOffice);
    }

    #[Test]
    public function whoever_was_given_work_says_that_they_do_it_and_only_once(): void
    {
        $order = $this->given($this->insider, by: $this->owner);
        $this->assertContains('accept', $this->mayDo($this->insider, $order));
        $this->assertNotContains('accept', $this->mayDo($this->owner, $order));
        $this->acts($this->owner, $order, 'accept')->assertForbidden();

        $this->assertNotNull($this->acts($this->insider, $order, 'accept')->assertOk()->json('data.accepted_at'));
        $this->assertStands('queued', $order);
        $this->assertNotContains('accept', $this->mayDo($this->insider, $order));
        $this->acts($this->insider, $order, 'accept')->assertUnprocessable();
    }

    #[Test]
    public function an_acceptance_stands_for_the_aim_it_was_given_on(): void
    {
        $order = $this->given($this->insider, by: $this->owner);
        $this->acts($this->insider, $order, 'accept')->assertOk();
        $accepted = fn (): bool => $this->now($order)->acceptedAt() !== null;
        $this->assertTrue($accepted());

        $this->acts($this->owner, $order, 'redirect', ['why' => 'The bank asks for more', 'purpose' => 'Something wholly different'])->assertOk();
        $this->assertSame([false, true], [$accepted(), in_array('accept', $this->mayDo($this->insider, $order), true)]);
        $this->assertNotNull($this->acts($this->insider, $order, 'accept')->assertOk()->json('data.accepted_at'));

        // Finished and taken up again, it is asked of them once more.
        $this->acts($this->insider, $order, 'finish', ['done' => 'Done'])->assertOk();
        $this->acts($this->owner, $order, 'reopen', ['why' => 'A page is missing'])->assertOk();
        $this->assertFalse($accepted());
    }

    #[Test]
    public function what_somebody_gave_themselves_is_not_accepted_or_declined(): void
    {
        $order = $this->given($this->insider);

        $this->assertSame([], array_intersect(['accept', 'decline', 'ask_back'], $this->mayDo($this->insider, $order)));
    }

    #[Test]
    public function a_declined_piece_of_work_says_why_and_waits_with_whoever_gave_it(): void
    {
        $order = $this->given($this->insider, by: $this->owner);
        $this->acts($this->insider, $order, 'decline')->assertUnprocessable();
        $this->acts($this->insider, $order, 'decline', ['why' => 'I am away that week'])->assertOk()->assertJsonPath('data.stage', 'blocked')->assertJsonPath('data.why.key', OrderBoard::DECLINED)->assertJsonPath('data.note', 'I am away that week');

        $this->assertSame([(int) $order->id], $this->waiting($this->owner, 'declined'));
        $this->assertSame([], $this->waiting($this->insider, 'yours'));
        $this->assertSame([['declined', 'I am away that week']], $this->notes($order));

        // Given to another it goes on.
        $this->acts($this->owner, $order, 'reassign', ['to' => 'd'.$this->layla->id, 'done' => 'Nothing yet'])->assertOk()->assertJsonPath('data.stage', 'queued')->assertJsonPath('data.accepted_at', null);
        $this->assertSame([], $this->waiting($this->owner, 'declined'));
    }

    #[Test]
    public function a_question_goes_back_to_whoever_gave_the_work_and_the_answer_brings_it_back(): void
    {
        $order = $this->given($this->insider, by: $this->owner);
        $this->acts($this->insider, $order, 'ask-back', ['question' => 'Which quarter?'])->assertOk()->assertJsonPath('data.stage', 'needs_answer')->assertJsonPath('data.waits_for.asked', 'Which quarter?');
        $this->assertSame([(int) $order->id], $this->waiting($this->owner, 'asks_you'));

        $this->acts($this->owner, $order, 'answer', ['answer' => 'The last one'])->assertOk()->assertJsonPath('data.stage', 'queued');
        $this->assertSame([(int) $order->id], $this->waiting($this->insider, 'yours'));
    }

    #[Test]
    public function evidence_is_put_beside_the_work_and_moves_nothing(): void
    {
        $order = $this->given($this->insider, by: $this->owner);
        $this->acts($this->insider, $order, 'evidence', ['said' => 'The count of the store', 'reference' => 'Sheet 12'])->assertOk()->assertJsonPath('data.stage', 'queued')->assertJsonPath('data.said.0.reference', 'Sheet 12');
        $this->acts($this->insider, $order, 'evidence', ['said' => 'A paper', 'document_id' => 999999])->assertUnprocessable()->assertJsonPath('problems', ['this_paper_is_not_there']);
        $this->acts($this->stranger, $order, 'evidence', ['said' => 'Anything'])->assertNotFound();
    }

    #[Test]
    public function what_was_done_outside_is_said_by_a_person_with_a_day_and_something_that_shows_it(): void
    {
        $order = $this->given($this->insider, by: $this->owner);
        $this->acts($this->insider, $order, 'done-outside', ['said' => 'Paid at the bank', 'happened_on' => '2020-02-01'])->assertUnprocessable()->assertJsonPath('problems', ['show_that_it_happened']);
        $this->acts($this->insider, $order, 'done-outside', ['said' => 'Paid at the bank', 'happened_on' => '2099-02-01', 'reference' => 'Slip 7'])->assertUnprocessable()->assertJsonPath('problems', ['it_has_not_happened_yet']);
        $this->acts($this->insider, $order, 'done-outside', ['said' => 'Paid at the bank', 'happened_on' => '2020-02-01', 'reference' => 'Slip 7'])->assertOk()
            ->assertJsonPath('data.stage', 'closed')->assertJsonPath('data.why.key', 'done_outside')->assertJsonPath('data.said.0.kind', 'outside')->assertJsonPath('data.said.0.happened_on', '2020-02-01');

        $task = $this->now($order)->task;
        $this->assertSame([Task::DONE, (int) $this->insider->id], [$task->state, (int) $task->completed_by]);
    }

    #[Test]
    public function an_employee_never_says_that_something_was_done_outside_and_its_result_waits_for_a_person_who_shows_it(): void
    {
        $letter = $this->legalTask(['kind' => Task::CORRESPONDENCE_ACTION, 'title' => 'Answer the ministry']);
        $order = $this->given($this->layla, ['title' => 'Answer the ministry', 'task' => $letter, 'expects' => ['result' => 'The answer has reached the ministry']], $this->owner);
        $this->take($order);
        $this->assertNotContains('done_outside', $this->mayDo($this->owner, $order));
        $this->complete($order);
        $this->assertStands('in_review', $order, OrderBoard::CONFIRMED_OUTSIDE);

        $shown = ['document_id' => null, 'reference' => 'Counter 4', 'happened_on' => '2020-02-01'];
        $this->assertSame(['this_cannot_happen_now'], $this->board()->doneOutside($this->now($order), ActingFor::employee($this->layla, $this->owner, $this->oursOffice, [], $order), 'Handed in', $shown));
        $this->assertStands('in_review', $order, OrderBoard::CONFIRMED_OUTSIDE);

        $this->assertContains('done_outside', $this->mayDo($this->owner, $order));
        $this->acts($this->owner, $order, 'done-outside', ['said' => 'Handed in at the counter', 'happened_on' => '2020-02-01', 'reference' => 'Counter 4'])->assertOk()->assertJsonPath('data.stage', 'closed');
        $this->assertSame([Task::DONE, (int) $this->owner->id], [$letter->refresh()->state, (int) $letter->completed_by]);
    }

    #[Test]
    public function the_table_itself_takes_no_word_of_an_employee_that_something_happened_outside(): void
    {
        $order = $this->given($this->layla, by: $this->owner);

        $this->expectException(QueryException::class);
        $this->pastTheDoors(fn () => WorkforceOrderNote::query()->create(['office_id' => $order->office_id, 'order_id' => $order->id, 'kind' => 'outside', 'said' => 'Paid', 'reference' => 'Slip', 'happened_on' => '2020-02-01', 'by_deployment_id' => $this->layla->id]));
    }

    /** @param  array<string, mixed>  $with */
    private function acts(User $who, WorkforceOrder $order, string $act, array $with = []): TestResponse
    {
        return $this->callAs($who, 'POST', "/api/v1/workforce/offices/{$order->office_id}/orders/{$order->id}/{$act}", $with + ['seen' => $this->now($order)->lock_version]);
    }

    /** @return list<string> */
    private function mayDo(User $who, WorkforceOrder $order): array
    {
        return $this->callAs($who, 'GET', "/api/v1/workforce/offices/{$order->office_id}/orders/{$order->id}")->assertOk()->json('data.may');
    }

    /** @return list<int> */
    private function waiting(User $who, string $for): array
    {
        $groups = array_column($this->callAs($who, 'GET', '/api/v1/workforce/mine/orders')->assertOk()->json('data.groups'), null, 'what');

        return array_column($groups[$for]['orders'], 'id');
    }

    /** @return list<array{0: string, 1: string}> */
    private function notes(WorkforceOrder $order): array
    {
        return $this->pastTheDoors(static fn (): array => WorkforceOrderNote::query()->where('order_id', $order->id)->orderBy('id')->get()->map(static fn (WorkforceOrderNote $one): array => [$one->kind, $one->said])->all());
    }
}

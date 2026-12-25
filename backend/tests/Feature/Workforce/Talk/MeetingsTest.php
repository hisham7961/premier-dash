<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Talk;

use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\Talk\GoingOn;
use App\Domain\Workforce\Talk\MeetingDesk;
use App\Domain\Workforce\Talk\MeetingDraft;
use App\Domain\Workforce\Talk\Minutes;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEvent;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceMeetingItem;
use App\Models\WorkforceMeetingPerson;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TalkInAnOffice;
use Tests\TestCase;

/** Meetings of people and employees: called by a person, attended by whoever did something, and kept as what was done. */
final class MeetingsTest extends TestCase
{
    use RefreshDatabase;
    use TalkInAnOffice;

    private WorkforceDeployment $layla;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTalk();
        $this->layla = $this->employ($this->oursOffice);
        $this->second = $this->colleague();
    }

    #[Test]
    public function attendance_is_what_somebody_did_and_never_who_was_invited(): void
    {
        $away = $this->colleague();
        $meeting = $this->meet(['people' => [(int) $this->second->id, (int) $away->id], 'employees' => [(int) $this->layla->id => 'Which products?']]);
        self::assertSame('open', $meeting->state);
        self::assertSame(['invited', 'invited', 'invited'], $this->whoDid($meeting));
        self::assertSame([[]], array_column($this->goingOn(), 'people'));

        $this->does($this->insider, $meeting, 'join', true);
        $this->does($this->second, $meeting, 'join', false);
        self::assertSame([[(int) $this->insider->id, (int) $this->second->id]], array_column($this->goingOn(), 'people'));
        // Its part is only queued, so it stands nowhere yet.
        self::assertSame([[]], array_column($this->goingOn(), 'employees'));
        $part = $this->partOf($meeting);
        $this->take($part);
        self::assertSame([[(int) $this->layla->id]], array_column($this->goingOn(), 'employees'));

        $this->does($this->second, $meeting, 'leave');
        self::assertSame(['joined', 'left', 'invited'], $this->whoDid($meeting));
        self::assertSame([[(int) $this->insider->id]], array_column($this->goingOn(), 'people'));

        $this->does($this->insider, $meeting, 'end');
        self::assertSame([], $this->goingOn());
        $minutes = $this->minutes($meeting, $away);
        self::assertSame(['left', 'left', 'invited'], array_column($minutes['people'], 'did'));
        self::assertSame('works_on_it', $minutes['employees'][0]['did']);
        self::assertNull($minutes['employees'][0]['gave']);
        self::assertSame(['meeting.opened', 'meeting.joined', 'meeting.joined', 'meeting.ended'], $this->pastTheDoors(static fn (): array => WorkforceEvent::query()->where('meeting_id', $meeting->id)->where('type', 'like', 'meeting.%')->orderBy('seq')->get()->map(static fn ($one): string => $one->type->value)->all()));
    }

    #[Test]
    public function nobody_stands_in_a_meeting_that_is_planned_and_the_picture_takes_one_query_for_all_of_them(): void
    {
        $this->meet(['people' => [(int) $this->second->id], 'startsAt' => now()->toImmutable()->addDay()]);
        self::assertSame([], $this->goingOn());

        foreach (range(1, 3) as $ignored) {
            $this->does($this->insider, $this->meet(['people' => [(int) $this->second->id]]), 'join', false);
        }

        $queries = 0;
        DB::listen(static function ($query) use (&$queries): void {
            str_contains($query->sql, 'workforce_meeting') && $queries++;
        });
        self::assertCount(3, $this->goingOn());
        self::assertSame(1, $queries);

        // Somebody who did nothing for long does not sit there any more.
        $this->travel(31)->minutes();
        self::assertSame([[], [], []], array_column($this->goingOn(), 'people'));
    }

    #[Test]
    public function an_employee_can_ask_for_a_meeting_and_there_is_none_until_a_person_agrees(): void
    {
        $order = $this->take($this->given($this->layla));
        [$asked, $problems] = $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(MeetingDesk::class)->call(new MeetingDraft('Gloves', 'To choose a supplier', people: [(int) $this->second->id], about: ['order', (int) $order->id]), $this->as($this->layla, $order)));
        self::assertSame([[], 'asked', null], [$problems, $asked->state, $asked->opened_at]);
        self::assertSame(['not_yours_to_do'], $this->does($this->second, $asked, 'agree', null, 1, fails: true));
        $this->does($this->insider, $asked, 'agree', null, 1);
        self::assertSame(['open', (int) $this->insider->id], [$asked->refresh()->state, $asked->called_by]);

        $personal = $this->assistantOf($this->insider);
        self::assertSame(['employee_not_at_work'], $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(MeetingDesk::class)->call(new MeetingDraft('Gloves', 'To choose', employees: [(int) $personal->id => '']), $this->as($this->insider)))[1]);
        self::assertSame(['person_not_of_the_office'], $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(MeetingDesk::class)->call(new MeetingDraft('Gloves', 'To choose', people: [(int) $this->adviser->id]), $this->as($this->insider)))[1]);
    }

    #[Test]
    public function a_decision_counts_when_somebody_who_may_review_said_so_and_those_of_other_centers_are_decided_there(): void
    {
        $meeting = $this->meet(['people' => [(int) $this->second->id]]);
        $this->does($this->second, $meeting, 'join', false);
        $here = $this->lay($this->second, $meeting, 'decision', 'Buy from the second supplier');
        $board = $this->lay($this->second, $meeting, 'decision', 'Open a branch', ['belongs_to' => 'strategy']);
        $decide = fn (User $by, WorkforceMeetingItem $item, int $seen = 1): array => $this->inOffice($this->oursOffice, $by, fn (): array => app(MeetingDesk::class)->decide($this->fresh($meeting), $item, true, $by, null, $seen));

        self::assertSame(['not_yours_to_do'], $decide($this->second, $here));
        self::assertSame(['changed_meanwhile'], $decide($this->insider, $here, 5));
        self::assertSame(['it_is_decided_elsewhere'], $decide($this->insider, $board));
        self::assertSame([], $decide($this->insider, $here));
        self::assertSame(['decided_already'], $decide($this->insider, $here, 2));

        $minutes = $this->minutes($meeting, $this->second);
        self::assertSame([['approved', $this->insider->name, null], ['proposed', null, '/strategy/decisions']], array_map(static fn (array $one): array => [$one['state'], $one['decided_by'], $one['decided_at_page']], $minutes['decisions']));
    }

    #[Test]
    public function an_action_becomes_one_piece_of_work_however_often_it_is_pressed(): void
    {
        $meeting = $this->meet(['people' => [(int) $this->second->id]]);
        $this->does($this->insider, $meeting, 'join', false);
        $action = $this->lay($this->insider, $meeting, 'action', 'Compare the two suppliers', ['to' => Assignee::employee($this->layla), 'due_on' => now()->addWeek()->toDateString()]);
        $give = fn (): array => $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(MeetingDesk::class)->give($this->fresh($meeting), $action, $this->insider));

        [$first, $second] = [$give(), $give()];
        self::assertSame([[], []], [$first[1], $second[1]]);
        self::assertSame($first[0]->id, $second[0]->id);
        self::assertSame([(int) $meeting->id, (int) $this->layla->id, 'follow_up'], [$first[0]->meeting_id, $first[0]->deployment_id, $first[0]->kind]);
        self::assertSame(1, $this->pastTheDoors(static fn (): int => WorkforceOrder::query()->count()));
        self::assertSame(['not_yours_to_do'], $this->inOffice($this->oursOffice, $this->second, fn (): array => app(MeetingDesk::class)->give($this->fresh($meeting), $action, $this->second))[1]);
    }

    #[Test]
    public function whoever_was_away_reads_what_was_done_and_learns_what_is_theirs(): void
    {
        $away = $this->colleague();
        $meeting = $this->meet(['people' => [(int) $away->id], 'employees' => [(int) $this->layla->id => '']]);
        $this->does($this->insider, $meeting, 'join', true);
        $this->cameOut($this->partOf($meeting), needs: [P::FINANCE_VIEW_PROFIT]);
        $this->lay($this->insider, $meeting, 'question', 'Who pays the freight?');
        $this->lay($this->insider, $meeting, 'action', 'Ask the carrier', ['to' => Assignee::person($away)]);
        $this->does($this->insider, $meeting, 'end');

        $told = $this->callAs($away, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/meetings/{$meeting->id}")->assertOk()->json('data');
        self::assertFalse($told['in_short']['was_there']);
        self::assertSame(['Joined: 1 of 2 people who were invited.', 'AI employees that gave their part: 1 of 1.', 'No decision was approved.', 'Still open: Who pays the freight?'], array_column($told['in_short']['lines'], 'en'));
        self::assertSame(['Ask the carrier'], array_column($told['in_short']['yours'], 'words'));
        // That it gave something is told, and what it gave only to whoever may read what that rests on.
        self::assertSame([true, []], [$told['minutes']['employees'][0]['gave']['withheld'], $told['minutes']['employees'][0]['gave']['lines']]);
        self::assertSame('The margin fell by 4 points.', $this->minutes($meeting, $this->owner)['employees'][0]['gave']['lines'][0]['en']);

        // Whoever leads says the minutes are right as they were shown, and it shows when something changed since.
        self::assertSame(['changed_meanwhile'], $this->does($this->insider, $meeting, 'confirm', str_repeat('0', 64), fails: true));
        $this->does($this->insider, $meeting, 'confirm', $told['minutes']['digest']);
        self::assertTrue($this->minutes($meeting, $away)['confirmed']['still']);
    }

    #[Test]
    public function what_was_said_is_kept_of_those_who_agreed_and_of_nobody_else(): void
    {
        $meeting = $this->meet(['people' => [(int) $this->second->id], 'keepsWords' => true]);
        $this->does($this->insider, $meeting, 'join', true);
        $this->does($this->second, $meeting, 'join', false);
        $this->lay($this->insider, $meeting, 'said', 'I think it is the freight');
        $this->lay($this->second, $meeting, 'said', 'I would rather not have this written down');
        $this->does($this->insider, $meeting, 'end');

        self::assertSame([['I think it is the freight', false], [null, true]], array_map(static fn (array $one): array => [$one['words'], $one['words_are_gone']], $this->minutes($meeting, $this->second)['said']));
    }

    #[Test]
    public function one_that_went_quiet_ends_and_says_that_nobody_ended_it(): void
    {
        $meeting = $this->meet(['people' => [(int) $this->second->id]]);
        $this->does($this->insider, $meeting, 'join', false);
        $this->travel(119)->minutes();
        $this->artisan('premier:workforce-talk')->assertSuccessful();
        self::assertSame('open', $this->fresh($meeting)->state);
        $this->travel(2)->minutes();
        $this->artisan('premier:workforce-talk')->assertSuccessful();
        self::assertSame(['ended', 'went_quiet', null], [$this->fresh($meeting)->state, $this->fresh($meeting)->outcome, $this->fresh($meeting)->room]);
        self::assertContains('Nobody ended it. It went quiet and was closed by the platform.', array_column($this->inOffice($this->oursOffice, $this->second, fn (): array => Minutes::inShort($this->fresh($meeting), Minutes::of($this->fresh($meeting), $this->second), $this->second))['lines'], 'en'));
    }

    #[Test]
    public function whoever_is_not_in_it_learns_that_it_runs_and_no_more(): void
    {
        $meeting = $this->meet(['people' => [(int) $this->second->id]]);
        $other = $this->colleague([P::WORKFORCE_REVIEW]);
        $url = "/api/v1/workforce/offices/{$this->oursOffice->id}/meetings";

        $this->callAs($other, 'GET', "$url/{$meeting->id}")->assertNotFound();
        $this->callAs($other, 'POST', "$url/{$meeting->id}/join")->assertNotFound();
        $this->callAs($other, 'GET', $url)->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('meta.may', []);
        $this->callAs($other, 'GET', "$url/now")->assertOk()->assertJsonPath('data.0.meeting', $meeting->id)->assertJsonPath('data.0.subject', null)->assertJsonPath('data.0.is_yours_to_open', false);
        $this->callAs($this->second, 'GET', "$url/{$meeting->id}")->assertOk()->assertJsonPath('data.may', ['join']);
        $this->callAs($this->colleague([P::WORKFORCE_VIEW_AUDIT]), 'GET', "$url/{$meeting->id}")->assertOk();
        $this->callAs($other, 'POST', $url, ['subject' => 'Gloves', 'aim' => 'To talk', 'people' => [$this->second->id]])->assertForbidden();
    }

    #[Test]
    public function the_address_calls_one_once_and_every_act_says_what_it_needs(): void
    {
        $url = "/api/v1/workforce/offices/{$this->oursOffice->id}/meetings";
        $body = ['subject' => 'Gloves', 'aim' => 'To choose a supplier', 'people' => [$this->second->id], 'employees' => [['id' => $this->layla->id, 'asked_for' => 'Compare them']], 'starts_at' => now()->addDay()->toIso8601String(), 'key' => 'k1'];
        $meeting = $this->callAs($this->insider, 'POST', $url, $body)->assertCreated()->assertJsonPath('data.state', 'planned')->assertJsonPath('data.minutes.employees.0.did', 'not_asked_yet')->json('data');
        $this->callAs($this->insider, 'POST', $url, $body)->assertOk()->assertJsonPath('data.id', $meeting['id']);

        $this->callAs($this->insider, 'POST', "$url/{$meeting['id']}/open")->assertUnprocessable()->assertJsonPath('details.0.code', 'say_what_you_saw');
        $this->callAs($this->insider, 'POST', "$url/{$meeting['id']}/open", ['seen' => 7])->assertConflict();
        $this->callAs($this->second, 'POST', "$url/{$meeting['id']}/open", ['seen' => $meeting['seen']])->assertForbidden();
        $this->callAs($this->insider, 'POST', "$url/{$meeting['id']}/open", ['seen' => $meeting['seen']])->assertOk()->assertJsonPath('data.state', 'open')->assertJsonPath('data.minutes.employees.0.did', 'works_on_it');
        $this->callAs($this->second, 'POST', "$url/{$meeting['id']}/items", ['kind' => 'option', 'words' => 'The first'])->assertUnprocessable()->assertJsonPath('details.0.code', 'join_first');
        $this->callAs($this->second, 'POST', "$url/{$meeting['id']}/join")->assertOk();
        $this->callAs($this->second, 'POST', "$url/{$meeting['id']}/items", ['kind' => 'option', 'words' => 'The first'])->assertCreated()->assertJsonPath('data.minutes.options.0.words', 'The first');
        $this->callAs($this->insider, 'POST', $url, ['key' => 'k2', 'starts_at' => now()->subDay()->toIso8601String()] + $body)->assertUnprocessable()->assertJsonPath('details.0.code', 'that_moment_is_over');
    }

    #[Test]
    public function every_point_says_what_its_reader_may_do_and_minutes_that_changed_can_be_confirmed_again(): void
    {
        $order = $this->given($this->layla, ['title' => 'Compare gloves']);
        $meeting = $this->meet(['people' => [(int) $this->second->id], 'about' => ['order', (int) $order->id]]);
        $this->does($this->second, $meeting, 'join', false);
        $question = $this->lay($this->second, $meeting, 'question', 'Which one is cheaper?');
        $here = $this->lay($this->second, $meeting, 'decision', 'Buy from the second supplier');
        $this->lay($this->second, $meeting, 'decision', 'Open a branch', ['belongs_to' => 'legal']);
        $url = "/api/v1/workforce/offices/{$this->oursOffice->id}/meetings/{$meeting->id}";
        $may = static fn (array $told): array => array_map(static fn (string $kind): array => array_column($told['minutes'][$kind], 'may'), ['questions', 'decisions']);

        self::assertSame([[['answer', 'take_back']], [['take_back'], ['take_back']]], $may($this->callAs($this->second, 'GET', $url)->json('data')));
        $led = $this->callAs($this->insider, 'GET', $url)->assertJsonPath('data.about.title', 'Compare gloves')->assertJsonPath('data.about.kind', 'order')->json('data');
        // Whoever leads it has not joined: they decide, and they answer nothing.
        self::assertSame([[[]], [['decide'], []]], $may($led));

        $this->lay($this->second, $meeting, 'said', 'The second one.', ['answers' => (int) $question->id]);
        $this->callAs($this->insider, 'POST', "$url/end")->assertOk();
        $digest = $this->callAs($this->insider, 'GET', $url)->json('data.minutes.digest');
        $this->callAs($this->insider, 'POST', "$url/confirm", ['digest' => $digest])->assertOk()->assertJsonPath('data.minutes.confirmed.still', true);
        self::assertNotContains('confirm', $this->callAs($this->insider, 'GET', $url)->json('data.may'));

        $changed = $this->callAs($this->insider, 'POST', "$url/items/{$here->id}/decide", ['yes' => true, 'seen' => 1])->assertOk()->assertJsonPath('data.minutes.confirmed.still', false)->json('data');
        self::assertContains('confirm', $changed['may']);
        $this->callAs($this->insider, 'POST', "$url/confirm", ['digest' => $changed['minutes']['digest']])->assertOk()->assertJsonPath('data.minutes.confirmed.still', true);
    }

    #[Test]
    public function a_result_laid_before_it_is_what_the_employees_work_with(): void
    {
        $done = $this->take($this->given($this->layla, ['title' => 'Margin of gloves']));
        $result = $this->cameOut($done);
        $this->complete($done, (int) $result->id);
        $omar = $this->employ($this->oursOffice, as: ['name_en' => 'Omar', 'name_ar' => 'عمر']);
        $meeting = $this->meet(['employees' => [(int) $omar->id => 'What follows from it?'], 'evidence' => [['kind' => 'result', 'id' => (int) $result->id], ['kind' => 'order', 'id' => (int) $done->id]]]);

        $part = $this->partOf($meeting);
        self::assertSame([(int) $done->id], $this->pastTheDoors(static fn (): array => $part->waitsFor()->wherePivot('kind', 'result')->pluck('workforce_orders.id')->map(intval(...))->all()));
        self::assertSame(['Margin of gloves', 'Margin of gloves'], array_column($this->minutes($meeting, $this->insider)['evidence'], 'title'));
    }

    /** @return list<string> what each did, in the order they were asked in */
    private function whoDid(WorkforceMeeting $meeting): array
    {
        return $this->pastTheDoors(static fn (): array => WorkforceMeetingPerson::query()->where('meeting_id', $meeting->id)->whereNotNull('user_id')->orderBy('id')->get()->map(static fn (WorkforceMeetingPerson $one): string => $one->did())->all());
    }

    /** @return list<array<string, mixed>> */
    private function goingOn(): array
    {
        return $this->inOffice($this->oursOffice, $this->insider, fn (): array => GoingOn::in($this->oursOffice));
    }

    private function partOf(WorkforceMeeting $meeting): WorkforceOrder
    {
        return $this->pastTheDoors(static fn () => WorkforceMeetingPerson::query()->where('meeting_id', $meeting->id)->whereNotNull('order_id')->sole()->order()->firstOrFail());
    }

    private function fresh(WorkforceMeeting $meeting): WorkforceMeeting
    {
        return $this->pastTheDoors(static fn () => WorkforceMeeting::query()->findOrFail($meeting->id));
    }

    /** @return array<string, mixed> */
    private function minutes(WorkforceMeeting $meeting, User $reader): array
    {
        return $this->inOffice($this->oursOffice, $reader, fn (): array => Minutes::of($this->fresh($meeting), $reader));
    }

    /** @return list<string> */
    private function does(User $by, WorkforceMeeting $meeting, string $act, mixed ...$with): array
    {
        $fails = (bool) ($with['fails'] ?? false);
        unset($with['fails']);
        $one = $this->fresh($meeting);
        $problems = $this->inOffice($this->oursOffice, $by, static fn (): array => app(MeetingDesk::class)->{$act}($one, $by, ...array_values($with)));
        $fails || self::assertSame([], $problems);

        return $problems;
    }

    /** @param  array<string, mixed>  $more */
    private function lay(User $by, WorkforceMeeting $meeting, string $kind, string $words, array $more = []): WorkforceMeetingItem
    {
        [$put, $problems] = $this->inOffice($this->oursOffice, $by, fn (): array => app(MeetingDesk::class)->put($this->fresh($meeting), $by, ['kind' => $kind, 'words' => $words] + $more));
        self::assertSame([], $problems);

        return $put;
    }
}

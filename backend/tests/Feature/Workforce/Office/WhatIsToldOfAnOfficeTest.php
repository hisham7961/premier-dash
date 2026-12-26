<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Office;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Talk\MeetingDesk;
use App\Models\AiSpend;
use App\Models\Jurisdiction;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceMeetingPerson;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use App\Models\WorkforceRun;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksAtAnOffice;
use Tests\Support\TalkInAnOffice;
use Tests\TestCase;

/** What the picture of an office tells to whom, whole and from one asking to the next. */
final class WhatIsToldOfAnOfficeTest extends TestCase
{
    use LooksAtAnOffice;
    use RefreshDatabase;
    use TalkInAnOffice;

    private WorkforceDeployment $layla;

    private WorkforceDeployment $omar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTalk();
        $this->layla = $this->employ($this->oursOffice);
        $this->omar = $this->employ($this->oursOffice, as: ['name_en' => 'Omar', 'name_ar' => 'عمر']);
        $this->furnish();
    }

    #[Test]
    public function work_whose_words_are_closed_is_seen_as_work_and_nothing_more_is_told(): void
    {
        $order = $this->runs($this->layla, ['needs' => [P::FINANCE_VIEW_PROFIT]]);
        $this->order($this->oursOffice, $this->omar, ['stage' => 'waiting', 'stage_reason' => 'after_another', 'stage_at' => now(), 'needs' => [P::FINANCE_VIEW_PROFIT]]);

        $told = $this->ask('now', $this->insider)->assertOk()->json('data');
        $layla = self::among($told, $this->layla);
        self::assertSame(['working', 'works_at_desk', true, true], [$layla['state'], $layla['posture'], $layla['is_at_work'], $layla['is_withheld']]);
        self::assertSame([null, null, null, 0, 'withheld'], [$layla['doing'], $layla['since'], $layla['last_heard'], $layla['waiting'], $layla['why']['key']]);
        $omar = self::among($told, $this->omar);
        self::assertSame(['queued', null, 'withheld', 0], [$omar['state'], $omar['doing'], $omar['why']['key'], $omar['waiting']]);
        self::assertSame([], $told['counts']['pieces']);
        self::assertStringNotContainsString('margin', (string) json_encode($told));

        $panel = $this->ask('figures/d'.$this->layla->id, $this->insider)->assertOk()->json('data');
        self::assertSame([[], [], [], [], []], [$panel['doing'], $panel['held_up'], $panel['done'], $panel['steps'], array_filter(array_column($panel['timeline'], 'order'))]);
        self::assertStringNotContainsString('margin', (string) json_encode($panel));

        $whole = self::among($this->look($this->owner), $this->layla);
        self::assertSame(['working', false, (int) $order->id, 2, 5], [$whole['state'], $whole['is_withheld'], $whole['doing']['order'], $whole['doing']['steps_done'], $whole['doing']['steps_known']]);
    }

    #[Test]
    public function an_event_of_closed_work_is_not_told_either(): void
    {
        $before = $this->look();
        $closed = $this->given($this->layla, ['key' => 'closed']);
        $open = $this->given($this->omar, ['title' => 'Call the bank', 'key' => 'open']);
        $this->pastTheDoors(static fn () => $closed->forceFill(['needs' => [P::FINANCE_VIEW_PROFIT]])->save());

        $since = $this->since($before);
        self::assertSame([(int) $open->id], array_values(array_unique(array_filter(array_column($since['events'], 'order')))));
        self::assertNotContains('d'.$this->layla->id, array_filter(array_column($since['events'], 'figure')));
    }

    #[Test]
    public function a_stranger_half_an_owner_and_an_adviser_are_told_nothing(): void
    {
        $this->runs($this->layla);

        foreach (['now', 'events?after=0&known='.str_repeat('a', 32), 'figures/d'.$this->layla->id] as $address) {
            $this->ask($address, $this->stranger)->assertNotFound();
            $this->ask($address, $this->adviser)->assertStatus($this->ask('employees', $this->adviser)->status())->assertJsonMissing(['name' => 'Layla']);
            $this->ask($address, $this->half, $this->twoBooksOffice)->assertStatus($this->ask('employees', $this->half, $this->twoBooksOffice)->status())->assertJsonMissingPath('data.figures');
        }

        $theirs = $this->employ($this->theirsOffice);
        $this->ask('figures/d'.$theirs->id, $this->insider)->assertNotFound();
        $this->ask('figures/d999999', $this->insider)->assertNotFound();
        $this->ask('figures/x7', $this->insider)->assertNotFound();
        self::assertNull(self::among($this->look(), $theirs));
    }

    #[Test]
    public function only_what_is_different_is_sent_and_a_moment_that_passes_is_a_difference(): void
    {
        $first = $this->look();
        $same = $this->since($first);
        self::assertSame([false, [], [], []], [$same['resync'], $same['figures'], $same['gone'], $same['events']]);

        $order = $this->runs($this->layla);
        $busy = $this->since($same);
        self::assertSame([['d'.$this->layla->id], 'working', 5], [array_column($busy['figures'], 'id'), $busy['figures'][0]['state'], $busy['poll_after']]);

        // No event says that a lease is over. The next asking does.
        $this->travel(4)->minutes();
        $silent = $this->since($busy);
        self::assertSame([[], 'unknown'], [$silent['events'], $silent['figures'][0]['state']]);

        $this->pastTheDoors(static function () use ($order): void {
            WorkforceRun::query()->where('order_id', $order->id)->update(['state' => WorkforceRun::ENDED, 'ended_at' => now(), 'outcome' => 'cancelled', 'why' => 'called_off', 'lease' => null, 'lease_until' => null]);
            WorkforceOrder::query()->whereKey($order->id)->update(['stage' => 'cancelled', 'stage_reason' => 'called_off']);
            $order->task()->withoutGlobalScopes()->update(['state' => Task::CANCELLED]);
        });
        $over = $this->since($silent);
        self::assertSame(['available', 1], [$over['figures'][0]['state'], count($over['figures'])]);

        // Two pages of one reader follow each for itself.
        self::assertSame('available', $this->since($silent)['figures'][0]['state']);
    }

    #[Test]
    public function what_cannot_be_followed_is_asked_for_anew(): void
    {
        $first = $this->look();
        self::assertTrue($this->since(['seq' => $first['seq'] + 50] + $first)['resync'], 'A number that was never given out.');
        self::assertTrue($this->since(['known' => str_repeat('0', 32)] + $first)['resync'], 'An answer nobody gave.');
        self::assertTrue($this->since($first, $this->owner)['resync'], 'An answer that was given to somebody else.');

        config(['premier.workforce.picture.events' => 3]);
        foreach (range(1, 4) as $n) {
            $this->given($this->omar, ['title' => 'Piece '.$n, 'key' => 'k'.$n]);
        }
        $gap = $this->since($first);
        self::assertSame([true, [], [], null], [$gap['resync'], $gap['events'], $gap['figures'], $gap['counts']]);

        $first = $this->look();
        $this->travel(11)->minutes();
        self::assertTrue($this->since($first)['resync'], 'It was too long ago.');
    }

    #[Test]
    public function a_right_that_was_taken_away_or_another_house_begins_it_anew(): void
    {
        $first = $this->look();
        $ids = DB::table('permissions')->where('key', P::WORKFORCE_ASSIGN)->pluck('id');
        DB::table('permission_user')->where('user_id', $this->insider->id)->whereIn('permission_id', $ids)->delete();
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        $this->insider = User::query()->findOrFail($this->insider->id);
        $this->app->forgetScopedInstances();
        $after = $this->since($first);
        self::assertSame([true, []], [$after['resync'], $after['figures']]);
        self::assertNotContains('give_work', self::among($this->look(), $this->layla)['may']);

        $first = $this->look();
        foreach (range(1, 3) as $n) {
            $this->employ($this->oursOffice, as: ['name_en' => 'Newcomer '.$n]);
        }
        $this->furnish();
        self::assertTrue($this->since($first)['resync'], 'The house grew.');
        self::assertCount(5, array_filter($this->look()['figures'], static fn (array $one): bool => $one['being'] === 'ai'));
    }

    #[Test]
    public function work_is_carried_once_from_who_gave_it_to_who_got_it(): void
    {
        $this->pastTheDoors(fn () => WorkforcePerson::query()->create(['office_id' => $this->oursOffice->id, 'user_id' => $this->insider->id, 'part' => 'manager', 'standing' => 'available', 'standing_at' => now()]));
        $this->furnish();
        $first = $this->look();
        $this->given($this->omar);

        $given = $this->since($first);
        self::assertSame([['u'.$this->insider->id, 'd'.$this->omar->id, 'folder']], array_map(static fn (array $one): array => [$one['from'], $one['to'], $one['thing']], $given['errands']));
        self::assertSame([], $this->since($given)['errands']);

        $this->pastTheDoors(static fn () => WorkforcePerson::query()->update(['standing' => 'away']));
        $away = $this->look();
        $this->given($this->layla, ['key' => 'another']);
        self::assertSame([], $this->since($away)['errands'], 'Nobody who is not there walks through the house.');
    }

    #[Test]
    public function who_sits_in_a_meeting_is_drawn_at_its_table_and_who_was_only_asked_is_not(): void
    {
        $guest = $this->colleague();
        foreach ([$this->insider, $guest] as $one) {
            $this->pastTheDoors(fn () => WorkforcePerson::query()->create(['office_id' => $this->oursOffice->id, 'user_id' => $one->id, 'part' => 'member', 'standing' => 'available', 'standing_at' => now()]));
        }
        $this->furnish();
        $meeting = $this->meet(['people' => [(int) $guest->id]]);
        $this->inOffice($this->oursOffice, $this->insider, fn (WorkforceOffice $office, User $by): array => app(MeetingDesk::class)->join($meeting, $by, false));

        $told = $this->look();
        $sits = self::among($told, $this->insider);
        self::assertSame('available', self::among($told, $guest)['state'], 'Whoever was invited did not come yet.');
        self::assertSame(['meeting', 'sits_in_meeting', true], [$sits['state'], $sits['posture'], $sits['is_at_work']]);
        self::assertNotSame($sits['desk']['room'], $sits['room']);
        self::assertSame([['u'.$this->insider->id], null, $sits['room']], [$told['gatherings'][0]['figures'], $told['gatherings'][0]['speaking'], $told['gatherings'][0]['room']]);
        self::assertNotNull($told['gatherings'][0]['subject']);

        $chairs = array_filter(array_column($told['figures'], 'seat'));
        self::assertSame(count($chairs), count(array_unique($chairs)), 'Nobody sits on somebody.');
    }

    #[Test]
    public function who_joined_without_a_desk_here_is_counted_and_named_to_whoever_may_open_the_meeting(): void
    {
        $this->furnish();
        $meeting = $this->meet(['people' => [(int) $this->colleague()->id]]);
        $this->inOffice($this->oursOffice, $this->insider, fn (WorkforceOffice $office, User $by): array => app(MeetingDesk::class)->join($meeting, $by, false));

        $gathering = $this->look()['gatherings'][0];
        self::assertSame([[], ['count' => 1, 'names' => [$this->insider->name]]], [$gathering['figures'], $gathering['others']]);
        self::assertNotNull($gathering['room']);

        $reader = $this->colleague();
        $closed = $this->look($reader)['gatherings'][0];
        self::assertSame([null, ['count' => 1, 'names' => []]], [$closed['subject'], $closed['others']]);
    }

    #[Test]
    public function an_employee_sits_at_the_table_only_while_its_part_is_worked_on(): void
    {
        $meeting = $this->meet(['employees' => [(int) $this->layla->id => 'Which products?']]);
        self::assertNotSame('meeting', $this->figure($this->layla)['state'], 'It was asked, and has not begun.');

        $this->pastTheDoors(function () use ($meeting): void {
            $part = WorkforceMeetingPerson::query()->where('meeting_id', $meeting->id)->where('deployment_id', $this->layla->id)->firstOrFail();
            WorkforceRun::query()->where('order_id', $part->order_id)->delete();
            WorkforceOrder::query()->whereKey($part->order_id)->update(['stage' => 'running', 'stage_reason' => null, 'stage_at' => now()]);
            $this->comesToLife(WorkforceOrder::query()->findOrFail($part->order_id), $this->layla);
        });
        $told = $this->look();
        $sits = self::among($told, $this->layla);
        self::assertSame(['meeting', 'sits_in_meeting', true, ['d'.$this->layla->id]], [$sits['state'], $sits['posture'], $sits['is_at_work'], $told['gatherings'][0]['figures']]);

        $this->travel(4)->minutes();
        self::assertSame('unknown', $this->figure($this->layla)['state'], 'Nothing is heard of its part, so nobody says that it takes part.');
    }

    #[Test]
    public function an_assistant_has_its_desk_and_its_work_is_its_persons_alone(): void
    {
        $mine = $this->assistantOf($this->insider);
        $this->furnish();
        $order = $this->runs($mine);
        $this->pastTheDoors(fn () => $order->forceFill(['private_to' => $this->insider->id])->save());

        self::assertSame((int) $order->id, $this->figure($mine)['doing']['order']);
        $seen = $this->figure($mine, $this->owner);
        self::assertSame(['working', true, null], [$seen['state'], $seen['is_withheld'], $seen['doing']]);
        self::assertSame([], array_diff($seen['may'], ['pause']));
    }

    #[Test]
    public function a_shared_specialist_shows_its_work_here_and_only_that_it_has_more_elsewhere(): void
    {
        $shared = $this->pastTheDoors(fn (): WorkforceEmployee => WorkforceEmployee::query()->create(['kind' => WorkforceEmployee::SHARED, 'name_en' => 'Nora', 'name_ar' => 'نورة', 'title_en' => 'Counsel', 'title_ar' => 'مستشارة', 'look' => [], 'created_by' => $this->owner->id]));
        [$here, $there] = [$this->employ($this->oursOffice, employee: $shared), $this->employ($this->theirsOffice, employee: $shared)];
        $this->runs($there, [], $this->theirsOffice, $this->stranger);
        $this->furnish();

        $told = $this->figure($here);
        self::assertSame(['available', null, null], [$told['state'], $told['doing'], $told['elsewhere']], 'The insider may not open the other office, and learns nothing of it.');
        $owner = $this->figure($here, $this->owner);
        self::assertSame(['available', null], [$owner['state'], $owner['doing']]);
        self::assertNotNull($owner['elsewhere']);
    }

    #[Test]
    public function the_houses_of_a_reader_stand_side_by_side_and_the_others_are_not_mentioned(): void
    {
        $this->runs($this->layla);
        $this->employ($this->theirsOffice, as: ['name_en' => 'Hidden']);
        $mine = $this->actingAs($this->insider, 'sanctum')->getJson('/api/v1/workforce/mine/houses')->assertOk();
        self::assertSame([(int) $this->oursOffice->id], $mine->json('data.*.office_id'));
        self::assertSame([1, 2, 1], [$mine->json('data.0.at_work'), $mine->json('data.0.of'), $mine->json('meta.total')]);
        self::assertContains([1, 2], array_map(static fn (array $floor): array => [$floor['at_work'], $floor['of']], $mine->json('data.0.on_floors')));
        self::assertSame($this->look()['counts']['states'], $mine->json('data.0.states'), 'The table and the house say the same.');

        $all = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/workforce/mine/houses')->assertOk();
        self::assertSame(6, $all->json('meta.total'));
        self::assertSame([], array_filter($all->json('data'), static fn (array $one): bool => $one['name'] === '' || $one['name_ar'] === ''), 'A house has its name, whichever companies the reader looks at now.');
        $this->putOffice($this->plannedOffice, WorkforceOffice::OFF);
        self::assertNotContains((int) $this->plannedOffice->id, $this->getJson('/api/v1/workforce/mine/houses')->json('data.*.office_id'));
    }

    #[Test]
    public function the_panel_tells_who_answers_for_it_its_steps_and_what_the_reader_may_do(): void
    {
        $order = $this->given($this->layla);
        $panel = $this->ask('figures/d'.$this->layla->id, $this->insider)->assertOk();
        $panel->assertJsonPath('data.figure.state', 'queued')->assertJsonPath('data.answers_for_it.id', 'u'.$this->owner->id)->assertJsonPath('data.doing.0.id', (int) $order->id);
        self::assertEqualsCanonicalizing(['talk', 'give_work', 'pause'], $panel->json('data.figure.may'));
        self::assertContains('order.given', $panel->json('data.timeline.*.type'));
        self::assertIsArray($panel->json('data.cost'));

        $plain = $this->colleague();
        $less = $this->ask('figures/d'.$this->layla->id, $plain)->assertOk();
        self::assertSame([[], null, [], []], [$less->json('data.figure.may'), $less->json('data.cost'), $less->json('data.approvals'), $less->json('data.reviews')]);
    }

    #[Test]
    public function the_work_somebody_is_at_is_called_off_from_the_panel_by_whoever_may(): void
    {
        $order = $this->given($this->layla);
        $address = 'figures/d'.$this->layla->id;
        self::assertSame(['order' => (int) $order->id, 'seen' => $order->refresh()->lock_version, 'may' => []], $this->ask($address, $this->colleague())->json('data.work'));

        $work = $this->ask($address, $this->insider)->assertOk()->json('data.work');
        self::assertSame([(int) $order->id, ['cancel']], [$work['order'], $work['may']]);
        $this->actingAs($this->insider, 'sanctum')->postJson("/api/v1/workforce/offices/{$this->oursOffice->id}/orders/{$work['order']}/cancel", ['seen' => $work['seen'], 'why' => 'Not needed'])->assertOk();

        $this->assertStands('cancelled', $order);
        self::assertSame([null, 'available'], [$this->ask($address, $this->insider)->json('data.work'), $this->ask($address, $this->insider)->json('data.figure.state')]);
    }

    #[Test]
    public function every_moment_is_told_as_the_clock_of_the_office_shows_it_beside_the_moment_itself(): void
    {
        $this->pastTheDoors(function (): void {
            $place = Jurisdiction::query()->create(['code' => 'ZY', 'country_code' => 'ZY', 'level' => 'country', 'name' => 'Zy', 'name_ar' => 'زي', 'timezone' => 'Asia/Dubai']);
            $this->ours->forceFill(['jurisdiction_id' => $place->id])->save();
        });
        $meeting = $this->meet(['people' => [(int) $this->colleague()->id]]);
        // Half past one on the next day in Dubai, half past midnight in Kuwait.
        $this->travelTo(CarbonImmutable::parse('2027-07-14 21:30', 'UTC'));
        $this->pastTheDoors(fn () => WorkforcePerson::query()->create(['office_id' => $this->oursOffice->id, 'user_id' => $this->insider->id, 'part' => 'member', 'standing' => 'available', 'standing_at' => now()]));
        $this->furnish();
        $first = $this->look();
        $this->inOffice($this->oursOffice, $this->insider, fn (WorkforceOffice $office, User $by): array => app(MeetingDesk::class)->join($meeting, $by, false));
        $this->given($this->layla);

        $told = $this->look();
        $layla = self::among($told, $this->layla);
        self::assertSame(['2027-07-14T21:30:00Z', '2027-07-15T01:30'], [$told['as_of'], $told['as_of_there']]);
        self::assertSame(['2027-07-14T21:30:00Z', '2027-07-15T01:30'], [$layla['since'], $layla['since_there']]);
        self::assertSame([null, null], [$layla['last_heard'], $layla['last_heard_there']]);
        self::assertSame(OfficeHours::there(CarbonImmutable::parse($told['gatherings'][0]['since']), 'Asia/Dubai'), $told['gatherings'][0]['since_there']);

        $since = $this->since($first);
        self::assertSame(['2027-07-15T01:30', ['2027-07-15T01:30']], [$since['as_of_there'], array_values(array_unique(array_column($since['events'], 'there')))]);
        self::assertSame('2027-07-15T01:30', $this->ask('figures/d'.$this->layla->id, $this->insider)->assertOk()->json('data.timeline.0.there'));
    }

    #[Test]
    public function what_is_asked_for_is_read_strictly(): void
    {
        $this->ask('events', $this->insider)->assertUnprocessable()->assertJsonValidationErrors(['after', 'known']);
        $this->ask('events?after=-1&known=abc', $this->insider)->assertUnprocessable()->assertJsonValidationErrors(['after', 'known']);
        $now = $this->ask('now', $this->insider)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');
        $this->ask("events?after={$now['seq']}&known={$now['known']}", $this->insider)->assertOk()->assertJsonPath('data.resync', false)->assertJsonPath('data.office_id', (int) $this->oursOffice->id);
    }

    #[Test]
    public function an_office_nobody_works_in_an_office_at_rest_and_one_that_is_off_are_each_told_as_they_are(): void
    {
        $empty = $this->look($this->owner, $this->ownBooksOffice);
        self::assertSame([[], 0, 20], [$empty['figures'], $empty['counts']['at_work'], $empty['poll_after']]);

        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        $rests = $this->look();
        self::assertSame(['paused', ['office'], ['paused', 'paused']], [$rests['office']['state'], array_column($rests['office']['holds'], 'scope'), array_column($rests['figures'], 'state')]);

        $this->putOffice($this->oursOffice, WorkforceOffice::ON);
        $this->putOffice($this->oursOffice, WorkforceOffice::OFF);
        $this->ask('now', $this->insider)->assertStatus($this->ask('employees', $this->insider)->status())->assertJsonMissingPath('data.figures');
    }

    #[Test]
    public function sixty_who_work_are_read_with_as_many_questions_as_a_few_and_a_day_of_looking_costs_nothing(): void
    {
        Http::preventStrayRequests();
        Queue::fake();
        $this->runs($this->layla);
        $this->order($this->oursOffice, $this->omar, ['stage' => 'queued', 'stage_at' => now()]);
        $few = $this->questions();
        self::assertLessThan(70, $few);

        foreach (range(3, 60) as $n) {
            $one = $this->employ($this->oursOffice, as: ['name_en' => 'Employee '.$n]);
            $n % 2 === 0 ? $this->runs($one) : $this->order($this->oursOffice, $one, ['stage' => 'queued', 'stage_at' => now()]);
        }
        $colleague = fn () => $this->pastTheDoors(fn () => WorkforcePerson::query()->create(['office_id' => $this->oursOffice->id, 'user_id' => $this->colleague()->id, 'part' => 'member', 'standing' => 'available', 'standing_at' => now()]));
        $this->furnish();
        $many = $this->questions();
        self::assertSame($few, $many, 'However many work there, the questions are the same.');
        $colleague();
        $this->furnish();
        $one = $this->questions();
        foreach (range(2, 7) as $_) {
            $colleague();
        }
        $this->furnish();
        self::assertLessThanOrEqual($one + 6 * 5, $this->questions(), 'Whether a colleague still reaches the office is asked of each: five short questions and no more.');

        $began = hrtime(true);
        $told = $this->look();
        self::assertLessThan(1_500, (hrtime(true) - $began) / 1e6);
        self::assertSame([67, 30], [count($told['figures']), $told['counts']['at_work']]);
        self::assertSame($told['counts']['at_work'], array_sum(array_column((array) $told['counts']['rooms'], 'at_work')));
        self::assertLessThan(200_000, strlen((string) json_encode($told)));

        [$spent, $written] = [AiSpend::query()->withoutGlobalScopes()->count(), DB::table('workforce_events')->count()];
        foreach (range(1, 12) as $hour) {
            $told = $this->since($told);
            self::assertFalse($told['resync']);
        }
        self::assertSame([$spent, $written], [AiSpend::query()->withoutGlobalScopes()->count(), DB::table('workforce_events')->count()]);
        Queue::assertNothingPushed();
    }

    private function questions(): int
    {
        $this->ask('now', $this->insider)->assertOk();
        $this->app->forgetScopedInstances();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->ask('now', $this->insider)->assertOk();
        $asked = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $asked;
    }

    /** @param  array<string, mixed>  $order */
    private function runs(WorkforceDeployment $one, array $order = [], ?WorkforceOffice $at = null, ?User $by = null): WorkforceOrder
    {
        $at ??= $this->oursOffice;
        $work = $this->order($at, $one, $order + ['stage' => Stage::Running->value, 'stage_at' => now()], $by);
        $this->pastTheDoors(fn () => $this->comesToLife($work, $one));

        return $work;
    }

    private function comesToLife(WorkforceOrder $work, WorkforceDeployment $one): void
    {
        WorkforceRun::query()->create([
            'office_id' => $work->office_id, 'order_id' => $work->id, 'number' => 1, 'state' => WorkforceRun::RUNNING, 'deployment_id' => $one->id, 'version_id' => $one->version_id, 'on_behalf_of' => $work->on_behalf_of, 'attempt' => 1, 'plan_version' => 1,
            'queued_at' => now(), 'began_at' => now(), 'heard_at' => now(), 'lease' => (string) Str::uuid(), 'lease_until' => now()->addMinutes(3), 'steps_done' => 2, 'steps_known' => 5,
        ]);
    }

    private function ask(string $address, User $by, ?WorkforceOffice $at = null): TestResponse
    {
        return $this->actingAs($by, 'sanctum')->getJson('/api/v1/workforce/offices/'.($at ?? $this->oursOffice)->id.'/'.$address);
    }
}

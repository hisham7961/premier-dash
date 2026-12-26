<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Rhythm;

use App\Domain\Access\Permissions as P;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\Purse;
use App\Domain\Workforce\Contracts\Schedules;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Rhythm\ProposesASchedule;
use App\Domain\Workforce\Rhythm\ScheduleBook;
use App\Domain\Workforce\Rhythm\ScheduleTurns;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\Notification;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEvent;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSchedule;
use App\Models\WorkTurn;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RhythmOfAnOffice;
use Tests\TestCase;

final class SchedulesTest extends TestCase
{
    use RefreshDatabase;
    use RhythmOfAnOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheRhythm();
        $this->travelTo(CarbonImmutable::parse('2027-07-14 07:00', 'Asia/Kuwait'));
    }

    #[Test]
    public function a_time_that_is_due_becomes_work_once_and_is_carried_out(): void
    {
        $one = $this->schedule($this->analyst);
        self::assertSame('2027-07-14T05:00:00+00:00', $one->next_at->utc()->toIso8601String());
        $this->theClockLooks();
        self::assertCount(0, $this->comeOf($one));

        $this->travelTo(CarbonImmutable::parse('2027-07-14 08:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        $this->theClockLooks();
        // Whoever was cut off before saying so, or an hour set back by hand: the day is done.
        $this->pastTheDoors(static fn () => WorkforceSchedule::query()->update(['next_at' => now()->utc()]));
        $this->theClockLooks();

        $order = $this->comeOf($one)->sole();
        self::assertSame(['scheduled', $this->analyst->id, $this->insider->id, null, 'Sales of the day', 'sales'], [$order->kind, $order->deployment_id, $order->on_behalf_of, $order->asked_by_user_id, $this->pastTheDoors(static fn () => $order->task()->withoutGlobalScopes()->first()->title), $order->skill_key]);
        self::assertSame(['given', '2027-07-14', $order->id, '2027-07-15 08:00'], [($now = $this->again($one))->last_came_to, $now->last_slot, $now->last_order_id, $now->next_at->setTimezone('Asia/Kuwait')->format('Y-m-d H:i')]);
        self::assertSame(1, WorkTurn::query()->withoutCompanyScope()->where('what', 'workforce.schedule')->count());

        $this->aWorkerComes();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);

        $this->travelTo(CarbonImmutable::parse('2027-07-15 08:01', 'Asia/Kuwait'));
        $this->theClockLooks();
        self::assertCount(2, $this->comeOf($one));
    }

    #[Test]
    public function each_office_has_its_own_clock_and_a_group_that_of_its_first_company(): void
    {
        $here = $this->schedule($this->analyst);
        $zone = $this->pastTheDoors(fn () => app(OfficeHours::class)->of($this->plannedOffice)['zone']);
        $far = $this->schedule($this->worker($this->plannedOffice));
        self::assertSame(['Asia/Kuwait', $zone], [$here->zone, $far->zone]);
        self::assertSame('08:00', $far->next_at->setTimezone($zone)->format('H:i'));

        $clocks = [];
        foreach (['oursOffice' => 'Asia/Kuwait', 'twoBooksOffice' => null] as $office => $is) {
            $clocks[] = $this->pastTheDoors(fn () => app(OfficeHours::class)->of($this->{$office})['zone']);
        }
        self::assertSame($clocks[0], $this->pastTheDoors(fn () => app(OfficeHours::class)->of($this->groupOffice)['zone']));
    }

    #[Test]
    public function what_was_missed_while_the_server_was_down_is_made_up_once_and_only_while_it_makes_sense(): void
    {
        $morning = $this->schedule($this->analyst);
        $monthly = $this->schedule($this->analyst, ['every' => 'month', 'on_day' => 15, 'names' => ['en' => 'The month', 'ar' => 'الشهر']]);

        // Four days nobody looked. The last morning is five hours ago, the month three days.
        $this->travelTo(CarbonImmutable::parse('2027-07-18 13:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        self::assertSame(['made_up', '2027-07-18', 0], [($now = $this->again($morning))->last_came_to, $now->last_slot, $now->missed_in_a_row]);
        self::assertCount(1, $this->comeOf($morning));
        self::assertSame(['missed', '2027-07-15', 1, 'nobody_looked_at_that_time'], [($then = $this->again($monthly))->last_came_to, $then->last_slot, $then->missed_in_a_row, $then->last_why]);
        self::assertCount(0, $this->comeOf($monthly));
        // Among its last times it says that it was missed, and not only that nothing was begun.
        self::assertSame([['missed', 'nobody_looked_at_that_time']], array_map(static fn (array $one): array => [$one['came_to'], $one['why']], $this->pastTheDoors(fn (): array => ScheduleTurns::before($then, $this->groupOffice))));
        self::assertSame(3, $this->pastTheDoors(static fn (): int => WorkforceEvent::query()->where('type', 'schedule.missed')->count()));
        // Of both somebody was told, once.
        self::assertSame(['Work did not begin at its time', 'Work did not begin at its time'], $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS)->filter(static fn (string $one): bool => str_contains($one, 'its time'))->values()->all());

        $this->travelTo(CarbonImmutable::parse('2027-07-19 15:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        self::assertSame(['missed', 1, '2027-07-20 08:00'], [($now = $this->again($morning))->last_came_to, $now->missed_in_a_row, $now->next_at->setTimezone('Asia/Kuwait')->format('Y-m-d H:i')]);
    }

    #[Test]
    public function work_that_is_not_finished_is_not_begun_a_second_time(): void
    {
        $one = $this->schedule($this->analyst);
        foreach (['2027-07-14 08:00', '2027-07-15 08:00'] as $time) {
            $this->travelTo(CarbonImmutable::parse($time, 'Asia/Kuwait'));
            $this->theClockLooks();
        }
        self::assertCount(1, $this->comeOf($one));
        self::assertSame('still_open', $this->again($one)->last_came_to);
    }

    #[Test]
    public function a_pause_keeps_a_time_waiting_and_a_pause_of_one_schedule_stops_no_other(): void
    {
        $one = $this->schedule($this->analyst);
        $other = $this->schedule($this->analyst, ['names' => ['en' => 'Another', 'ar' => 'آخر']]);
        $hold = $this->inOffice($this->oursOffice, $this->insider, function (WorkforceOffice $office, User $by) use ($one): WorkforceHold {
            [$hold, $problems] = app(HoldDesk::class)->place($office, WorkforceHold::SCHEDULE, (int) $one->id, 'Not this week', $by);
            self::assertSame([], $problems);

            return $hold;
        });
        $told = $this->callAs($this->insider, 'GET', '/api/v1/workforce/offices/'.$this->oursOffice->id.'/emergency')->assertOk()->json('data.standing.0.about');
        self::assertSame([$one->names['en'], $one->names['ar'], "/workforce/schedules/{$one->id}?office={$this->oursOffice->id}"], [$told['name'], $told['name_ar'], $told['to']]);

        $this->travelTo(CarbonImmutable::parse('2027-07-14 08:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        self::assertSame([0, 1, 'it_is_held'], [$this->comeOf($one)->count(), $this->comeOf($other)->count(), $this->again($one)->waits_why]);

        $this->travelTo(CarbonImmutable::parse('2027-07-14 10:00', 'Asia/Kuwait'));
        $this->inOffice($this->oursOffice, $this->insider, fn (WorkforceOffice $office, User $by) => self::assertSame([], app(HoldDesk::class)->lift($hold, $office, $by, 'It may')));
        $this->theClockLooks();
        self::assertSame([1, 'made_up', 'it_is_held'], [$this->comeOf($one)->count(), ($now = $this->again($one))->last_came_to, $now->last_why]);
    }

    #[Test]
    public function being_due_gives_no_right(): void
    {
        $lost = $this->schedule($this->analyst);
        $gone = $this->schedule($leaves = $this->worker($this->oursOffice));
        $low = $this->schedule($sinks = $this->worker($this->oursOffice), for: $this->owner);
        $unable = $this->schedule($forgets = $this->worker($this->oursOffice), for: $this->owner);
        $this->insider->role->permissions()->where('key', P::WORKFORCE_ASSIGN)->first()?->pivot?->delete();
        DB::table('permission_user')->where('user_id', $this->insider->id)->whereIn('permission_id', DB::table('permissions')->where('key', P::WORKFORCE_ASSIGN)->select('id'))->delete();
        $this->pastTheDoors(static function () use ($leaves, $sinks, $forgets): void {
            $leaves->forceFill(['state' => WorkforceDeployment::RETIRED])->save();
            foreach ([[$sinks, ['level' => 1]], [$forgets, ['skills' => []]]] as [$one, $new]) {
                $version = WorkforceDeploymentVersion::query()->create(['number' => 2, 'terms' => $new + $one->version->terms] + $one->version->only(['office_id', 'deployment_id', 'state', 'digest', 'made_by', 'approved_by', 'approved_at', 'effective_at']));
                $one->forceFill(['version_id' => $version->id, 'level' => $new['level'] ?? 2])->save();
            }
        });

        $this->travelTo(CarbonImmutable::parse('2027-07-14 08:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        $told = array_map(fn (WorkforceSchedule $one): array => [($now = $this->again($one))->state, $now->state_why, $now->last_came_to, $now->last_why], [$lost, $gone, $low, $unable]);
        self::assertSame([['stopped', 'not_yours_to_give', null, null], ['ended', 'the_employee_has_left', null, null], ['on', null, 'refused', 'level_too_low'], ['on', null, 'refused', 'not_among_its_skills']], $told);
        self::assertSame(0, $this->comeOf($lost)->count() + $this->comeOf($gone)->count() + $this->comeOf($low)->count() + $this->comeOf($unable)->count());
        self::assertContains('Work of a schedule is not permitted', $this->toldTo($this->owner, NotificationTypes::WORKFORCE_WAITS));
        self::assertContains('A schedule stopped', $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS));
    }

    #[Test]
    public function an_office_that_rests_or_a_center_that_is_off_begins_nothing(): void
    {
        $one = $this->schedule($this->analyst);
        $this->travelTo(CarbonImmutable::parse('2027-07-14 08:00', 'Asia/Kuwait'));
        $this->turnTheWorkforce(false);
        $this->theClockLooks();
        self::assertNull($this->again($one)->waits_why);
        $this->turnTheWorkforce(true);
        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        $this->theClockLooks();
        self::assertSame(['the_office_rests', 0], [$this->again($one)->waits_why, $this->comeOf($one)->count()]);
        $this->putOffice($this->oursOffice, WorkforceOffice::ON);
        $this->theClockLooks();
        self::assertCount(1, $this->comeOf($one));
    }

    #[Test]
    public function what_the_terms_name_follows_their_version_and_keeps_an_hour_that_was_moved_by_hand(): void
    {
        $follow = fn (array $terms) => $this->pastTheDoors(function () use ($terms): void {
            $version = $this->analyst->refresh()->version;
            $new = WorkforceDeploymentVersion::query()->create(['number' => WorkforceDeploymentVersion::query()->where('deployment_id', $this->analyst->id)->max('number') + 1, 'terms' => $terms + $version->terms] + $version->only(['office_id', 'deployment_id', 'state', 'digest', 'made_by', 'approved_by', 'approved_at', 'effective_at']));
            app(Schedules::class)->follow($new);
            $this->analyst->forceFill(['version_id' => $new->id])->save();
        });
        $daily = ['key' => 'usual', 'every' => 'day', 'at' => '09:30', 'on' => null, 'skill' => 'sales'];
        $follow(['schedules' => [$daily, ['key' => 'week', 'every' => 'week', 'at' => '10:00', 'on' => 7, 'skill' => null]]]);
        $rows = $this->pastTheDoors(static fn () => WorkforceSchedule::query()->orderBy('id')->get());
        self::assertSame([['usual', '09:30', 'on'], ['week', '10:00', 'on']], $rows->map(static fn (WorkforceSchedule $one): array => [$one->key, $one->at, $one->state])->all());
        self::assertSame('2027-07-14 09:30', CarbonImmutable::instance($this->pastTheDoors(fn () => app(Schedules::class)->next($this->analyst)))->setTimezone('Asia/Kuwait')->format('Y-m-d H:i'));

        $this->inOffice($this->oursOffice, $this->insider, function (WorkforceOffice $office, User $by) use ($rows): void {
            $book = app(ScheduleBook::class);
            self::assertSame([], $book->change($rows[0], $office, ['at' => '07:45'], $by, $rows[0]->lock_version));
            self::assertSame(['changed_meanwhile'], $book->change($rows[1], $office, ['at' => '07:45'], $by, 99));
            self::assertSame(['the_terms_say_what_it_does'], $book->change($rows[1], $office, ['skill_key' => 'sales'], $by, $rows[1]->lock_version));
            self::assertSame(['the_terms_say_that_it_does'], $book->endByHand($rows[1], $office, $by, $rows[1]->lock_version));
        });
        $follow(['schedules' => [$daily]]);
        self::assertSame([['usual', '07:45', 'on'], ['week', '10:00', 'ended']], $this->pastTheDoors(static fn () => WorkforceSchedule::query()->orderBy('id')->get())->map(static fn (WorkforceSchedule $one): array => [$one->key, $one->at, $one->state])->all());

        // Whoever answers for the employee is whom it is done for.
        $this->travelTo(CarbonImmutable::parse('2027-07-15 07:45', 'Asia/Kuwait'));
        $this->theClockLooks();
        self::assertSame($this->owner->id, $this->comeOf($rows[0])->sole()->on_behalf_of);
        $follow(['level' => 1, 'schedules' => [$daily]]);
        self::assertSame('ended', $this->again($rows[0])->state);
    }

    #[Test]
    public function quiet_hours_move_what_falls_into_them_and_not_what_is_urgent(): void
    {
        $early = $this->schedule($this->analyst, ['at' => '07:30']);
        $urgent = $this->schedule($this->analyst, ['at' => '07:30', 'priority' => 'urgent']);
        $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $by) => self::assertSame([], app(OfficeHours::class)->keepQuiet($office, '20:00', '09:00', $by)));
        self::assertSame(['09:00', '07:30'], array_map(fn (WorkforceSchedule $one): string => $this->again($one)->next_at->setTimezone('Asia/Kuwait')->format('H:i'), [$early, $urgent]));
    }

    #[Test]
    public function the_end_of_a_day_is_told_from_the_records_to_whoever_asked(): void
    {
        $one = $this->schedule($this->analyst);
        $this->inOffice($this->oursOffice, $this->insider, static function (WorkforceOffice $office, User $by): void {
            $book = app(ScheduleBook::class);
            $says = ['names' => ['en' => 'The end of the day', 'ar' => 'نهاية اليوم'], 'every' => 'day', 'at' => '18:00'];
            self::assertSame([], $book->add($office, null, $says, $by)[1]);
            self::assertSame(['it_stands_already'], $book->add($office, null, $says, $by)[1]);
        });
        $this->travelTo(CarbonImmutable::parse('2027-07-14 08:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        $this->aWorkerComes();
        $this->order($this->oursOffice, $this->analyst, ['stage' => 'failed', 'stage_reason' => 'went_wrong', 'stage_at' => now()]);
        $this->order($this->oursOffice, $this->analyst, ['stage' => 'needs_answer', 'stage_reason' => 'needs_answer', 'stage_at' => now()]);
        $this->travelTo(CarbonImmutable::parse('2027-07-14 18:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        $this->theClockLooks();

        $told = Notification::query()->where('user_id', $this->insider->id)->where('type', NotificationTypes::WORKFORCE_DAY)->sole();
        self::assertSame('Finished: 1. Did not succeed: 1. Still open: 2. Tomorrow: by schedule 2, due 0.', $told->body);
        self::assertStringContainsString('أُنجز: 1.', $told->body_ar);
        self::assertSame('told', $this->pastTheDoors(static fn () => WorkforceSchedule::query()->where('does', 'day_end')->sole())->last_came_to);
        self::assertCount(1, $this->comeOf($one));
    }

    #[Test]
    public function what_an_employee_proposes_comes_only_when_a_person_turned_it_on(): void
    {
        $skill = app(ProposesASchedule::class);
        $made = $this->inOffice($this->oursOffice, $this->insider, function (WorkforceOffice $office, User $by) use ($skill): WorkforceSchedule {
            $acting = ActingFor::employee($this->analyst, $by, $office, [P::DASHBOARD_VIEW]);
            $result = $skill->run(new SkillCall($acting, ['what' => 'Look at what sells on Sundays', 'every' => 'week', 'from' => '2027-07-18'], $this->createStub(Pulse::class), $this->createStub(Purse::class)));
            self::assertSame('schedule', $result->made[0]['kind']);

            return WorkforceSchedule::query()->findOrFail($result->made[0]['id']);
        });
        self::assertSame(['proposed', null, 7, $this->analyst->id], [$made->state, $made->next_at, $made->on_day, $made->proposed_by]);
        $this->travelTo(CarbonImmutable::parse('2027-07-18 09:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        self::assertCount(0, $this->comeOf($made));

        $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $by) => self::assertSame([], app(ScheduleBook::class)->turnOn($made, $office, $by, $made->lock_version)));
        $this->travelTo(CarbonImmutable::parse('2027-07-25 08:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        self::assertSame('Look at what sells on Sundays', $this->comeOf($made)->sole()->input['question']);
    }

    #[Test]
    public function whoever_says_what_is_done_even_by_its_name_has_it_done_for_themselves(): void
    {
        $one = $this->schedule($this->analyst, ['skill_key' => null, 'input' => ['question' => 'As usual']]);
        $end = $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $by): WorkforceSchedule => app(ScheduleBook::class)->add($office, null, ['names' => ['en' => 'End', 'ar' => 'نهاية'], 'every' => 'day', 'at' => '18:00'], $by)[0]);
        $change = fn (User $by, WorkforceSchedule $which, array $says): array => $this->inOffice($this->oursOffice, $by, fn (WorkforceOffice $office, User $by): array => app(ScheduleBook::class)->change($which, $office, $says, $by, $this->again($which)->lock_version));
        $named = static fn (string $name): array => ['names' => ['en' => $name, 'ar' => $name]];

        $moves = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_SCHEDULE], [$this->books['ours']->id]);
        self::assertSame(['not_yours_to_give'], $change($moves, $one, $named('Health of our compliance')));
        self::assertSame([], $change($moves, $one, ['at' => '09:00']));
        self::assertSame(['Sales of the day', '09:00', $this->insider->id], [($now = $this->again($one))->names['en'], $now->at, $now->on_behalf_of]);

        $gives = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_SCHEDULE, P::WORKFORCE_ASSIGN, P::DASHBOARD_VIEW], [$this->books['ours']->id]);
        self::assertSame([], $change($gives, $one, $named('Another name')));
        self::assertSame($gives->id, $this->again($one)->on_behalf_of);

        // The end of a day is told to whom it was told before, whatever it is called.
        self::assertSame([], $change($gives, $end, $named('The evening')));
        self::assertSame($this->insider->id, $this->again($end)->on_behalf_of);
    }

    #[Test]
    public function a_skill_and_a_kind_of_work_take_the_place_of_each_other(): void
    {
        $this->skillsDo(['sales' => self::found(), 'executive_brief' => self::found()]);
        $one = $this->schedule($this->worker($this->oursOffice), ['skill_key' => null, 'method_key' => 'area_brief']);
        $change = fn (array $says): array => $this->inOffice($this->oursOffice, $this->insider, fn (WorkforceOffice $office, User $by): array => app(ScheduleBook::class)->change($one, $office, $says, $by, $this->again($one)->lock_version));

        self::assertSame([], $change(['skill_key' => 'sales']));
        $this->travelTo(CarbonImmutable::parse('2027-07-14 08:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        self::assertSame(['sales', []], [($order = $this->comeOf($one)->sole())->skill_key, $order->input]);
        self::assertSame([], $change(['method_key' => 'area_brief']));
        self::assertSame([null, 'area_brief'], [($now = $this->again($one))->skill_key, $now->method_key]);
    }

    #[Test]
    public function the_same_proposal_waits_once_and_proposals_leave_the_room_of_an_office_to_people(): void
    {
        config(['premier.workforce.schedules.of_an_office' => 2, 'premier.workforce.schedules.proposals_of_an_employee' => 3]);
        $propose = fn (string $what, string $every = 'week'): SkillResult => $this->inOffice($this->oursOffice, $this->insider, fn (WorkforceOffice $office, User $by): SkillResult => app(ProposesASchedule::class)
            ->run(new SkillCall(ActingFor::employee($this->analyst, $by, $office, [P::DASHBOARD_VIEW]), ['what' => $what, 'every' => $every, 'from' => '2027-07-18'], $this->createStub(Pulse::class), $this->createStub(Purse::class))));

        $first = $propose('Look at what sells')->made[0]['id'];
        self::assertSame([$first, $first], [$propose('Look at what sells')->made[0]['id'], $propose('look at  what sells ')->made[0]['id']]);
        $quarter = $propose('Look at what sells', 'quarter')->made[0]['id'];
        $propose('Something else');
        self::assertSame([SkillResult::REFUSED, 'too_many_proposals'], [($more = $propose('A fourth'))->state, $more->why]);

        // Two may be on. The three that wait take no place, and the third that is to be on finds none.
        $this->schedule($this->analyst);
        $turn = fn (int $id): array => $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $by): array => app(ScheduleBook::class)->turnOn($one = WorkforceSchedule::query()->findOrFail($id), $office, $by, $one->lock_version));
        self::assertSame([[], ['too_many_schedules']], [$turn($quarter), $turn($first)]);
        // July is the first month of its quarter.
        self::assertSame('2027-07-18 08:00', $this->pastTheDoors(static fn () => WorkforceSchedule::query()->findOrFail($quarter))->next_at->setTimezone('Asia/Kuwait')->format('Y-m-d H:i'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Rhythm;

use App\Domain\Access\Permissions as P;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Rhythm\ScheduleBook;
use App\Models\Notification;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RhythmOfAnOffice;
use Tests\TestCase;

/** The times of an office follow its place, its clock and its weekend, and a day is told under its own name. */
final class HoursOfThePlaceTest extends TestCase
{
    use RefreshDatabase;
    use RhythmOfAnOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheRhythm();
        // A Wednesday.
        $this->at('2027-07-14 07:00');
    }

    private function at(string $time, string $zone = 'Asia/Kuwait'): void
    {
        $this->travelTo(CarbonImmutable::parse($time, $zone));
    }

    private function told(string $time, string $zone = 'Asia/Kuwait'): void
    {
        $this->at($time, $zone);
        $this->theClockLooks();
    }

    /** @param  array<string, mixed>  $body */
    private function ask(User $who, string $how, string $path, array $body = [], ?WorkforceOffice $in = null): TestResponse
    {
        return $this->callAs($who, $how, '/api/v1/workforce/offices/'.($in ?? $this->oursOffice)->id.$path, $body);
    }

    private function dayEnd(string $at): WorkforceSchedule
    {
        return $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $by): WorkforceSchedule => app(ScheduleBook::class)->add($office, null, ['names' => ['en' => 'The end of the day', 'ar' => 'نهاية اليوم'], 'every' => 'day', 'at' => $at], $by)[0]);
    }

    private function quiet(string $from, string $until): void
    {
        $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $by) => self::assertSame([], app(OfficeHours::class)->keepQuiet($office, $from, $until, $by)));
    }

    private function nextOf(WorkforceSchedule $one, string $zone = 'Asia/Kuwait'): string
    {
        return $this->again($one)->next_at->setTimezone($zone)->format('Y-m-d H:i');
    }

    #[Test]
    public function every_page_answers_wherever_the_company_is_and_its_weekend_is_the_one_that_was_recorded(): void
    {
        foreach ([[$this->oursOffice, $this->owner, null], [$this->theirsOffice, $this->stranger, [5, 6]], [$this->plannedOffice, $this->owner, null]] as [$office, $who, $weekend]) {
            foreach (['/tower', '/tower/work.open', '/day', '/heard', '/schedules/coming', '/schedules/fits', '/health'] as $page) {
                self::assertNotSame(500, $this->ask($who, 'GET', $page, in: $office)->status(), $page);
            }
            $this->ask($who, 'GET', '/schedules', in: $office)->assertOk()->assertJsonPath('meta.off_days', $weekend);
        }

        // On the Thursday work begins; with Friday and Saturday off the next day of work is Sunday.
        $this->isIn($this->ours, 'ZY', [5, 6]);
        $one = $this->schedule($this->analyst, ['every' => 'workday']);
        $this->told('2027-07-15 08:00');
        self::assertSame([1, 'given', '2027-07-18 08:00'], [$this->comeOf($one)->count(), $this->again($one)->last_came_to, $this->nextOf($one)]);
    }

    #[Test]
    public function a_time_that_was_missed_shows_no_work_of_an_earlier_one(): void
    {
        $one = $this->schedule($this->analyst, ['every' => 'day']);
        $this->told('2027-07-14 08:00');
        $made = $this->comeOf($one)->sole();
        $this->ask($this->insider, 'GET', "/schedules/{$one->id}")->assertJsonPath('data.last.came_to', 'given')->assertJsonPath('data.last.order.id', $made->id);

        // Nobody looks on the 15th until its hour is long over.
        $this->told('2027-07-15 23:30');
        $page = $this->ask($this->insider, 'GET', "/schedules/{$one->id}")->assertOk();
        self::assertSame(['2027-07-15', 'missed', null], [$page->json('data.last.slot'), $page->json('data.last.came_to'), $page->json('data.last.order')]);
        self::assertSame($made->id, $this->again($one)->last_order_id, 'the schedule still knows what it became before');
    }

    #[Test]
    public function the_next_time_follows_the_clock_and_the_weekend_of_the_place(): void
    {
        $month = $this->schedule($this->analyst, ['every' => 'month', 'on_day' => 20]);
        $friday = $this->schedule($this->analyst, ['every' => 'workday', 'names' => ['en' => 'Another', 'ar' => 'آخر']]);
        $this->told('2027-07-15 08:00');
        self::assertSame('2027-07-16 08:00', $this->nextOf($friday));

        $this->isIn($this->ours, 'ZY', [5, 6], 'America/New_York');
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        self::assertSame(['America/New_York', '2027-07-20 08:00', '2027-07-19 08:00'], [$this->again($month)->zone, $this->nextOf($month, 'America/New_York'), $this->nextOf($this->movedOn($friday), 'America/New_York')]);

        $this->told('2027-07-20 01:00', 'America/New_York');
        self::assertCount(0, $this->comeOf($month));
        $this->told('2027-07-20 08:00', 'America/New_York');
        self::assertCount(1, $this->comeOf($month));
    }

    /** Sunday the 18th is over, and Monday comes. */
    private function movedOn(WorkforceSchedule $one): WorkforceSchedule
    {
        self::assertSame('2027-07-18 08:00', $this->nextOf($one, 'America/New_York'));
        $this->told('2027-07-18 08:00', 'America/New_York');

        return $one;
    }

    #[Test]
    public function an_hour_that_is_moved_on_a_day_that_was_done_promises_the_day_after(): void
    {
        $one = $this->schedule($this->analyst);
        $this->told('2027-07-14 08:00');
        $this->aWorkerComes();
        $this->at('2027-07-14 09:00');
        $this->ask($this->insider, 'PATCH', "/schedules/{$one->id}", ['seen' => $this->again($one)->lock_version, 'at' => '17:00'])->assertOk()->assertJsonPath('data.next_at', '2027-07-15T14:00:00+00:00');
        // Neither does the change of the quiet hours bring the same day a second time.
        $this->quiet('16:00', '18:00');
        self::assertSame('2027-07-15 18:00', $this->nextOf($one));
        $this->told('2027-07-15 18:00');
        self::assertSame([2, '2027-07-15'], [$this->comeOf($one)->count(), $this->again($one)->last_slot]);
    }

    #[Test]
    public function the_next_times_are_shown_by_the_clock_of_the_place_before_anything_is_kept(): void
    {
        $when = fn (array $rhythm, ?User $who = null): TestResponse => $this->ask($who ?? $this->insider, 'GET', '/schedules/when?'.http_build_query($rhythm));
        $there = fn (array $rhythm): array => $when($rhythm)->assertOk()->json('data.*.there');

        // It is Wednesday the 14th, seven in the morning.
        self::assertSame(['2027-07-14T08:00', '2027-07-15T08:00', '2027-07-16T08:00'], $there(['every' => 'day', 'at' => '08:00']));
        self::assertSame(['2027-07-18T09:00', '2027-07-25T09:00', '2027-08-01T09:00'], $there(['every' => 'week', 'at' => '09:00', 'on_day' => 7]));
        self::assertSame(['2027-10-05T09:00', '2028-01-05T09:00', '2028-04-05T09:00'], $there(['every' => 'quarter', 'at' => '09:00', 'on_day' => 5, 'from_on' => '2027-07-20']));
        $when(['every' => 'day', 'at' => '08:00'])->assertJsonPath('data.0.at', '2027-07-14T05:00:00+00:00')->assertJsonPath('meta.clock.name', 'Kuwait Time');

        // What falls into the quiet hours is shown when they are over, and what is urgent is not kept by them.
        $this->quiet('22:00', '09:30');
        self::assertSame('2027-07-14T09:30', $there(['every' => 'day', 'at' => '08:00'])[0]);
        self::assertSame('2027-07-14T08:00', $there(['every' => 'day', 'at' => '08:00', 'priority' => 'urgent'])[0]);

        // One that had its time today is not promised a second one, and the answers agree with each other.
        $one = $this->schedule($this->analyst, ['at' => '09:30']);
        $this->told('2027-07-14 09:30');
        self::assertSame('2027-07-15T17:00', $there(['every' => 'day', 'at' => '17:00', 'schedule' => $one->id])[0]);
        $this->ask($this->insider, 'GET', "/schedules/{$one->id}")->assertJsonPath('data.next_there', '2027-07-15T09:30')->assertJsonPath('data.clock.name_ar', 'توقيت الكويت');
        $this->ask($this->insider, 'GET', '/schedules/coming?days=2')->assertJsonPath('data.0.there', '2027-07-15T09:30');
        $this->ask($this->insider, 'GET', '/day')->assertJsonPath('data.tomorrow.schedules.0.there', '2027-07-15T09:30')->assertJsonPath('data.today', '2027-07-14')->assertJsonPath('data.clock.name', 'Kuwait Time');
        $this->ask($this->insider, 'GET', '/tower')->assertJsonPath('data.next.0.there', '2027-07-15T09:30');

        // Asking keeps nothing, needs the right to set one, and tells nothing of another office.
        self::assertSame(1, $this->pastTheDoors(static fn (): int => WorkforceSchedule::query()->count()));
        $when(['every' => 'week', 'at' => '08:00'])->assertUnprocessable();
        $when(['every' => 'week', 'at' => '08:00', 'on_day' => 8])->assertUnprocessable();
        $when(['every' => 'day', 'at' => '25:00'])->assertUnprocessable();
        $when(['every' => 'day', 'at' => '08:00', 'schedule' => 987654])->assertNotFound();
        self::assertContains($when(['every' => 'day', 'at' => '08:00'], $this->stranger)->status(), [403, 404]);
    }

    #[Test]
    public function an_end_of_the_day_that_is_paused_tells_nothing_until_it_goes_on(): void
    {
        $one = $this->dayEnd('18:00');
        $this->ask($this->insider, 'POST', "/schedules/{$one->id}/pause", ['seen' => $one->lock_version, 'why' => 'A holiday'])->assertOk()->assertJsonPath('data.next_at', null);
        $this->told('2027-07-14 18:00');
        self::assertSame([0, 'it_is_held', null], [$this->days()->count(), $this->again($one)->waits_why, $this->again($one)->last_came_to]);
        $this->told('2027-07-15 00:05');
        self::assertSame([0, 'missed', 'it_is_held'], [$this->days()->count(), $this->again($one)->last_came_to, $this->again($one)->last_why]);

        $this->ask($this->insider, 'POST', "/schedules/{$one->id}/go-on", ['seen' => $this->again($one)->lock_version, 'why' => 'It is over'])->assertOk();
        $this->told('2027-07-15 18:00');
        self::assertSame(['What 2027-07-15 came to'], $this->days()->pluck('title')->all());
    }

    #[Test]
    public function an_end_of_the_day_within_the_quiet_hours_tells_that_day_when_they_are_over(): void
    {
        $this->quiet('21:00', '07:00');
        $one = $this->dayEnd('21:30');
        self::assertSame('2027-07-15 07:00', $this->nextOf($one));
        $this->order($this->oursOffice, $this->analyst, ['stage' => 'failed', 'stage_reason' => 'went_wrong', 'stage_at' => now()->addHours(3)]);
        $this->told('2027-07-14 21:30');
        self::assertCount(0, $this->days());
        $this->told('2027-07-15 07:00');
        $this->told('2027-07-15 07:01');
        $told = $this->days()->sole();
        // What did not succeed on the 14th still stands open, as of now.
        self::assertSame(['What 2027-07-14 came to', 'Nothing was finished. Did not succeed: 1. Open now: 1.', '/workforce/day?on=2027-07-14'], [$told->title, $told->body, strtok((string) $told->deep_link, '&')]);
        self::assertSame(['2027-07-14', '2027-07-16 07:00'], [$this->again($one)->last_slot, $this->nextOf($one)]);
    }

    /** @return Collection<int, Notification> */
    private function days(): Collection
    {
        return Notification::query()->where('user_id', $this->insider->id)->where('type', NotificationTypes::WORKFORCE_DAY)->orderBy('id')->get()->toBase();
    }

    #[Test]
    public function the_next_times_move_in_the_moment_the_clock_the_weekend_or_the_quiet_hours_of_the_place_are_recorded_anew(): void
    {
        $friday = $this->schedule($this->analyst, ['every' => 'workday']);
        $this->told('2027-07-15 08:00');
        self::assertSame('2027-07-16 08:00', $this->nextOf($friday));

        // The weekend, the clock, the place of the company, and the hours of quiet. No command runs between them.
        $this->isIn($this->ours, 'ZY', [5, 6]);
        self::assertSame('2027-07-18 08:00', $this->nextOf($friday));
        $this->isIn($this->ours, 'ZY', [5, 6], 'America/New_York');
        self::assertSame(['America/New_York', '2027-07-18 08:00'], [$this->again($friday)->zone, $this->nextOf($friday, 'America/New_York')]);
        $this->isIn($this->ours, 'ZX', [6, 7], 'Asia/Dubai');
        self::assertSame(['Asia/Dubai', '2027-07-16 08:00'], [$this->again($friday)->zone, $this->nextOf($friday, 'Asia/Dubai')]);
        $this->quiet('07:00', '09:00');
        self::assertSame('2027-07-16 09:00', $this->nextOf($friday, 'Asia/Dubai'));
    }

    #[Test]
    public function a_pause_and_its_end_are_refused_where_the_schedule_changed_since_it_was_read(): void
    {
        $one = $this->schedule($this->analyst);
        $seen = $one->lock_version;
        $this->pastTheDoors(fn (): int => DB::table('workforce_schedules')->where('id', $one->id)->update(['at' => '10:00', 'lock_version' => $seen + 1]));

        $this->ask($this->insider, 'POST', "/schedules/{$one->id}/pause", ['seen' => $seen, 'why' => 'A holiday'])->assertStatus(409);
        self::assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceHold::query()->count()));

        $this->ask($this->insider, 'POST', "/schedules/{$one->id}/pause", ['seen' => $seen + 1, 'why' => 'A holiday'])->assertOk();
        $this->ask($this->insider, 'POST', "/schedules/{$one->id}/go-on", ['seen' => $seen])->assertStatus(409);
        $this->ask($this->insider, 'POST', "/schedules/{$one->id}/go-on", ['seen' => $this->again($one)->lock_version])->assertOk();
    }

    #[Test]
    public function whoever_may_set_schedules_and_not_give_work_reads_whom_a_schedule_can_be_given_to_and_no_more_than_the_list_of_the_staff_names(): void
    {
        $this->employ($this->oursOffice, state: WorkforceDeployment::SUSPENDED);
        $clerk = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_SCHEDULE], [$this->books['ours']->id]);
        $reader = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_ASSIGN], [$this->books['ours']->id]);

        $told = $this->ask($clerk, 'GET', '/schedules/whom')->assertOk()->assertJsonPath('meta.may', []);
        self::assertSame(['d'.$this->analyst->id], array_column($told->json('data'), 'id'));
        $listed = $this->ask($clerk, 'GET', '/employees')->assertOk()->json('data');
        self::assertSame([], array_diff(array_map(static fn (string $one): int => (int) substr($one, 1), array_column($told->json('data'), 'id')), array_column($listed, 'id')));

        $this->ask($this->insider, 'GET', '/schedules/whom')->assertOk()->assertJsonPath('meta.may', ['give']);
        $this->ask($clerk, 'GET', '/whom')->assertForbidden();
        $this->ask($reader, 'GET', '/schedules/whom')->assertForbidden();
        $this->ask($clerk, 'GET', '/schedules/whom', in: $this->theirsOffice)->assertNotFound();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Governance\ApprovalCenter;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Tower\Tower;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RhythmOfAnOffice;
use Tests\TestCase;

final class TowerTest extends TestCase
{
    use RefreshDatabase;
    use RhythmOfAnOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheRhythm();
        $this->travelTo(CarbonImmutable::parse('2027-07-14 10:00', 'Asia/Kuwait'));
    }

    /** @param  array<string, mixed>  $body */
    private function ask6(User $who, string $how, string $path, array $body = [], ?WorkforceOffice $in = null): TestResponse
    {
        return $this->callAs($who, $how, '/api/v1/workforce/offices/'.($in ?? $this->oursOffice)->id.$path, $body);
    }

    private function aBusyDay(): void
    {
        $day = ['due_on' => '2027-07-14', 'due_zone' => 'Asia/Kuwait'];
        foreach ([
            ['stage' => 'queued', 'priority' => 'urgent'], ['stage' => 'running'], ['stage' => 'needs_answer', 'stage_reason' => 'needs_answer'], ['stage' => 'failed', 'stage_reason' => 'went_wrong'], ['stage' => 'blocked', 'stage_reason' => 'no_budget'],
            ['stage' => 'completed'], ['stage' => 'queued', 'due_at' => now()->subHour()] + $day, ['stage' => 'waiting', 'stage_reason' => 'after_another', 'due_at' => now()->addHours(3)] + $day,
            // Of this one a reader without the right to costs is told nothing, in the number and in the list.
            ['stage' => 'in_review', 'needs' => [P::WORKFORCE_VIEW_COSTS], 'skill_key' => 'sales'],
        ] as $as) {
            $this->order($this->oursOffice, $this->analyst, $as + ['stage_at' => now()]);
        }
        $this->order($this->theirsOffice, null, ['stage' => 'queued'], $this->stranger);
        $this->schedule($this->analyst, ['at' => '15:00']);
        // Somebody else asks for more money for the office. What is asked about the books of the company is not of this number.
        foreach ([[ApprovalOperation::WORKFORCE_BUDGET_RAISE, 'legal_entity', 'legal_entity_id', $this->ours->id], [ApprovalOperation::REORDER_APPROVE, 'company', 'company_id', $this->books['ours']->id]] as [$what, $kind, $of, $id]) {
            DB::table('approvals')->insert([
                'operation' => $what, 'scope_kind' => $kind, $of => $id, 'payload' => '{"title":"More for July"}', 'payload_digest' => str_repeat('a', 64),
                'status' => 'pending', 'requested_by' => $this->insider->id, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    #[Test]
    public function every_number_is_the_length_of_its_list_for_every_reader(): void
    {
        $this->aBusyDay();
        $rich = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS, P::STRATEGY_VIEW, P::DASHBOARD_VIEW], [$this->books['ours']->id]);
        $seen = [];
        foreach (['owner' => $this->owner, 'insider' => $this->insider, 'rich' => $rich] as $name => $reader) {
            $counts = $this->ask6($reader, 'GET', '/tower')->assertOk()->json('data.counts');
            self::assertGreaterThan(20, count($counts['work']) + count($counts['employees']) + count($counts['schedules']));
            foreach ($counts as $group => $some) {
                foreach ($some as $key => $count) {
                    $list = $this->ask6($reader, 'GET', "/tower/{$group}.{$key}?per_page=100")->assertOk();
                    self::assertSame([$count, $count], [$list->json('meta.total'), count($list->json('data'))], "{$name}: {$group}.{$key}");
                }
            }
            $seen[$name] = $counts;
        }
        self::assertSame([8, 7, 8], [$seen['owner']['work']['open'], $seen['insider']['work']['open'], $seen['rich']['work']['open']]);
        self::assertSame(['running' => 1, 'needs_answer' => 1, 'stuck' => 2, 'late' => 1, 'at_risk' => 1, 'critical' => 1, 'done_today' => 1, 'done_with_a_result' => 0, 'failed_today' => 1],
            array_intersect_key($seen['insider']['work'], array_flip(['running', 'needs_answer', 'stuck', 'late', 'at_risk', 'critical', 'done_today', 'done_with_a_result', 'failed_today'])));
        self::assertSame(['at_work' => 1, 'busy' => 1, 'free' => 0], array_slice($seen['insider']['employees'], 0, 3));
        self::assertSame(1, $seen['insider']['schedules']['today']);
        self::assertSame([1, 0], [$seen['owner']['approvals']['for_you'], $seen['insider']['approvals']['for_you'] ?? 0]);
    }

    #[Test]
    public function the_day_tells_of_everybody_who_had_a_part_in_it(): void
    {
        $this->aBusyDay();
        $omar = $this->worker($this->oursOffice);
        $name = $omar->employee()->withoutGlobalScopes()->sole()->name_en;
        foreach ([['stage' => 'completed'], ['stage' => 'failed', 'stage_reason' => 'went_wrong'], ['stage' => 'queued']] as $as) {
            $this->order($this->oursOffice, $omar, $as + ['stage_at' => now()]);
        }
        $this->schedule($omar, ['at' => '16:00', 'skill_key' => null, 'input' => ['question' => 'As usual']]);

        $day = $this->ask6($this->insider, 'GET', '/day')->assertOk()->json('data');
        foreach (['failed', 'open'] as $list) {
            self::assertContains($name, array_column(array_column($day[$list], 'who'), 'name'), $list);
        }
        self::assertContains($name, array_column(array_column($day['tomorrow']['schedules'], 'who'), 'name'));
    }

    #[Test]
    public function what_is_not_known_is_said_and_never_told_as_nought(): void
    {
        $told = $this->ask6($this->insider, 'GET', '/tower', in: $this->ownBooksOffice)->assertOk()->json('data');
        self::assertSame(0, $told['counts']['work']['open']);
        self::assertSame([[], 0], [$told['not_counted'], $told['counts']['projects']['open']]);
        // Where a piece is not there to count its own, it is named and not told as nought.
        $alone = new Tower(app(OfficeHours::class), app(ApprovalCenter::class), app(OfficeLedger::class), []);
        self::assertSame(['projects', 'quality'], $alone->notCountedYet());
        self::assertSame(['employees', 'work', 'schedules', 'approvals'], $this->inOffice($this->ownBooksOffice, $this->insider, fn (): array => array_values(array_unique(array_column($alone->counts($this->ownBooksOffice, $this->insider), 'group')))));
        self::assertSame([null, null, 'no_books_are_read'], [$told['cost_today'], $told['books_read']['oldest'], $told['books_read']['why']['key']]);
        self::assertSame('0', rtrim(rtrim($this->ask6($this->owner, 'GET', '/tower')->json('data.cost_today.total'), '0'), '.') ?: '0');
        $day = $this->ask6($this->insider, 'GET', '/day', in: $this->ownBooksOffice)->assertOk()->json('data');
        self::assertSame('Nothing was finished. Nothing is open. Nothing is set for tomorrow.', $day['sentence']['en']);
        $this->ask6($this->insider, 'GET', '/tower/work.nothing')->assertNotFound()->assertJsonPath('message', 'Nothing is counted by this name.');
        $this->ask6($this->insider, 'GET', '/day?on=2027-07-15')->assertStatus(422);
        $this->ask6($this->insider, 'GET', '/day?on=2027-05-15')->assertStatus(422);
    }

    #[Test]
    public function each_address_asks_for_its_right_and_another_office_is_not_there(): void
    {
        $one = $this->schedule($this->analyst);
        $viewer = $this->userWith([P::WORKFORCE_VIEW, P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $keeper = $this->userWith([P::WORKFORCE_VIEW, P::STRATEGY_VIEW, P::WORKFORCE_ADMINISTER], [$this->books['ours']->id]);
        foreach (['/tower', '/tower/work.open', '/day', '/heard', '/schedules', '/schedules/coming', '/schedules/'.$one->id] as $path) {
            $this->ask6($viewer, 'GET', $path)->assertOk();
            $this->ask6($this->stranger, 'GET', $path)->assertNotFound();
        }
        self::assertSame([], $this->ask6($viewer, 'GET', '/schedules/'.$one->id)->json('data.may'));
        foreach ([['GET', '/schedules/fits'], ['PUT', '/schedules/quiet-hours'], ['POST', '/schedules'], ['PATCH', '/schedules/'.$one->id], ['POST', '/schedules/'.$one->id.'/pause'], ['POST', '/schedules/'.$one->id.'/end'], ['GET', '/health']] as [$how, $path]) {
            $this->ask6($viewer, $how, $path)->assertForbidden();
        }
        // A schedule of ours is not there in another office that is open to the same person.
        $this->ask6($this->insider, 'GET', '/schedules/'.$one->id, in: $this->twoBooksOffice)->assertNotFound();
        $this->ask6($this->insider, 'POST', '/schedules/'.$one->id.'/end', ['seen' => 0], $this->twoBooksOffice)->assertNotFound();

        $health = $this->ask6($keeper, 'GET', '/health')->assertOk()->json('data');
        self::assertSame([true, null], [$health['looks'][0]['late'], $health['looks'][0]['last']]);
        $this->theClockLooks();
        self::assertFalse($this->ask6($keeper, 'GET', '/health')->json('data.looks.0.late'));
        self::assertCount(8, $health['what_is_done']);
        $platform = $this->callAs($keeper, 'GET', '/api/v1/workforce/center/running')->assertOk();
        self::assertStringNotContainsString('Rosalie', $platform->getContent());
        self::assertSame(6, $platform->json('data.offices.on'));
        $this->callAs($viewer, 'GET', '/api/v1/workforce/center/running')->assertForbidden();
    }

    #[Test]
    public function a_schedule_is_set_changed_paused_and_ended_over_the_wire(): void
    {
        $says = ['deployment' => $this->analyst->id, 'skill' => 'sales', 'every' => 'week', 'at' => '09:00', 'on_day' => 7];
        $made = $this->ask6($this->insider, 'POST', '/schedules', $says)->assertCreated()->json('data');
        self::assertSame(['on', 'Skill sales', '2027-07-18T06:00:00+00:00', ['change', 'pause', 'end'], false], [$made['state'], $made['names']['en'], $made['next_at'], $made['may'], $made['of_the_terms']]);

        $this->ask6($this->insider, 'POST', '/schedules', ['on_day' => null] + $says)->assertStatus(422)->assertJsonPath('problems', ['say_on_which_day']);
        $this->ask6($this->insider, 'POST', '/schedules', ['every' => 'hour'] + $says)->assertStatus(422);
        $this->ask6($this->insider, 'POST', '/schedules', ['at' => '9'] + $says)->assertStatus(422);
        $this->ask6($this->insider, 'POST', '/schedules', ['skill' => 'not_known'] + $says)->assertStatus(422)->assertJsonPath('problems', ['not_among_its_skills']);
        $this->ask6($this->insider, 'POST', '/schedules', ['deployment' => $this->worker($this->twoBooksOffice)->id] + $says)->assertStatus(422)->assertJsonPath('problems', ['employee_not_there']);
        $this->ask6($this->insider, 'POST', '/schedules', ['deployment' => $this->worker($this->oursOffice, level: 1)->id] + $says)->assertStatus(422)->assertJsonPath('problems', ['level_too_low']);

        $path = '/schedules/'.$made['id'];
        $this->ask6($this->insider, 'PATCH', $path, ['seen' => 7, 'at' => '10:00'])->assertStatus(409);
        $now = $this->ask6($this->insider, 'PATCH', $path, ['seen' => $made['seen'], 'every' => 'day', 'at' => '10:30'])->assertOk()->json('data');
        self::assertSame(['day', null, '2027-07-14T07:30:00+00:00'], [$now['every'], $now['on_day'], $now['next_at']]);
        $this->ask6($this->insider, 'POST', $path.'/pause', ['seen' => $now['seen']])->assertStatus(422)->assertJsonPath('problems', ['say_why']);
        $rests = $this->ask6($this->insider, 'POST', $path.'/pause', ['seen' => $now['seen'], 'why' => 'Not this week'])->assertOk()->json('data');
        self::assertSame(['Not this week', null, true], [$rests['paused']['why'], $rests['next_at'], in_array('go_on', $rests['may'], true)]);
        self::assertSame([], $this->ask6($this->insider, 'GET', '/schedules/coming')->json('data'));
        $tower = $this->ask6($this->insider, 'GET', '/tower')->json('data');
        self::assertSame([0, 1, []], [$tower['counts']['schedules']['today'], $tower['counts']['schedules']['paused'], $tower['next']]);
        self::assertSame(0, $this->ask6($this->insider, 'GET', '/day')->json('data.counts.tomorrow'));
        $this->ask6($this->insider, 'POST', $path.'/go-on', ['seen' => $rests['seen']])->assertOk()->assertJsonPath('data.paused', null);
        self::assertCount(7, $this->ask6($this->insider, 'GET', '/schedules/coming')->json('data'));

        $this->ask6($this->insider, 'PUT', '/schedules/quiet-hours', ['from' => '09:00', 'until' => null])->assertStatus(422);
        $this->ask6($this->insider, 'PUT', '/schedules/quiet-hours', ['from' => '09:00', 'until' => '11:00'])->assertOk()->assertJsonPath('data.quiet_hours.until', '11:00');
        self::assertSame('2027-07-14T08:00:00+00:00', ($now = $this->ask6($this->insider, 'GET', $path)->json('data'))['next_at']);
        $this->ask6($this->insider, 'POST', $path.'/end', ['seen' => $now['seen']])->assertOk()->assertJsonPath('data.state', 'ended')->assertJsonPath('data.may', []);
        $this->ask6($this->insider, 'POST', '/schedules', ['does' => 'day_end', 'every' => 'workday', 'at' => '18:00'])->assertCreated()->assertJsonPath('data.who', null);
        self::assertSame(['workforce.schedule.set', 'workforce.schedule.changed', 'workforce.hold.placed', 'workforce.hold.lifted', 'workforce.office.quiet_hours', 'workforce.schedule.ended', 'workforce.schedule.set'],
            AuditLog::query()->withoutGlobalScopes()->where('user_id', $this->insider->id)->where('action', 'like', 'workforce.%')->orderBy('id')->pluck('action')->all());
    }

    #[Test]
    public function a_day_that_fits_is_proposed_and_nothing_of_it_stands(): void
    {
        $this->skillsDo(['odoo_coverage' => self::found(), 'executive_brief' => self::found()]);
        $who = $this->worker($this->oursOffice);
        $fits = collect($this->ask6($this->insider, 'GET', '/schedules/fits')->assertOk()->json('data'))->keyBy('key');
        self::assertSame(['coverage_check', $who->id, null], [$fits['data_first']['method'], $fits['data_first']['deployment'], $fits['data_first']['stands']]);
        self::assertSame(['area_brief', 'nobody_here_can_do_it', 'day_end'], [$fits['brief']['method'], $fits['money']['why_not']['key'], $fits['end_of_the_day']['does']]);
        self::assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceSchedule::query()->count()));
        $this->ask6($this->insider, 'POST', '/schedules', ['deployment' => $who->id, 'method' => 'coverage_check', 'every' => 'day', 'at' => '07:30'])->assertCreated();
        self::assertNotNull(collect($this->ask6($this->insider, 'GET', '/schedules/fits')->json('data'))->firstWhere('key', 'data_first')['stands']);
    }

    #[Test]
    public function what_was_done_with_a_schedule_and_a_title_that_is_closed_to_the_reader(): void
    {
        $one = $this->schedule($this->analyst, ['at' => '11:00']);
        $this->travelTo(CarbonImmutable::parse('2027-07-14 11:00', 'Asia/Kuwait'));
        $this->theClockLooks();
        $told = $this->ask6($this->insider, 'GET', '/schedules/'.$one->id)->assertOk()->json('data');
        self::assertSame(['given', 'Sales of the day', 1, 'given'], [$told['last']['came_to'], $told['last']['order']['title'], count($told['before']), $told['before'][0]['came_to']]);
        self::assertSame(1, $this->pastTheDoors(static fn (): int => WorkforceOrder::query()->count()));
    }

    #[Test]
    public function a_clock_that_does_not_look_is_said_before_every_count_and_to_every_reader(): void
    {
        $this->schedule($this->analyst, ['at' => '15:00']);
        $plain = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $this->ask6($plain, 'GET', '/tower')->assertJsonPath('data.clock', ['late' => true, 'last' => null]);
        $this->theClockLooks();
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $told = $this->ask6($plain, 'GET', '/tower')->assertJsonPath('data.clock', ['late' => false, 'last' => null])->json('data');
        self::assertSame([0, 1], [$told['counts']['schedules']['due_and_waiting'], count($told['next'])]);

        $this->travel(3)->days();
        $told = $this->ask6($plain, 'GET', '/tower')->json('data');
        self::assertSame([true, '2027-07-14T07:00:00+00:00'], [$told['clock']['late'], CarbonImmutable::parse($told['clock']['last'])->utc()->toIso8601String()]);
        // Its time was three days ago, so it is none that comes.
        self::assertSame([1, []], [$told['counts']['schedules']['due_and_waiting'], $told['next']]);
        $this->ask6($plain, 'GET', '/tower/schedules.due_and_waiting')->assertOk()->assertJsonCount(1, 'data');
    }

    #[Test]
    public function of_a_day_that_is_over_nothing_is_said_of_what_was_set_for_the_next(): void
    {
        $this->schedule($this->analyst, ['at' => '11:00']);
        foreach (['2027-07-14 11:00', '2027-07-15 11:00', '2027-07-16 11:00'] as $time) {
            $this->travelTo(CarbonImmutable::parse($time, 'Asia/Kuwait'));
            $this->theClockLooks();
            $this->aWorkerComes();
        }
        $told = $this->ask6($this->insider, 'GET', '/day?on=2027-07-14')->assertOk()->json('data');
        self::assertSame([true, null, null, null, 'what_was_set_is_not_kept'], [$told['is_over'], $told['tomorrow'], $told['counts']['tomorrow'], $told['counts']['due_tomorrow'], $told['why_no_tomorrow']['key']]);
        self::assertSame('Finished: 1. Nothing is open now.', $told['sentence']['en']);
        $today = $this->ask6($this->insider, 'GET', '/day')->assertOk()->json('data');
        self::assertSame([false, null, 'Finished: 1. Nothing is open. Tomorrow: by schedule 1, due 0.'], [$today['is_over'], $today['why_no_tomorrow'], $today['sentence']['en']]);
    }

    #[Test]
    public function a_failure_that_was_put_right_later_stays_among_the_failures_of_its_day_with_what_was_done(): void
    {
        CarbonImmutable::setTestNow('2027-07-14 09:00 UTC');
        $order = $this->pastTheDoors(fn (): WorkforceOrder => $this->order($this->oursOffice, $this->employ($this->oursOffice), ['stage' => 'failed', 'stage_reason' => 'went_wrong', 'stage_at' => now()]));
        $tell = fn (Actor $by, string $from, string $to, ?string $why = null): mixed => $this->pastTheDoors(fn () => app(OfficeEvents::class)->tell($this->oursOffice, new OfficeEvent(EventType::OrderStage, $by, order: (int) $order->id, facts: ['from' => $from, 'to' => $to, 'why' => $why])));
        $tell(Actor::platform(), 'running', 'failed', 'went_wrong');
        $day = fn (): array => $this->callAs($this->insider, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/day?on=2027-07-14")->assertOk()->json('data');
        self::assertSame([1, null], [$day()['counts']['failed'], $day()['failed'][0]['since']]);

        CarbonImmutable::setTestNow('2027-07-15 09:00 UTC');
        $tell(Actor::person($this->insider), 'failed', 'queued');
        $this->pastTheDoors(fn (): bool => $order->forceFill(['stage' => 'running', 'stage_reason' => null, 'stage_at' => now()])->save());

        $told = $day();
        self::assertSame([1, 'went_wrong', 'running', 'Taken up again by '.$this->insider->name.'.'], [$told['counts']['failed'], $told['failed'][0]['why']['key'], $told['failed'][0]['since']['stage'], $told['failed'][0]['since']['en']]);
        self::assertStringContainsString('Did not succeed: 1', $told['sentence']['en']);
        self::assertSame(0, $this->callAs($this->insider, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/day?on=2027-07-15")->json('data.counts.failed'), 'It is told on the day it failed.');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Rhythm;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Rhythm\Heard;
use App\Domain\Workforce\Rhythm\HearsForTheWorkforce;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Rhythm\Triggers;
use App\Models\AuditLog;
use App\Models\Jurisdiction;
use App\Models\LegalObligation;
use App\Models\StrategyGuardian;
use App\Models\StrategyIncident;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHeard;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RhythmOfAnOffice;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

final class TriggersTest extends TestCase
{
    use RefreshDatabase;
    use RhythmOfAnOffice;
    use WritesDatedLegalRecords;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheRhythm();
        $this->skillsDo(['compliance_review' => self::found(), 'plan_follow_up' => self::found(), 'executive_brief' => self::found()]);
        $this->travelTo(CarbonImmutable::parse('2027-07-14 09:00', 'Asia/Kuwait'));
    }

    /** @param  list<string>  $triggers */
    private function listener(array $triggers, ?WorkforceOffice $office = null, array $terms = [], int $level = 2): WorkforceDeployment
    {
        return $this->worker($office ?? $this->oursOffice, $terms + ['triggers' => $triggers], $level);
    }

    /** @param  array<string, mixed>  $facts */
    private function hear(string $trigger, string $key, array $facts = [], ?WorkforceOffice $office = null, ?string $of = null, ?int $id = null): int
    {
        return app(Triggers::class)->heard(new Heard($this->pastTheDoors(fn () => WorkforceOffice::query()->with('members')->findOrFail(($office ?? $this->oursOffice)->id)), $trigger, $key, now()->toImmutable(), $of, $id, $facts));
    }

    #[Test]
    public function what_was_heard_is_told_by_the_clock_of_the_office(): void
    {
        $this->isIn($this->ours, 'ZY', null, 'Asia/Dubai');
        $this->travelTo(CarbonImmutable::parse('2027-07-14 21:30', 'UTC'));
        $this->listener(['law_changed']);
        $this->hear('law_changed', 'at_night', ['kind' => 'law']);

        $this->callAs($this->insider, 'GET', '/api/v1/workforce/offices/'.$this->oursOffice->id.'/heard')->assertOk()
            ->assertJsonPath('meta.zone', 'Asia/Dubai')->assertJsonPath('data.0.happened_at', '2027-07-14T21:30:00+00:00')->assertJsonPath('data.0.happened_there', '2027-07-15T01:30');
    }

    /** @return Collection<int, WorkforceHeard> */
    private function all(): Collection
    {
        return $this->pastTheDoors(static fn (): Collection => WorkforceHeard::query()->orderBy('id')->get()->toBase());
    }

    /** @return Collection<int, WorkforceOrder> */
    private function woken(): Collection
    {
        return $this->pastTheDoors(static fn (): Collection => WorkforceOrder::query()->whateverItNeeds()->where('came_from', 'heard')->orderBy('id')->get()->toBase());
    }

    #[Test]
    public function the_same_change_ten_times_and_a_hundred_like_it_are_one_piece_of_work(): void
    {
        $this->listener(['law_changed']);
        $this->listener(['law_changed']);
        foreach (range(1, 10) as $time) {
            $this->hear('law_changed', 'the_same', ['kind' => 'law']);
        }
        foreach (range(1, 30) as $time) {
            $this->hear('law_changed', 'like_it:'.$time, ['kind' => 'law'], of: 'legal_rule_version', id: $time);
        }
        self::assertCount(31, $this->all());
        $this->theClockLooks();
        self::assertCount(0, $this->woken());

        $this->travel(10)->minutes();
        $this->theClockLooks();
        $this->theClockLooks();
        self::assertSame([null], $this->all()->pluck('why')->unique()->values()->all());
        $order = $this->woken()->sole();
        self::assertSame(['event', null, $this->owner->id, 'normal', 20], [$order->kind, $order->asked_by_user_id, $order->on_behalf_of, $order->priority, count($order->sources)]);
        self::assertSame('health_of_compliance', $order->input['method']);
        self::assertSame(['given'], $this->all()->pluck('state')->unique()->values()->all());
        self::assertCount(2, $this->all()->first()->serves);

        // What comes while it has not begun joins it. What comes when it is at work waits for its end.
        $this->hear('law_changed', 'later', ['kind' => 'law']);
        $this->travel(10)->minutes();
        $this->theClockLooks();
        self::assertSame([1, 'joined'], [$this->woken()->count(), $this->all()->last()->state]);
        $this->aWorkerComes();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        $this->hear('law_changed', 'after_it', ['kind' => 'law']);
        $this->travel(10)->minutes();
        $this->theClockLooks();
        self::assertCount(2, $this->woken());
    }

    #[Test]
    public function what_is_critical_waits_for_neither_the_others_nor_the_morning(): void
    {
        $this->listener(['alert_raised']);
        $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $by) => app(OfficeHours::class)->keepQuiet($office, '08:30', '12:00', $by));
        self::assertSame(0, $this->hear('alert_raised', 'mild', ['severity' => 'warning']));
        $this->travel(20)->minutes();
        $this->theClockLooks();
        self::assertCount(0, $this->woken());
        self::assertSame(1, $this->hear('alert_raised', 'grave', ['severity' => 'critical', 'critical' => true]));
        self::assertSame('urgent', $this->woken()->sole()->priority);
    }

    #[Test]
    public function nothing_is_written_where_nobody_listens_and_nothing_that_is_not_known(): void
    {
        $this->listener(['law_changed'], level: 1);
        $this->listener(['day_due']);
        self::assertSame(0, $this->hear('law_changed', 'one', ['kind' => 'law']));
        $this->hear('no_such_thing', 'one');
        $this->hear('day_due', 'one', ['on' => 'A sentence about a person']);
        $this->hear('day_due', 'two', ['amount' => 5]);
        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        $this->hear('day_due', 'three', ['on' => '2027-07-20']);
        self::assertCount(0, $this->all());
    }

    #[Test]
    public function one_office_hears_nothing_of_another_and_a_change_reaches_the_group_as_well(): void
    {
        foreach ([$this->oursOffice, $this->theirsOffice, $this->groupOffice] as $office) {
            $this->listener(['law_changed'], $office);
        }
        app(HearsForTheWorkforce::class)->changed($this->ours, new Change(Change::LAW, now()->toImmutable(), 'legal_rule_version', 7));
        app(HearsForTheWorkforce::class)->changed($this->ours, new Change(Change::BUDGET, now()->toImmutable(), 'strategy_budget', 7));
        self::assertSame([$this->oursOffice->id, $this->groupOffice->id], $this->all()->pluck('office_id')->sort()->values()->all());
    }

    #[Test]
    public function a_flood_ends_at_the_number_of_a_day_and_says_so(): void
    {
        config(['premier.workforce.heard.a_day' => 2]);
        $this->listener(['law_changed']);
        foreach (range(1, 3) as $time) {
            $this->hear('law_changed', 'flood:'.$time, ['kind' => 'law']);
            $this->travel(11)->minutes();
            $this->theClockLooks();
            $this->aWorkerComes();
        }
        self::assertSame([['given', null], ['given', null], ['nothing', 'enough_for_today']], $this->all()->map(static fn (WorkforceHeard $one): array => [$one->state, $one->why])->all());
        self::assertCount(2, $this->woken());
    }

    #[Test]
    public function being_woken_gives_no_right(): void
    {
        $this->listener(['law_changed'], terms: ['skills' => []]);
        $this->hear('law_changed', 'one', ['kind' => 'law']);
        $who = $this->listener(['day_due']);
        $this->hear('day_due', 'one', ['on' => '2027-07-20']);
        $this->pastTheDoors(fn () => $who->forceFill(['responsible_user_id' => $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id])->id])->save());
        $this->travel(11)->minutes();
        $this->theClockLooks();
        self::assertSame([['nothing', 'has_no_way_to_do_it'], ['nothing', 'not_yours_to_give']], $this->all()->map(static fn (WorkforceHeard $one): array => [$one->state, $one->why])->all());
        self::assertCount(0, $this->woken());
    }

    #[Test]
    public function what_a_guardian_found_wakes_an_employee_once_however_often_it_is_seen(): void
    {
        $this->listener(['alert_raised']);
        $incident = $this->incident([P::DASHBOARD_VIEW]);
        $its = fn (array $as) => $this->pastTheDoors(static fn () => StrategyIncident::query()->withoutGlobalScopes()->whereKey($incident)->update($as + ['last_changed_at' => now()]));
        $its(['guardian' => 'commerce', 'severity' => 'high']);
        $heard = fn (): int => $this->all()->where('trigger', TriggerCatalogue::ALERT_RAISED)->count();
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        self::assertSame(1, $heard());

        // Its figures move and another guardian joins: the same matter. It is graver: that is looked into once more.
        $its(['seen_times' => 5]);
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        self::assertSame(1, $heard());
        $its(['severity' => 'critical']);
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        self::assertSame(2, $heard());
    }

    #[Test]
    public function what_nobody_tells_of_is_looked_for_and_found_once(): void
    {
        $this->listener(['day_due', 'approval_given', 'milestone_due', 'alert_raised', 'sync_done']);
        $due = $this->obligationDue('2027-07-20');
        $this->obligationDue('2027-09-20');
        DB::table('approvals')->insert([
            'operation' => ApprovalOperation::GOVERNANCE_ACT_RECORD, 'scope_kind' => 'legal_entity', 'legal_entity_id' => $this->ours->id, 'status' => 'approved', 'payload' => '{}', 'payload_digest' => hash('sha256', '{}'),
            'requested_by' => $this->owner->id, 'requested_at' => now(), 'decided_by' => $this->owner->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $heard = $this->all()->where('trigger', TriggerCatalogue::DAY_DUE);
        self::assertSame([['legal_obligation', $due->id]], $heard->map(static fn (WorkforceHeard $one): array => [$one->subject_type, $one->subject_id])->values()->all());
        self::assertSame(1, $this->all()->where('trigger', TriggerCatalogue::APPROVAL_GIVEN)->count());
    }

    private function obligationDue(string $on): LegalObligation
    {
        $place = Jurisdiction::query()->firstOrCreate(['code' => 'ZZ'], ['country_code' => 'ZZ', 'level' => 'country', 'name' => 'Inventia', 'name_ar' => 'إنفنتيا', 'timezone' => 'Asia/Kuwait']);

        return $this->duty($this->ours, $place, null, $on);
    }

    #[Test]
    public function what_is_critical_makes_work_that_has_not_begun_urgent_and_stands_beside_what_has(): void
    {
        $this->listener(['alert_raised']);
        $this->hear('alert_raised', 'mild', ['severity' => 'warning', 'guardian' => 'cash']);
        $this->travel(11)->minutes();
        $this->theClockLooks();
        self::assertSame('normal', ($order = $this->woken()->sole())->priority);

        self::assertSame(0, $this->hear('alert_raised', 'grave', ['severity' => 'critical', 'guardian' => 'cash', 'critical' => true]));
        self::assertSame(['urgent', 'joined'], [$this->woken()->sole()->priority, $this->all()->last()->state]);
        self::assertSame(1, AuditLog::query()->where('action', 'workforce.order.presses_more')->count());

        // It is at work on what was known before.
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($order->id)->update(['stage' => 'running']));
        self::assertSame(1, $this->hear('alert_raised', 'graver', ['severity' => 'critical', 'guardian' => 'stock', 'critical' => true]));
        self::assertSame(['urgent', 'urgent'], $this->woken()->pluck('priority')->all());
        // The next one joins that which has not begun, and so does what is mild.
        self::assertSame(0, $this->hear('alert_raised', 'gravest', ['severity' => 'critical', 'guardian' => 'sales', 'critical' => true]));
        $this->hear('alert_raised', 'mild_too', ['severity' => 'warning', 'guardian' => 'sales']);
        $this->travel(11)->minutes();
        $this->theClockLooks();
        self::assertSame([2, ['given', 'joined', 'given', 'joined', 'joined']], [$this->woken()->count(), $this->all()->pluck('state')->all()]);
        self::assertSame([$this->woken()->last()->id], $this->all()->last()->orders);
    }

    #[Test]
    public function what_waited_while_an_office_rested_until_it_was_old_becomes_no_work(): void
    {
        $this->listener(['alert_raised']);
        $this->hear('alert_raised', 'mild', ['severity' => 'warning', 'guardian' => 'cash']);
        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        $this->travel(20)->days();
        $this->putOffice($this->oursOffice, WorkforceOffice::ON);
        $this->hear('alert_raised', 'new', ['severity' => 'warning', 'guardian' => 'stock']);
        $this->theClockLooks();
        self::assertSame([['nothing', 'it_was_no_news_any_more'], ['waiting', null]], $this->all()->map(static fn (WorkforceHeard $one): array => [$one->state, $one->why])->all());
        self::assertCount(0, $this->woken());
        $this->travel(10)->minutes();
        $this->theClockLooks();
        self::assertSame(['given', 1], [$this->all()->last()->state, $this->woken()->count()]);
        self::assertStringContainsString('Times it was heard of: 1, last on 2027-08-03', $this->woken()->sole()->purpose);
    }

    #[Test]
    public function what_an_event_was_about_is_told_by_its_record_and_that_it_is_critical_to_whoever_may_read_that(): void
    {
        $this->listener(['alert_raised', 'approval_given']);
        $incident = $this->incident([P::DASHBOARD_VIEW]);
        $this->hear('alert_raised', 'grave', ['severity' => 'critical', 'guardian' => 'revenue', 'critical' => true], of: 'strategy_incident', id: $incident);
        $this->hear('approval_given', 'yes', ['operation' => 'payroll.run']);
        $seen = function (array $rights): array {
            $told = $this->callAs($this->userWith([P::WORKFORCE_VIEW, ...$rights], [$this->books['ours']->id]), 'GET', '/api/v1/workforce/offices/'.$this->oursOffice->id.'/heard')->assertOk();
            $told->assertJsonMissingPath('data.0.facts')->assertDontSee('payroll.run')->assertDontSee('guardian');

            return array_column($told->json('data'), 'is_critical');
        };
        self::assertSame([[false, null], [false, null], [false, true]], [$seen([]), $seen([P::STRATEGY_VIEW]), $seen([P::STRATEGY_VIEW, P::DASHBOARD_VIEW])]);
    }

    #[Test]
    public function an_alert_that_was_called_false_while_it_waited_begins_no_work_and_one_that_comes_back_does(): void
    {
        $this->listener(['alert_raised']);
        $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $by) => app(OfficeHours::class)->keepQuiet($office, '08:30', '12:00', $by));
        $incident = $this->incident([P::DASHBOARD_VIEW]);
        $raised = fn (string $key): int => $this->hear('alert_raised', $key, ['severity' => 'warning', 'guardian' => 'revenue'], of: 'strategy_incident', id: $incident);
        $raised('first');
        $this->theClockLooks();
        self::assertSame(['waiting'], $this->all()->pluck('state')->all());

        // In the quiet hours somebody looks at it and says that it was a holiday.
        $becomes = fn (string $state, ?string $verdict) => $this->pastTheDoors(static fn () => StrategyIncident::query()->withoutGlobalScopes()->whereKey($incident)->update(['state' => $state, 'verdict' => $verdict]));
        $becomes(StrategyIncident::CLOSED, StrategyIncident::FALSE_ALARM);
        $this->travelTo(CarbonImmutable::parse('2027-07-14 12:30', 'Asia/Kuwait'));
        $this->theClockLooks();
        self::assertSame([['nothing', 'it_was_over_before_work_began']], $this->all()->map(static fn (WorkforceHeard $one): array => [$one->state, $one->why])->all());
        self::assertCount(0, $this->woken());
        // What was heard and why nothing came of it stays to be read.
        $this->callAs($this->insider, 'GET', '/api/v1/workforce/offices/'.$this->oursOffice->id.'/heard')->assertOk()->assertJsonCount(1, 'data');

        // It came back graver: that is another alert, and it is looked into.
        $becomes(StrategyIncident::OPEN, null);
        $raised('second');
        $this->travel(11)->minutes();
        $this->theClockLooks();
        self::assertSame([['nothing', 'it_was_over_before_work_began'], ['given', null]], $this->all()->map(static fn (WorkforceHeard $one): array => [$one->state, $one->why])->all());
        self::assertCount(1, $this->woken());
    }

    /** @param  list<string>  $needs */
    private function incident(array $needs): int
    {
        return $this->pastTheDoors(function () use ($needs): int {
            $its = ['legal_entity_id' => $this->ours->id];
            $words = ['en' => 'Invented', 'ar' => 'Invented'];
            $guardian = StrategyGuardian::query()->firstOrCreate($its + ['guardian' => 'revenue'], ['cadence' => 'daily', 'hour' => 7, 'look_back_days' => 28, 'horizon_days' => 90, 'rest_hours' => 6, 'quiet_days' => 14]);

            return (int) StrategyIncident::query()->create($its + [
                'guardian_id' => $guardian->id, 'guardian' => 'revenue', 'cause' => 'sales_fall', 'key' => str_repeat('a', 64), 'severity' => 'critical', 'first_severity' => 'critical', 'urgency' => 'soon', 'direction' => 'down', 'needs' => $needs,
                'titled' => $words, 'told' => $words, 'confidence' => ['level' => 'low', 'because' => []], 'detectors' => ['revenue_shift'], 'digest' => str_repeat('a', 64), 'on_day' => '2027-07-14', 'opened_at' => now(), 'last_seen_at' => now(), 'last_changed_at' => now(),
            ])->id;
        });
    }
}

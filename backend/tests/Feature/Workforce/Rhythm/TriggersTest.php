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
use App\Models\Jurisdiction;
use App\Models\LegalObligation;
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
}

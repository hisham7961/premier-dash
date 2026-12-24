<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Guard\GuardianDesk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\StrategyForecast;
use App\Models\StrategyGuardianProposal;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\Support\StrategyRecords\Guard;
use Tests\TestCase;

/** From a way that was chosen to what came of it, and what the guardians learn from how they were judged. */
final class WhatIsDoneAboutItTest extends TestCase
{
    use GuardedCompany;
    use RefreshDatabase;

    private StrategyIncident $fall;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom(permissions: [...self::READS_ALL, P::STRATEGY_APPROVE, P::STRATEGY_ADMINISTER]);
        $this->salesThatFall();
        $this->look();
        $this->fall = $this->incident('sales_fall');
    }

    #[Test]
    public function a_light_way_becomes_a_task_and_is_measured_once_its_days_are_over(): void
    {
        $way = $this->way('call_who_buys_less');
        $this->act($way, 'choose', ['because' => 'They know us', 'holder_id' => $this->insider->id, 'due_on' => '2026-07-12'])->assertOk()
            ->assertJsonPath('data.state', 'underway')->assertJsonPath('data.holder.id', $this->insider->id);
        $task = Task::query()->withoutGlobalScopes()->findOrFail($this->way('call_who_buys_less')->task_id);
        $this->assertSame((int) $this->insider->id, (int) $task->assigned_to);
        $this->assertSame('taken', $this->incident('sales_fall')->state);

        // Whoever did it says so. A day that is still to come is not believed.
        $this->act($way, 'done', ['on' => '2026-07-06', 'note' => 'All called'])->assertUnprocessable()->assertJsonPath('problems', ['day_out_of_range']);
        $this->act($way, 'done', ['on' => '2026-07-05', 'note' => 'All called'])->assertOk()->assertJsonPath('data.state', 'done')->assertJsonPath('data.measure_on', '2026-08-05');

        foreach (['2026-07-10', '2026-07-20', '2026-07-30'] as $day) {
            $this->sold($day, '500.000');
        }

        $this->laterBy(30);
        $this->follow();
        $this->assertSame('done', $this->way('call_who_buys_less')->state, 'Its days are not over.');
        $this->laterBy(1);
        $this->follow();
        $measured = $this->way('call_who_buys_less');
        $this->assertSame(['measured', 'reached'], [$measured->state, $measured->outcome], (string) json_encode([$measured->before, $measured->after, $measured->change]));
        $this->callAs($this->insider, 'GET', $this->guardAt('/remedies/'.$way->id))->assertOk()->assertJsonPath('data.result.outcome', 'reached');
    }

    #[Test]
    public function a_way_that_touches_prices_waits_for_a_yes_which_holds_for_what_was_asked_and_once(): void
    {
        $way = $this->way('run_an_offer');
        $this->act($way, 'start')->assertUnprocessable()->assertJsonPath('problems', ['not_in_this_state']);
        $asked = $this->act($way, 'choose', ['because' => 'July is quiet'])->assertOk()->assertJsonPath('data.state', 'waiting')->json('data.approval_id');
        $this->act($way, 'start')->assertUnprocessable();
        $this->assertSame(0, Task::query()->withoutGlobalScopes()->count());

        $this->assertSame([], $this->answered($asked));
        $this->act($way, 'start')->assertOk()->assertJsonPath('data.state', 'underway');
        $this->act($way, 'start')->assertUnprocessable();
        $this->assertNotNull(Approval::query()->findOrFail($asked)->consumed_at);
        $this->assertSame(1, AuditLog::query()->where('action', 'strategy.remedy.started')->count());
    }

    #[Test]
    public function a_yes_does_not_hold_for_something_that_was_changed_after_it(): void
    {
        $way = $this->way('run_an_offer');
        $asked = $this->act($way, 'choose', ['because' => 'July is quiet'])->json('data.approval_id');
        $this->answered($asked);
        $this->unattended($this->ours, fn () => $this->way('run_an_offer')->forceFill(['due_on' => '2026-12-31'])->save());

        $this->act($way, 'start')->assertUnprocessable();
        $this->assertSame('approved', $this->way('run_an_offer')->state);
    }

    #[Test]
    public function to_leave_it_as_it_is_closes_the_incident_with_the_reason(): void
    {
        $this->act($this->way('do_nothing'), 'choose', ['because' => 'A quiet season'])->assertOk();
        $closed = $this->incident('sales_fall');
        $this->assertSame('closed', $closed->state);
        $this->act($this->way('call_who_buys_less'), 'choose', ['because' => 'After all'])->assertUnprocessable()->assertJsonPath('problems', ['incident_is_closed']);
    }

    #[Test]
    public function work_nobody_gives_up_keeps_its_incident_open_and_a_late_one_is_said_once(): void
    {
        $way = $this->way('call_who_buys_less');
        $this->act($way, 'choose', ['because' => 'They know us', 'holder_id' => $this->insider->id, 'due_on' => '2026-07-06'])->assertOk();
        $this->callAs($this->insider, 'POST', $this->guardAt('/incidents/'.$this->fall->id.'/close'), ['verdict' => 'right', 'note' => 'Enough'])
            ->assertUnprocessable()->assertJsonPath('problems', ['work_is_underway']);

        foreach ([3, 1] as $days) {
            $this->laterBy($days);
            $this->follow();
        }

        $this->assertSame(1, $this->unattended($this->ours, fn () => $this->fall->steps()->where('step', 'remedy_late')->count()));
        $this->act($way, 'drop', ['note' => 'Another way is better'])->assertOk()->assertJsonPath('data.state', 'dropped');
        $this->callAs($this->insider, 'POST', $this->guardAt('/incidents/'.$this->fall->id.'/close'), ['verdict' => 'right', 'note' => 'Enough'])->assertOk()->assertJsonPath('data.state', 'closed');
    }

    #[Test]
    public function who_may_see_every_figure_is_told_once_and_nobody_else(): void
    {
        $blind = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::SALES_VIEW], [$this->books['ours']->id]), $this->ours);
        $told = fn () => Notification::query()->where('type', NotificationTypes::STRATEGY_INCIDENT)->get();
        $this->assertGreaterThan(0, $told()->count());
        $this->assertSame(0, $told()->where('user_id', $blind->id)->count());
        $first = $told()->count();

        $this->laterBy(1);
        $this->look();
        $this->assertSame($first, $told()->count(), 'The same again is no news.');

        // Nobody takes it, and that is told once more.
        $this->laterBy(3);
        $this->follow();
        $this->assertGreaterThan($first, $told()->count());
        $after = $told()->count();
        $this->laterBy(1);
        $this->follow();
        $this->assertSame($after, $told()->count());
    }

    #[Test]
    public function a_guardian_opens_a_task_by_itself_only_where_the_company_said_so(): void
    {
        $this->assertSame(0, Task::query()->withoutGlobalScopes()->count());
        $this->unattended($this->theirs, function (): void {
            $revenue = app(GuardianDesk::class)->one(app(CompanyKnowledge::class)->of($this->theirs), 'revenue');
            $this->assertSame([], app(GuardianDesk::class)->set($revenue, ['opens_tasks' => true], 'Go on', $this->owner)[1]);
        });
        $this->salesThatFall('theirs');
        $this->look($this->theirs);

        $this->fall = $this->incident('sales_fall', $this->theirs);
        $ways = $this->unattended($this->theirs, fn () => $this->fall->remedies()->get()->keyBy('way'));
        $this->assertSame(['underway', null], [$ways['call_who_buys_less']->state, $ways['call_who_buys_less']->holder_id]);
        $this->assertSame([StrategyRemedy::OFFERED], $ways->where('weight', '!=', 'light')->pluck('state')->unique()->all());
        $this->laterBy(1, 'theirs');
        $this->look($this->theirs);
        $this->assertSame(1, Task::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function alarms_that_were_mostly_false_lead_to_a_suggestion_that_changes_nothing_by_itself(): void
    {
        $this->unattended($this->ours, function (): void {
            foreach (range(1, 5) as $one) {
                $made = $this->fall->replicate(['key', 'state'])->forceFill(['key' => hash('sha256', (string) $one), 'state' => 'closed', 'verdict_at' => now(), 'verdict' => $one > 4 ? 'right' : 'false_alarm']);
                $made->save();
            }
        });
        $this->laterBy(1);
        $this->follow();
        $suggested = $this->unattended($this->ours, fn () => StrategyGuardianProposal::query()->sole());
        $this->assertSame(['suggested', 5, 4], [$suggested->state, $suggested->learned['judged'], $suggested->learned['false_alarms']]);
        $this->assertSame([], $this->guardian('revenue')->limits);

        $path = $this->guardAt('/guardians/revenue/proposals');
        $asked = $this->callAs($this->insider, 'POST', $path, ['suggestion_id' => $suggested->id, 'because' => 'Too many false ones'])->assertCreated()->json('data.approval_id');
        $this->assertSame([], $this->guardian('revenue')->limits);
        $this->assertSame([], $this->answered($asked));
        $this->assertSame($suggested->settings['limits'], $this->guardian('revenue')->limits);
        $this->assertSame('adopted', $suggested->refresh()->state);
    }

    #[Test]
    public function a_forecast_is_kept_as_it_was_first_said_and_compared_when_the_month_is_over(): void
    {
        $this->unattended($this->ours, function (): void {
            app(Guard::class)->makeFor($this->ours, $this->insider);
            $june = DateRange::of(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-30'));
            StrategyForecast::query()->where('method', 'invented')->firstOrFail()->forceFill([
                'metric' => 'revenue', 'days_from' => $june->startDate(), 'days_to' => $june->endDate(), 'expected' => app(CompanyFigures::class)->metric($this->ours, 'revenue', $june)->metric->toKept(),
            ])->save();
        });
        $this->laterBy(3);
        $this->follow();
        $checked = $this->unattended($this->ours, fn () => StrategyForecast::query()->where('method', 'invented')->firstOrFail());
        $this->assertSame('checked', $checked->state);
        $this->callAs($this->insider, 'GET', $this->guardAt('/forecasts'))->assertOk()->assertJsonFragment(['id' => (int) $checked->id, 'state' => 'checked']);
    }

    private function way(string $which): StrategyRemedy
    {
        return $this->unattended($this->ours, fn (): StrategyRemedy => StrategyRemedy::query()->where('incident_id', $this->fall->id)->where('way', $which)->firstOrFail());
    }

    /** @param  array<string, mixed>  $with */
    private function act(StrategyRemedy $way, string $act, array $with = []): TestResponse
    {
        return $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/{$act}"), $with);
    }
}

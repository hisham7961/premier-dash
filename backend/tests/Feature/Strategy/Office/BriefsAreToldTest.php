<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Office;

use App\Domain\Access\Permissions as P;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Office\BriefKinds;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\StrategyBrief;
use App\Models\StrategyBriefMark;
use App\Models\StrategyBriefSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\OfficeWorld;
use Tests\Support\SpeaksAsTold;
use Tests\TestCase;

/** When briefs are written, whom they reach, and what happens where nobody answers. */
final class BriefsAreToldTest extends TestCase
{
    use OfficeWorld;
    use RefreshDatabase;

    private const BRIEFS = 'strategy.office.briefs';

    private const EVENTS = 'strategy.office.events';

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom('2026-07-05 08:00:00');
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section());
    }

    #[Test]
    public function every_morning_writes_the_day_before_once_and_the_month_when_it_is_over(): void
    {
        $this->turn(self::BRIEFS);
        $first = $this->written();
        $this->assertContains(['daily', '2026-07-04_2026-07-04'], $first, 'The day the center is turned on has its brief.');
        $this->assertNotContains('monthly', array_column($first, 0), 'And nothing of an earlier day is made up for.');

        $this->travelTo('2026-07-06 05:30:00 Asia/Kuwait');
        $this->assertSame('finished', $this->turn(self::BRIEFS)?->state);
        $this->assertSame([...$first, ['daily', '2026-07-05_2026-07-05']], $this->written());
        $this->travelTo('2026-07-06 06:30:00 Asia/Kuwait');
        $this->assertNull($this->turn(self::BRIEFS));

        $this->travelTo('2026-08-01 05:30:00 Asia/Kuwait');
        $this->turn(self::BRIEFS);
        $this->assertContains(['monthly', '2026-07-01_2026-07-31'], $this->written());
    }

    #[Test]
    public function every_kind_is_about_the_days_that_ended_before_it(): void
    {
        $day = CarbonImmutable::parse('2027-01-04');
        $about = static fn (string $kind): array => [BriefKinds::slot($days = BriefKinds::days($kind, $day)), BriefKinds::slot(BriefKinds::before($days))];

        $this->assertSame([
            'daily' => ['2027-01-03_2027-01-03', '2026-12-27_2026-12-27'], 'weekly' => ['2026-12-28_2027-01-03', '2026-12-21_2026-12-27'], 'monthly' => ['2026-12-01_2026-12-31', '2026-11-01_2026-11-30'],
            'quarterly' => ['2026-10-01_2026-12-31', '2026-07-01_2026-09-30'], 'annual' => ['2026-01-01_2026-12-31', '2025-01-01_2025-12-31'],
        ], array_combine(BriefKinds::WITH_A_RHYTHM, array_map($about, BriefKinds::WITH_A_RHYTHM)));

        $this->travelTo('2027-01-01 05:30:00 Asia/Kuwait');
        $this->turn(self::BRIEFS);
        $this->assertSame([], array_diff(['daily', 'monthly', 'quarterly', 'annual'], array_column($this->written(), 0)), 'The first of January writes them all.');
    }

    #[Test]
    public function somebody_is_told_at_their_own_hour_in_their_own_zone_and_once(): void
    {
        $this->insider->forceFill(['timezone' => 'Europe/London'])->save();
        $this->wants(['rhythms' => ['daily' => ['is_on' => true, 'hour' => 9]]]);

        $this->travelTo('2026-07-06 07:30:00 UTC');
        $this->turn(self::BRIEFS);
        $this->assertCount(0, $this->toldOf(NotificationTypes::STRATEGY_BRIEF), 'It is half past eight in London.');

        $this->travelTo('2026-07-06 08:05:00 UTC');
        $this->turn(self::BRIEFS);
        $told = $this->toldOf(NotificationTypes::STRATEGY_BRIEF);
        $this->assertSame([(int) $this->insider->id], $told->pluck('user_id')->map(intval(...))->all());
        $this->assertStringContainsString('/strategy/briefings/', (string) $told[0]->deep_link);

        // The worker died after telling and before remembering that it did.
        StrategyBriefSetting::query()->withoutGlobalScopes()->update(['told' => '{}']);
        $this->travelTo('2026-07-06 08:25:00 UTC');
        $this->assertNotNull($this->turn(self::BRIEFS));
        $this->assertCount(1, $this->toldOf(NotificationTypes::STRATEGY_BRIEF));
    }

    #[Test]
    public function whoever_lost_the_company_or_paused_is_told_nothing(): void
    {
        $this->wants(['rhythms' => ['daily' => ['is_on' => true, 'hour' => 7]], 'paused_until' => '2026-07-06']);
        $this->travelTo('2026-07-06 07:30:00 Asia/Kuwait');
        $this->turn(self::BRIEFS);
        $this->assertCount(0, $this->toldOf(NotificationTypes::STRATEGY_BRIEF));

        DB::table('user_company_access')->where('user_id', $this->insider->id)->delete();
        $this->travelTo('2026-07-07 07:30:00 Asia/Kuwait');
        $this->turn(self::BRIEFS);
        $this->assertCount(0, $this->toldOf(NotificationTypes::STRATEGY_BRIEF));
    }

    #[Test]
    public function something_critical_reaches_who_may_read_of_it_and_nobody_twice(): void
    {
        $says = static fn (string $words): \Closure => static fn (): BriefPart => self::section(self::fact($words, Severity::CRITICAL, [P::FINANCE_VIEW_PROFIT]));
        SpeaksAsTold::$says = $says('Margin fell to 3%');
        $blind = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));

        $this->turn(self::EVENTS);
        $told = $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL);
        $this->assertContains((int) $this->insider->id, $told->pluck('user_id')->map(intval(...))->all());
        $this->assertNotContains((int) $blind->id, $told->pluck('user_id')->map(intval(...))->all());
        $this->callAs($blind, 'GET', $this->officeAt('/briefs?kind=event'))->assertOk()->assertJsonPath('meta.total', 0);
        $this->callAs($blind, 'GET', $this->officeAt('/today'))->assertOk()->assertJsonPath('data.grave', []);

        SpeaksAsTold::$says = $says('Margin fell to 2%');
        $this->travelTo(now()->addHour());
        $this->turn(self::EVENTS);
        $this->assertCount($told->count(), $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL), 'The figure moved and the thing is the same.');
        $this->assertCount(1, $this->events());
    }

    #[Test]
    public function high_is_told_to_who_asked_for_it_and_none_is_none(): void
    {
        SpeaksAsTold::$says = static fn (): BriefPart => self::section(self::fact(severity: Severity::HIGH));
        $this->turn(self::EVENTS);
        $this->assertCount(0, $this->events());

        $this->wants(['tells_from' => 'high']);
        $this->travelTo(now()->addHour());
        $this->turn(self::EVENTS);
        $this->assertSame([(int) $this->insider->id], $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL)->pluck('user_id')->map(intval(...))->all());

        $this->wants(['tells_from' => 'none']);
        SpeaksAsTold::$says = static fn (): BriefPart => self::section(self::fact(severity: Severity::CRITICAL, link: '/strategy/incidents/8'));
        $this->travelTo(now()->addHour());
        $this->turn(self::EVENTS);
        $this->assertCount(1, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL, $this->insider));
    }

    #[Test]
    public function what_nobody_answers_goes_to_the_stand_in_and_then_to_the_center_and_an_answer_ends_it(): void
    {
        $standIn = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $this->wants(['answer_within_hours' => 2, 'stand_in_id' => $standIn->id]);
        StrategyBriefSetting::query()->withoutGlobalScopes()->create(['legal_entity_id' => $this->ours->id, 'user_id' => $standIn->id, 'rhythms' => [], 'tells_from' => 'none']);
        SpeaksAsTold::$says = static fn (): BriefPart => self::section(self::fact(severity: Severity::CRITICAL));

        $this->turn(self::EVENTS);
        $this->assertCount(0, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL, $standIn));
        $this->travelTo(now()->addHours(2));
        $this->turn(self::EVENTS);
        $this->assertCount(1, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL, $standIn), 'Whoever stands in is asked although they turned their own off.');

        $this->travelTo(now()->addHours(23));
        $this->turn(self::EVENTS);
        $this->assertGreaterThan(0, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL, $this->owner)->where('level', 2)->count());
        $all = $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL)->count();

        $this->callAs($this->insider, 'POST', $this->officeAt('/briefs/'.$this->events()[0]->id.'/acknowledge'))->assertOk()->assertJsonPath('data.is_mine', true);
        $this->assertSame(0, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL)->whereNull('acknowledged_at')->count());
        $this->travelTo(now()->addHours(3));
        $this->turn(self::EVENTS);
        $this->assertCount($all, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL));
        $this->assertSame(1, StrategyBriefMark::query()->withoutGlobalScopes()->whereNotNull('acknowledged_at')->count());

        $this->callAs($this->insider, 'GET', $this->officeAt('/sent'))->assertOk()->assertJsonPath('data.0.acknowledged_by', $this->insider->name);
    }

    #[Test]
    public function an_answer_given_in_the_notices_counts_as_well(): void
    {
        SpeaksAsTold::$says = static fn (): BriefPart => self::section(self::fact(severity: Severity::CRITICAL));
        $this->turn(self::EVENTS);
        $all = $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL);
        Notification::query()->withoutGlobalScopes()->whereKey($all[0]->id)->update(['acknowledged_at' => now(), 'acknowledged_by' => $all[0]->user_id]);

        $this->travelTo(now()->addHours(26));
        $this->turn(self::EVENTS);
        $this->assertCount($all->count(), $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL));
    }

    #[Test]
    public function a_company_without_the_center_has_no_turn_and_writes_nothing(): void
    {
        $this->turnFor($this->ours, false);
        $this->travelTo('2026-07-06 05:30:00 Asia/Kuwait');
        $this->artisan('premier:strategy-turns');
        $this->assertSame([], $this->written());
        $this->assertContains(['daily', '2026-07-05_2026-07-05'], $this->written($this->twoBooks), 'And the others are written all the same.');
    }

    /** @param  array<string, mixed>  $what */
    private function wants(array $what, ?User $who = null): void
    {
        $this->callAs($who ?? $this->insider, 'PUT', $this->officeAt('/settings'), $what)->assertOk();
    }

    /** @return list<array{0: string, 1: string}> */
    private function written(?LegalEntity $company = null): array
    {
        return $this->unattended($company ?? $this->ours, static fn (): array => StrategyBrief::query()->where('kind', '!=', 'event')->orderBy('id')->get()->map(static fn (StrategyBrief $one): array => [$one->kind, $one->slot])->all());
    }

    /** @return list<StrategyBrief> */
    private function events(): array
    {
        return $this->unattended($this->ours, static fn (): array => StrategyBrief::query()->whateverItNeeds()->where('kind', 'event')->get()->all());
    }
}

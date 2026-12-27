<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Tower\Heard;
use App\Models\AuditLog;
use App\Models\LegalEntity;
use App\Models\StrategyInboxMark;
use App\Models\StrategyIncident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TowerOfTheWorld;
use Tests\TestCase;

final class EachCauseIsToldOnceTest extends TestCase
{
    use RefreshDatabase;
    use TowerOfTheWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTower();
    }

    public function test_one_cause_that_four_see_is_one_line_with_four_reasons(): void
    {
        $case = $this->shortPayout();
        $about = 'payout:'.$this->at['gateway']->id.':po-1';
        $incident = $this->found($this->ownBooks, 'critical', ['subject' => $about], 'finance');
        $notice = $this->notified($this->insider, $this->ownBooks, 'An incident was opened', ['type' => 'strategy_incident', 'dedupe_key' => 'strategy_incident:'.$incident->id.':opened']);
        $this->anotherEngine(fn (User $reader, array $companies): Heard => new Heard([self::signal('workforce.order', 7, $this->ownBooks, 'medium', causes: ['guard.incident:'.$incident->id], areas: ['operations'], asOf: now()->toIso8601String())]));

        self::assertSame(['guard.incident:'.$incident->id], $this->standing($this->ownBooks));

        $one = $this->alertsAt('guard.incident:'.$incident->id, $this->ownBooks)->assertOk()->json('data');
        self::assertEqualsCanonicalizing(['guard.incident:'.$incident->id, 'enterprise.case:'.$case->id, 'notices.notice:'.$notice->id, 'workforce.order:7'], array_column($one['told'], 'key'));
        self::assertSame('critical', $one['severity'], 'The gravest of the four.');
        self::assertCount(4, array_unique(array_column(array_column($one['told'], 'from'), 'text')));
        self::assertNotContains(null, array_column($one['told'], 'as_of'), 'Each says from when it is.');
        self::assertSame('7 KWD', self::cell($one['worth']));
        self::assertTrue($one['rank']['first']);
        // It is the same alert by the name of any of the four.
        self::assertSame($one['key'], $this->alertsAt('enterprise.case:'.$case->id, $this->ownBooks)->assertOk()->json('data.key'));
        // Two causes in one company, and the same words in another, stay apart.
        $this->found($this->ownBooks);
        $this->found($this->ours);
        self::assertCount(2, $this->standing($this->ownBooks));
        self::assertCount(3, $this->standing([$this->ownBooks, $this->ours], $this->other));
    }

    public function test_what_four_guardians_see_is_one_matter_and_whoever_may_see_one_part_gets_that_part_alone(): void
    {
        $part = static fn (string $says, array $needs, string $severity = 'medium'): array => ['titled' => ['en' => $says, 'ar' => $says], 'told' => ['en' => 'Seen by one', 'ar' => 'رآه واحد'], 'severity' => $severity, 'needs' => $needs, 'confidence' => ['level' => 'high'], 'at' => now()->toIso8601String(), 'data_as_of' => null];
        $one = $this->found($this->ownBooks, 'high', [
            'titled' => ['en' => 'Money is late', 'ar' => 'تأخر المال'], 'told' => ['en' => 'Seen by one', 'ar' => 'رآه واحد'], 'needs' => [P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_MARKETING],
            'parts' => ['treasury' => $part('Money is late', [P::ENTERPRISE_VIEW_TREASURY], 'high'), 'marketing' => $part('Advertising stopped', [P::ENTERPRISE_VIEW_MARKETING]), 'commerce' => $part('Orders fell', [P::ENTERPRISE_VIEW_TREASURY]), 'supply' => ['gone' => true, ...$part('It is over there', [])]],
        ], 'treasury');
        $told = $this->alertsAt('guard.incident-'.$one->id, $this->ownBooks)->assertOk()->json('data');
        self::assertSame(['Treasury guardian', 'Commerce guardian', 'Marketing guardian'], array_column(array_column($told['told'], 'from'), 'text'));
        self::assertCount(1, $this->standing($this->ownBooks));
        $this->alertsAt('guard.incident-'.$one->id, $this->ownBooks, 'take')->assertOk();
        self::assertSame(1, DB::table('audit_logs')->where('action', 'like', 'strategy.incident.%')->count(), 'Taken once, however many see it.');

        $some = $this->letInto($this->userWith(array_values(array_diff([P::ENTERPRISE_VIEW, P::STRATEGY_VIEW, ...self::SEES_THE_TOWER], [P::ENTERPRISE_VIEW_TREASURY])), []), $this->ownBooks);
        $page = $this->page('alerts', $this->ownBooks, by: $some);
        self::assertStringContainsString('Advertising stopped', json_encode($page));
        self::assertStringNotContainsString('Money is late', json_encode($page));
        self::assertStringNotContainsString('Orders fell', json_encode($page));
        self::assertStringContainsString('is on this page: '.$this->ownBooks->displayName('en'), json_encode($page['gaps']));
        self::assertFalse($this->alertsAt('guard.part-'.$one->id, $this->ownBooks, by: $some)->assertOk()->json('data.may.close'));
    }

    public function test_an_open_critical_one_is_never_behind_the_others_and_never_out_of_sight(): void
    {
        $low = array_map(fn (int $n): StrategyIncident => $this->found($this->ownBooks, 'high', ['titled' => ['en' => 'High '.$n, 'ar' => 'مرتفع '.$n]]), range(1, 12));
        $critical = $this->found($this->ownBooks, 'critical', ['titled' => ['en' => 'The critical one', 'ar' => 'الحرج'], 'confidence' => ['level' => 'low', 'because' => []]]);
        $first = array_key_first(self::rows($this->page('today', $this->ownBooks), 'now', 'what'));
        self::assertSame('guard.incident:'.$critical->id.'-'.$this->ownBooks->id, $first);

        // Put off by somebody it is out of the way, by day and with why, and back when it is graver.
        $key = 'guard.incident:'.$low[0]->id;
        $this->alertsAt($key, $this->ownBooks, 'put-off', ['until' => '2026-05-16', 'why' => 'Not today'])->assertStatus(422)->assertJsonPath('problems.0', 'the_day_has_gone');
        $this->alertsAt($key, $this->ownBooks, 'put-off', ['until' => '2027-05-16', 'why' => 'Not this year'])->assertStatus(422)->assertJsonPath('problems.0', 'too_far_away');
        $this->alertsAt($key, $this->ownBooks, 'put-off', ['until' => '2026-05-20'])->assertStatus(422)->assertJsonValidationErrors('why');
        $this->alertsAt($key, $this->ownBooks, 'put-off', ['until' => '2026-05-20', 'why' => 'The supplier answers then'])->assertOk()->assertJsonPath('data.state', 'put_off')->assertJsonPath('data.may.wake', true);
        self::assertCount(12, $this->standing($this->ownBooks));
        self::assertSame([$key], $this->standing($this->ownBooks, state: 'put_off'));
        $this->alertsAt($key, $this->ownBooks, 'wake')->assertOk()->assertJsonPath('data.state', 'open');
        self::assertCount(13, $this->standing($this->ownBooks));
    }

    public function test_it_is_taken_and_closed_where_it_lives_with_who_and_why(): void
    {
        $incident = $this->found($this->ownBooks);
        $key = 'guard.incident:'.$incident->id;
        $this->alertsAt($key, $this->ownBooks, 'take')->assertOk()->assertJsonPath('data.state', 'taken')->assertJsonPath('data.who', $this->insider->name);
        $this->alertsAt($key, $this->ownBooks, 'close', ['verdict' => 'right'])->assertStatus(422)->assertJsonValidationErrors('why');
        $this->alertsAt($key, $this->ownBooks, 'close', ['verdict' => 'right', 'why' => 'Put right with the bank'])->assertOk()->assertJsonPath('data', null);
        $its = $this->unattended($this->ownBooks, static fn (): StrategyIncident => $incident->fresh());
        self::assertSame(['closed', 'right'], [$its->state, $its->verdict]);
        self::assertCount(0, $this->standing($this->ownBooks));
        $this->alertsAt($key, $this->ownBooks)->assertNotFound();

        // Money that did not agree ends where it is explained, and is only put off from here, for whoever says so.
        $case = $this->shortPayout();
        $key = 'enterprise.case:'.$case->id;
        $told = $this->alertsAt($key, $this->ownBooks)->assertOk()->json('data');
        self::assertSame([false, true, false], [$told['may']['close'], $told['may']['put_off'], $told['may']['take']]);
        self::assertStringStartsWith('/enterprise/cases/', $told['may']['closed_where']);
        $this->alertsAt($key, $this->ownBooks, 'close', ['verdict' => 'right', 'why' => 'Never mind'])->assertStatus(422)->assertJsonPath('problems.0', 'not_this_one');
        $this->alertsAt($key, $this->ownBooks, 'put-off', ['until' => '2026-05-20', 'why' => 'The bank answers then'])->assertOk()->assertJsonPath('data.state', 'put_off');
        self::assertSame(['The bank answers then', '2026-05-20'], [StrategyInboxMark::query()->withoutGlobalScopes()->sole()->note, StrategyInboxMark::query()->withoutGlobalScopes()->sole()->put_off_until->toDateString()]);
        self::assertSame(1, AuditLog::query()->where('action', 'strategy.inbox.marked')->count());
        self::assertSame([[], [$key]], [$this->standing($this->ownBooks), $this->standing($this->ownBooks, $this->other)]);
        // The day it was put off to has come.
        $this->travelTo('2026-05-20 09:00:00');
        self::assertCount(1, $this->standing($this->ownBooks));
    }

    public function test_whoever_may_not_read_a_part_is_told_that_it_is_missing_and_nothing_of_it(): void
    {
        $this->found($this->ownBooks, 'high', ['needs' => [P::FINANCE_VIEW_PROFIT]]);
        $blind = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW], []);
        $this->letInto($blind, $this->ownBooks);
        $told = $this->page('today', $this->ownBooks, by: $blind);
        $gaps = implode(' ', array_column($told['gaps'], 'text'));
        self::assertStringContainsString('Differences in money are not shown', $gaps);
        self::assertStringContainsString('Papers and obligations are not shown', $gaps);
        self::assertStringContainsString('rest on what you may not see: 1', $gaps);
        self::assertStringContainsString('not everybody could be asked', json_encode($told['blocks']['now']), 'That nothing was told is no good news.');

        // Nor is a difference in money there by its own name.
        $case = $this->shortPayout();
        self::assertStringNotContainsString('po-1', json_encode($this->page('alerts', $this->ownBooks, ['size' => 100], $blind)));
        $this->alertsAt('enterprise.case:'.$case->id, $this->ownBooks, by: $blind)->assertNotFound();
        // An alert of another company is not there for whoever has no company there, by any name.
        $elsewhere = $this->found($this->ours);
        $this->alertsAt('guard.incident:'.$elsewhere->id, $this->ownBooks)->assertNotFound();
        $this->alertsAt('guard.incident:'.$elsewhere->id, $this->ours, by: $blind)->assertStatus(404);
        $this->alertsAt('guard.incident:'.$elsewhere->id, $this->ours, 'close', ['verdict' => 'right', 'why' => 'Not mine'], $blind)->assertStatus(404);
        self::assertSame('open', $this->unattended($this->ours, static fn (): string => $elsewhere->fresh()->state));
        $this->ask('today', $this->ours, by: $blind)->assertNotFound();
    }

    public function test_an_engine_that_fails_is_named_and_the_others_are_told(): void
    {
        $this->found($this->ownBooks);
        $this->anotherEngine(static fn (): Heard => throw new \RuntimeException('Invented'));
        $told = $this->page('today', $this->ownBooks);
        self::assertCount(1, $told['blocks']['now']['rows']);
        self::assertStringContainsString('Could not be asked just now: AI employees', implode(' ', array_column($told['gaps'], 'text')));
    }

    public function test_a_day_with_nothing_and_a_center_that_is_off(): void
    {
        $told = $this->page('today', $this->ownBooks);
        self::assertStringContainsString('Nothing wants a hand today', json_encode($told['blocks']['now']), json_encode($told['gaps']));
        self::assertArrayNotHasKey('waits', $told['blocks']);
        self::assertStringContainsString('No system is connected yet', json_encode($told['blocks']['sources']));

        // The guardians are off: that is said, and is not a quiet day.
        $this->turnTheCenter(false);
        self::assertStringContainsString('not everybody could be asked', json_encode($this->page('today', $this->ownBooks)['blocks']['now']));

        $this->turnTheEnterprise(false);

        foreach (['today', 'areas', 'alerts', 'health', 'targets', 'risks', 'decisions', 'companies', 'report'] as $page) {
            $this->ask($page, $this->ownBooks)->assertStatus(403);
        }
    }

    /**
     * What is told of on a page of alerts, by its keys, without the sources of this world that nobody read yet.
     *
     * @param  LegalEntity|list<LegalEntity>  $of
     * @return list<string>
     */
    private function standing(LegalEntity|array $of, ?User $by = null, string $state = 'standing'): array
    {
        $keys = array_keys(self::rows($this->page('alerts', $of, ['size' => 100] + ($state === 'standing' ? [] : ['state' => $state]), $by), 'alerts', 'what'));

        return array_values(array_filter(array_map(static fn (string $one): string => (string) preg_replace('/-\d+$/', '', $one), $keys), static fn (string $one): bool => ! str_starts_with($one, 'enterprise.account')));
    }
}

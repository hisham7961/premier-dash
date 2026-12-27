<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Guard;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Guard\ADay;
use App\Domain\Strategy\Guard\GuardFollow;
use App\Domain\Strategy\Guard\Guardians;
use App\Domain\Strategy\Guard\LookEngine;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use App\Models\Task;
use App\Models\WorkTurn;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\WatchedByGuardians;
use Tests\TestCase;

/** What raises a matter, what does not, and what a guardian that is off, held or used up leaves alone. */
final class HowLoudTheGuardiansAreTest extends TestCase
{
    use RefreshDatabase;
    use WatchedByGuardians;

    public function test_a_budget_that_moved_while_a_feast_came_and_the_stock_ended_is_one_matter_with_what_else_could_explain_it(): void
    {
        // On 27 May 2026 the feast of the sacrifice begins.
        $this->watchFrom('2026-06-08 07:00:00');
        Http::fake();
        $campaign = fn (string $day, string $budget): mixed => $this->takeIn($this->of['ads'], 'campaigns', [['key' => 'c-1', 'seen_at' => $day.'T06:00:00Z', 'level' => 'campaign', 'name' => 'Spring', 'state' => 'on', 'currency' => 'KWD', 'budget_day' => $budget]]);
        $campaign('2026-03-20', '100');
        $campaign('2026-05-25', '300');
        $claims = static fn (string $orders): array => ['children' => ['ad_claims' => [['key' => 'a', 'action' => 'purchase', 'window' => '7d_click', 'model' => 'last_click', 'is_counted' => true, 'number' => $orders, 'value' => $orders.'0']]]];
        $this->spends('2026-03-20', '2026-05-24', '100', as: $claims('20'));
        $this->spends('2026-05-25', '2026-06-07', '300', as: $claims('15'));
        $this->everyDay('2026-04-10', '2026-06-07', fn (string $day) => $this->sells($day, 2));
        $this->takeIn($this->of['store'], 'stock', array_map(static fn (string $day, string $left): array => ['key' => "{$day}-SKU-1", 'on_day' => $day, 'place_key' => 'own', 'place_kind' => 'own', 'product_key' => 'p1', 'sku' => 'SKU-1', 'on_hand' => $left, 'free' => $left], ['2026-05-20', '2026-06-05'], ['40', '0']));
        $this->only('marketing');
        $this->look();

        $all = $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', 'ad_budget_moved')->get());
        self::assertCount(1, $all, json_encode($this->checks('marketing')));
        $one = $all->first();
        self::assertStringContainsString('Spring', $one->titled['en'].$one->told['en']);
        self::assertStringContainsString('c-1', (string) $one->subject);

        // What else moved is laid beside it as what could explain it, and never as its cause.
        $told = $this->callAs($this->insider, 'GET', $this->guardAt('/incidents/'.$one->id))->assertOk()->json('data');
        $clues = array_column($told['diagnosis']['clues'], null, 'key');
        self::assertArrayHasKey('season', $clues, json_encode($told['diagnosis']));
        self::assertSame(['alternative', true], [$clues['season']['role'], $clues['season']['is_sentence']]);

        // Somebody does the light work. What comes of it has no figure of its own, and is not said to have worked.
        $way = $this->unattended($this->ours, static fn (): StrategyRemedy => StrategyRemedy::query()->where('incident_id', $one->id)->where('way', 'go_through_the_campaigns')->firstOrFail());
        $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/choose"), ['because' => 'It was not meant.', 'holder_id' => $this->insider->id, 'due_on' => '2026-06-20'])->assertOk()->assertJsonPath('data.state', 'underway');
        $done = $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/done"), ['on' => '2026-06-08', 'note' => 'Set back at the platform.'])->assertOk()->json('data');
        self::assertNull($done['measure'], 'Nothing is measured for it.');
        $this->travelTo(CarbonImmutable::parse('2026-07-20 08:00', 'Asia/Kuwait'));
        app(Turns::class)->take((int) $this->ours->id, GuardFollow::NAME, '2026-07-20');
        $after = $this->callAs($this->insider, 'GET', $this->guardAt("/remedies/{$way->id}"))->assertOk()->json('data');
        self::assertContains($after['result']['outcome'] ?? 'unknown', ['unknown'], 'It is not known whether it worked, and that is said.');
        Http::assertNothingSent();
    }

    public function test_days_of_a_feast_are_not_a_fall_and_a_jump_before_it_is_none_either(): void
    {
        $this->watchFrom('2026-06-01 07:00:00');
        // Twice as much before the feast, and nearly nothing on its days.
        $this->everyDay('2026-04-01', '2026-05-31', fn (string $day) => $this->sells($day, match (true) {
            $day >= '2026-05-27' && $day <= '2026-05-30' => 1, $day >= '2026-05-20' && $day < '2026-05-27' => 6, default => 3,
        }));
        $said = $this->ask('store_sales_fell');
        self::assertTrue($said instanceof Unavailable || $said === [], json_encode($said));
        $this->only('commerce');
        $this->look();
        self::assertNotContains('sales_fall', $this->open());
    }

    public function test_a_hundred_events_in_a_minute_are_one_look_and_a_company_or_a_guardian_that_is_off_is_left_alone(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-04-01', '2026-06-14', fn (string $day) => $this->sells($day, 2, $day >= '2026-06-08' ? '3.000' : '10.000', '1.000'));
        $this->only(['commerce', 'treasury']);
        $this->look();
        self::assertContains('sales_fall', $this->open());
        self::assertSame(1, $this->runs('commerce'));

        for ($at = 1; $at <= 100; $at++) {
            app(Changes::class)->tell($this->ours, new Change(Change::SOURCE, CarbonImmutable::now(), 'fabric_events', $at, ['order.placed']));
        }

        $this->look();
        self::assertSame(1, $this->runs('commerce'), 'It rests after a look, whatever happens meanwhile.');
        $this->travelTo(now()->addHours(13));
        $this->look();
        $this->look();
        self::assertSame(2, $this->runs('commerce'));
        self::assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyIncident::query()->where('cause', 'sales_fall')->count()));

        // One that is off does not look, and nobody looks where the center or the center above it is closed.
        $this->unattended($this->ours, static fn () => StrategyGuardian::query()->update(['is_on' => false]));
        $this->travelTo(now()->addDay());
        self::assertNull($this->look());
        $this->turnOn('commerce');
        $this->turnTheEnterprise(false, $this->ours);
        $this->travelTo(now()->addDay());
        $this->look();
        self::assertSame(2, $this->runs('commerce'));
        self::assertNotContains('commerce', array_column($this->callAs($this->insider, 'GET', $this->guardAt())->assertOk()->json('data.guardians'), 'key'));
    }

    public function test_two_companies_with_one_name_and_one_store_name_hear_nothing_of_each_other(): void
    {
        $this->watchFrom();
        $others = $this->sources($this->theirs);
        self::assertSame($this->ours->name, $this->theirs->name);
        $this->everyDay('2026-04-01', '2026-06-14', function (string $day) use ($others): void {
            $this->sells($day, 2, $day >= '2026-06-08' ? '3.000' : '10.000', '1.000');
            $this->sells($day, 2, in: $others['store']);
        });
        $this->only('commerce');
        $this->only('commerce', $this->theirs);
        $this->look();
        $this->look($this->theirs);

        self::assertContains('sales_fall', $this->open());
        self::assertNotContains('sales_fall', $this->open($this->theirs));
        $one = $this->incident('sales_fall');
        $this->callAs($this->stranger, 'GET', $this->guardAt('/incidents/'.$one->id, $this->theirs))->assertNotFound();
        $this->callAs($this->stranger, 'GET', $this->guardAt('/incidents/'.$one->id))->assertStatus(404);
        self::assertSame(0, DB::table('notifications')->where('user_id', $this->stranger->id)->count());
    }

    public function test_a_guardian_is_off_until_somebody_turns_it_on_who_read_what_it_costs_and_stops_with_the_minutes_of_its_day(): void
    {
        $this->watchFrom();
        $this->sells('2026-06-10', 2);
        self::assertNotNull($this->look());
        $told = $this->callAs($this->owner, 'GET', $this->guardAt())->assertOk()->json('data.guardians');
        $connected = array_filter($told, static fn (array $one): bool => $one['is_connected']);
        self::assertEqualsCanonicalizing(Guardians::CONNECTED, array_column($connected, 'key'));
        self::assertSame([false], array_values(array_unique(array_column($connected, 'is_on'))));
        self::assertSame(0, $this->runs('commerce'));

        $one = $this->callAs($this->owner, 'GET', $this->guardAt('/guardians/commerce'))->assertOk()->json('data');
        self::assertSame([8, false, false, false, 10], [$one['costs']['questions'], $one['costs']['is_measured'], $one['costs']['asks_a_model'], $one['costs']['asks_outside'], $one['costs']['minutes_allowed']]);
        self::assertGreaterThan(0, (float) $one['costs']['seconds_a_day']);
        $this->callAs($this->insider, 'PUT', $this->guardAt('/guardians/commerce'), ['is_on' => true, 'because' => 'Try it'])->assertForbidden();
        $this->callAs($this->owner, 'PUT', $this->guardAt('/guardians/commerce'), ['is_on' => true, 'minutes_a_day' => 500, 'because' => 'Try it'])->assertUnprocessable();
        $this->callAs($this->owner, 'PUT', $this->guardAt('/guardians/commerce'), ['is_on' => true, 'minutes_a_day' => 1, 'tasks_a_day' => 0, 'because' => 'Try it'])->assertOk()->assertJsonPath('data.settings.minutes_a_day', 1)->assertJsonPath('data.settings.tasks_a_day', 0);

        $this->travelTo(CarbonImmutable::parse('2026-06-16 07:00', 'Asia/Kuwait'));
        $this->look();
        self::assertSame(1, $this->runs('commerce'));
        self::assertTrue($this->callAs($this->owner, 'GET', $this->guardAt('/guardians/commerce'))->json('data.costs.is_measured'));

        // Its minute is gone: asked again it does not look before tomorrow.
        $this->unattended($this->ours, static fn () => StrategyGuardRun::query()->where('guardian', 'commerce')->update(['worked_ms' => 60_000]));
        $guardian = $this->unattended($this->ours, static fn (): StrategyGuardian => StrategyGuardian::query()->where('guardian', 'commerce')->firstOrFail());
        self::assertFalse($this->unattended($this->ours, static fn (): bool => ADay::hasMinutesLeft($guardian, CarbonImmutable::now('Asia/Kuwait')->startOfDay())));
        $this->unattended($this->ours, static fn () => $guardian->forceFill(['asked_at' => now()])->save());
        $this->look();
        self::assertSame(1, $this->runs('commerce'));
        $this->travelTo(CarbonImmutable::parse('2026-06-17 07:00', 'Asia/Kuwait'));
        $this->look();
        self::assertSame(2, $this->runs('commerce'));
    }

    public function test_a_look_that_is_stopped_in_the_middle_settles_nothing_and_goes_on_where_it_stood(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-04-01', '2026-06-14', fn (string $day) => $this->sells($day, 2, $day >= '2026-06-08' ? '3.000' : '10.000', '1.000'));
        $this->only('commerce');
        $this->look();
        self::assertContains('sales_fall', $this->open());

        // The next look is cut off after its first question.
        $this->travelTo(CarbonImmutable::parse('2026-06-16 07:00', 'Asia/Kuwait'));
        $asked = 0;
        app(InsideOneCompany::class)->run($this->ours, function () use (&$asked): void {
            $who = Knowledge::none($this->ours);
            $guardian = StrategyGuardian::query()->where('guardian', 'commerce')->firstOrFail();
            $run = StrategyGuardRun::query()->create(['legal_entity_id' => $this->ours->id, 'guardian_id' => $guardian->id, 'guardian' => 'commerce', 'slot' => '2026-06-16', 'because' => 'schedule', 'state' => 'running', 'guardian_version' => $guardian->version,
                'days_from' => '2026-05-19', 'days_to' => '2026-06-15', 'ahead_to' => '2026-09-01', 'started_at' => now(), 'heard' => [], 'checks' => [], 'coverage' => [], 'counts' => []]);
            $engine = app(LookEngine::class);
            $engine->begin();
            $engine->look($who, $guardian, $run, CarbonImmutable::parse('2026-06-16', 'Asia/Kuwait'), static function () use (&$asked): bool {
                return $asked++ < 1;
            });
            self::assertSame('partly', $run->state);
            self::assertCount(1, $run->checks);
        });
        self::assertContains('sales_fall', $this->open());
        $this->look();
        self::assertSame('done', $this->lastRun('commerce')->state);
        self::assertCount(8, $this->lastRun('commerce')->checks);
        self::assertSame(2, $this->runs('commerce'));
    }

    public function test_light_work_becomes_one_task_and_no_more_than_the_day_allows(): void
    {
        $this->watchFrom();
        $due = fn (string $key, string $name): array => ['key' => $key, 'kind' => 'milestone', 'number' => $key, 'title' => $name, 'project_key' => 'Lantern', 'state' => 'open', 'made_at' => '2026-04-01T06:00:00Z', 'due_on' => '2026-05-20', 'seen_at' => '2026-06-14T06:00:00Z'];
        $this->takeIn($this->of['project'], 'work_items', [$due('1', 'First opening'), $due('2', 'Second opening'), $due('3', 'Third opening')]);
        $this->only('technology');
        $this->turnOn('technology', as: ['opens_tasks' => true, 'tasks_a_day' => 2]);
        $this->look();

        self::assertSame(['project_off_plan', 'project_off_plan', 'project_off_plan'], $this->open());
        self::assertSame(2, Task::query()->withoutGlobalScopes()->count());
        $this->travelTo(CarbonImmutable::parse('2026-06-16 07:00', 'Asia/Kuwait'));
        $this->look();
        self::assertSame(3, Task::query()->withoutGlobalScopes()->count(), 'The third has its turn the next day, and the first two are not opened again.');
        $this->travelTo(CarbonImmutable::parse('2026-06-17 07:00', 'Asia/Kuwait'));
        $this->look();
        self::assertSame(3, Task::query()->withoutGlobalScopes()->count());
    }

    public function test_what_nobody_took_reaches_somebody_else_once_with_what_may_belong_to_it(): void
    {
        $this->watchFrom();
        // Who administers answers for the whole company, so it is somebody who holds all of its books.
        $chief = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_ADMINISTER, P::ENTERPRISE_VIEW, ...self::EVERYTHING], array_map(static fn ($book): int => $book->id, array_values($this->books))), $this->ours);
        $this->everyDay('2026-04-01', '2026-06-14', fn (string $day) => $this->sells($day, 2, $day >= '2026-06-08' ? '3.000' : '10.000', '1.000'));
        $this->only(['commerce', 'enterprise']);
        $this->turnOn('commerce', as: ['told_to' => [$this->insider->id]]);
        $this->look();
        $of = static fn (int $who): int => DB::table('notifications')->where('user_id', $who)->count();
        self::assertGreaterThan(0, $of($this->insider->id));
        self::assertSame(0, $of($chief->id));

        foreach ([1, 2, 3, 4] as $days) {
            $this->travelTo(CarbonImmutable::parse('2026-06-15 07:00', 'Asia/Kuwait')->addDays($days));
            $this->sells(now('Asia/Kuwait')->subDay()->toDateString(), 2, '3.000', '1.000');
            $this->look();
        }

        self::assertGreaterThan(0, $of($chief->id));
        self::assertNotNull($this->incident('sales_fall')->escalated_at);
        self::assertSame(1, DB::table('strategy_incident_steps')->where('incident_id', $this->incident('sales_fall')->id)->where('step', 'told_somebody_else')->count());
        $begin = $this->callAs($chief, 'GET', $this->guardAt())->assertOk()->json('data.begin_with');
        self::assertNotSame([], $begin);
        self::assertSame(0, WorkTurn::query()->withoutGlobalScopes()->where('state', 'failed')->count());
    }

    private function runs(string $which): int
    {
        return $this->unattended($this->ours, static fn (): int => StrategyGuardRun::query()->where('guardian', $which)->count());
    }
}

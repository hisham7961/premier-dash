<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Operations;

use App\Domain\Enterprise\Operations\Look;
use App\Jobs\Enterprise\LookAtAProcess;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Support\WorkThatRuns;
use Tests\TestCase;

/** A log too long for a page is read in the background once, its answer is kept, and what is old says of when it is. */
final class ALongLogIsReadInTheBackgroundTest extends TestCase
{
    use RefreshDatabase;
    use WorkThatRuns;

    private ConnectSource $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-16 09:00:00');
        $this->openTheEnterprise(self::SEES_WORK);
        $this->shop = $this->giveSource($this->accountOf($this->ownBooks), $this->ownBooks);
        Queue::fake([LookAtAProcess::class]);
    }

    public function test_it_is_asked_for_once_read_once_and_then_kept(): void
    {
        $this->longLog(1_500);

        self::assertSame(Look::WAITING, $this->lookedAt($this->ownBooks, 'told:line')->state);
        self::assertSame(Look::WAITING, $this->lookedAt($this->ownBooks, 'told:line')->state);
        Queue::assertPushedTimes(LookAtAProcess::class, 1);
        $told = $this->look('today', $this->ownBooks);
        self::assertSame(['line', '-'], array_values(self::rows($told, 'processes', 'process', 'cases'))[0]);
        self::assertStringContainsString('is being read', json_encode($told['gaps']));

        $this->work();
        $look = $this->lookedAt($this->ownBooks, 'told:line');
        self::assertSame([Look::READY, 1_500, 86_400], [$look->state, $look->mined->cases(), $look->mined->told['time']['median']]);
        self::assertSame(['line', '1500'], array_values(self::rows($this->look('today', $this->ownBooks), 'processes', 'process', 'cases'))[0]);
        Queue::assertPushedTimes(LookAtAProcess::class, 1);

        // It is not read a second time while nothing moved.
        $reads = 0;
        DB::listen(static function ($query) use (&$reads): void {
            $reads += str_contains($query->sql, 'cursor') ? 1 : 0;
        });
        $this->lookedAt($this->ownBooks, 'told:line');
        self::assertSame(0, $reads);
    }

    public function test_once_something_came_in_the_last_answer_stands_with_its_day_while_it_is_read_again(): void
    {
        $this->longLog(1_500);
        $this->lookedAt($this->ownBooks, 'told:line');
        $this->work();
        $this->travelTo('2026-05-16 10:05:00');
        $this->logged($this->shop, 'line', ['new' => [['in', '2026-05-14T08:00'], ['out', '2026-05-14T09:00', ['is_end' => true]]]]);

        $look = $this->lookedAt($this->ownBooks, 'told:line');
        self::assertSame([Look::OLD, 1_500, '2026-05-16'], [$look->state, $look->mined->cases(), $look->toldAt->toDateString()]);
        self::assertStringContainsString('is shown as of 16 May 2026', json_encode($this->look('today', $this->ownBooks)['gaps']));
        $this->work();
        self::assertSame(1_501, $this->lookedAt($this->ownBooks, 'told:line')->mined->cases());
    }

    public function test_one_that_broke_says_so_and_is_tried_again_later(): void
    {
        $this->longLog(1_500);
        $this->lookedAt($this->ownBooks, 'told:line');
        (new LookAtAProcess((int) $this->ownBooks->id, 'told:line', '2026-05-01', '2026-05-15'))->failed(new RuntimeException('It ran out.'));

        self::assertSame(Look::FAILED, $this->lookedAt($this->ownBooks, 'told:line')->state);
        $this->travelTo('2026-05-16 09:40:00');
        // A worker that begins the work gives its place in the queue back; none ran here.
        Cache::flush();
        self::assertSame(Look::WAITING, $this->lookedAt($this->ownBooks, 'told:line')->state);
        Queue::assertPushedTimes(LookAtAProcess::class, 2);
    }

    /** Written by three systems, out of order, one of them by another clock, some of it twice. The moments are one order. */
    public function test_steps_in_two_zones_doubled_and_out_of_order_are_one_way(): void
    {
        $this->logged($this->shop, 'visit', [
            'v1' => [['left', '2026-05-04T12:00:00+03:00', ['is_end' => true, 'zone' => 'Asia/Kuwait']], ['came', '2026-05-04T08:00:00+00:00', ['zone' => 'UTC']], ['came', '2026-05-04T11:00:00+03:00', ['zone' => 'Asia/Kuwait']], ['served', '2026-05-04T08:30:00+00:00', ['zone' => 'UTC']]],
        ]);
        $look = $this->lookedAt($this->ownBooks, 'told:visit');

        self::assertSame(['came served left' => 1], self::ways($look));
        self::assertSame([1, 1, ['Asia/Kuwait', 'UTC']], [$look->mined->told['events']['doubled'], $look->mined->told['events']['reordered'] > 0 ? 1 : 0, $look->mined->told['zones']]);
        self::assertStringContainsString('more than one time zone', json_encode($this->look('process', $this->ownBooks, ['process' => 'told:visit'])['gaps']));
    }

    /** One case is what it took, and never what is usual. */
    public function test_a_process_with_one_case_has_no_usual_time(): void
    {
        $this->logged($this->shop, 'visit', ['v0' => [['came', '2026-04-01T08:00'], ['left', '2026-04-01T09:00', ['is_end' => true]]], 'v1' => [['came', '2026-05-04T08:00'], ['left', '2026-05-04T10:00', ['is_end' => true]]]]);
        $usual = $this->lookedAt($this->ownBooks, 'told:visit')->mined->usual();

        self::assertTrue($usual->isEstimated());
        self::assertStringContainsString('Number of cases: 1', (string) $usual->basis);
        self::assertSame([], self::sentences($this->look('today', $this->ownBooks), 'look_at'));
    }

    private function work(): void
    {
        $this->app->forgetScopedInstances();
        $this->app->call([new LookAtAProcess((int) $this->ownBooks->id, 'told:line', '2026-05-01', '2026-05-15'), 'handle']);
        $this->app->forgetScopedInstances();
    }

    /** Three steps a case, put in as many rows at once: taking them in one by one is what another test does. */
    private function longLog(int $cases): void
    {
        $this->logged($this->shop, 'line', ['first' => [['in', '2026-04-01T08:00'], ['out', '2026-04-01T09:00', ['is_end' => true]]]]);
        $one = (array) DB::table('fabric_case_events')->where('process', 'line')->first();
        DB::statement("insert into fabric_case_events (legal_entity_id, connect_source_id, key, revision, fabric_record_id, seen_at, taken_at, on_day, process, case_key, activity, at, is_end)
            select ?, ?, 'x' || c || '-' || s, 1, ?, now(), now(), date '2026-05-04' + (s / 2), 'line', 'c' || c, (array['in', 'made', 'out'])[s], timestamptz '2026-05-04 08:00+00' + (s - 1) * interval '12 hours', s = 3
            from generate_series(1, ?) c cross join generate_series(1, 3) s", [$one['legal_entity_id'], $one['connect_source_id'], $one['fabric_record_id'], $cases]);
    }
}

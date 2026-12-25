<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\Checked;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\Results;
use App\Domain\Workforce\Work\RunCarrier;
use App\Domain\Workforce\Work\RunTurns;
use App\Jobs\Workforce\CarryARun;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;
use Throwable;

/** What was made for work that was called off counts for nothing, and what rests on something is of that thing as it is now. */
final class WhatIsCalledOffOrReplacedTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::WORKFORCE_STOP, P::WORKFORCE_ASSIGN]);
        $this->checksSay(true);
        $this->reviewsAreKept();
        Queue::fake([CarryARun::class]);
    }

    #[Test]
    public function what_passed_before_its_worker_was_lost_is_kept_back_when_the_work_is_called_off(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->oursOffice);
        $this->aWorkerIsLostWhen('workforce_runs', "NEW.state = 'ended'");
        self::assertSame([Stage::Running, 'passed'], [$this->stageOf($order), $this->results($order)->sole()->state]);

        $this->travel(10)->minutes();
        $this->cancel($order);
        self::assertSame([Stage::Cancelled, 'kept_back', 'came_too_late'], [$this->stageOf($order), $this->results($order)->sole()->state, $this->results($order)->sole()->why]);
        $this->actingAs($this->insider)->getJson("/api/v1/workforce/offices/{$this->oursOffice->id}/results")->assertOk()->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function a_worker_whose_time_ran_out_during_a_check_passes_nothing(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->oursOffice);
        $this->checksSay(function () use ($order): Checked {
            $this->travel(10)->minutes();
            $this->cancel($order);

            return new Checked(true, [], 'none');
        });
        $this->work();
        self::assertSame([Stage::Cancelled, 'kept_back'], [$this->stageOf($order), $this->results($order)->sole()->state]);
    }

    #[Test]
    public function a_yes_after_the_work_was_called_off_makes_no_result_of_it(): void
    {
        $this->skillsDo(['sales' => self::found()], ['sales' => ['review' => 'person']]);
        $order = $this->queued($this->oursOffice);
        $this->work();
        self::assertSame(Stage::InReview, $this->stageOf($order));
        $this->cancel($order);
        $made = $this->results($order)->sole();
        self::assertSame(['nobody_waits_for_a_review'], $this->pastTheDoors(fn (): array => app(Results::class)->settle((int) $made->id, 'passed', ActingFor::person($this->owner, $this->oursOffice))));
        self::assertSame([Stage::Cancelled, 'kept_back'], [$this->stageOf($order), $this->results($order)->sole()->state]);
    }

    /** @return iterable<string, array{0: string, 1: int}> where the worker is lost, and which run puts it together in the end */
    public static function losses(): iterable
    {
        yield 'before it was put together' => ["NEW.kind = 'result' and NEW.state = 'running'", 1];
        yield 'before what was put together was checked' => ["NEW.kind = 'check' and NEW.state = 'running'", 2];
    }

    #[Test]
    #[DataProvider('losses')]
    public function joined_work_holds_what_the_work_before_it_says_now(string $lostWhen, int $byRun): void
    {
        $skills = $this->skillsDo(['sales' => self::found('100.000')], ['sales' => ['input' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer']]]]]);
        $one = $this->queued($this->oursOffice, input: ['skill' => ['limit' => 5]]);
        $this->work();
        $joins = $this->employ($this->oursOffice, ['skills' => []], ['template_key' => Methods::all()['join_results']->roles[0], 'template_version' => 1]);
        $two = $this->order($this->oursOffice, $joins, ['stage' => 'queued', 'input' => ['method' => 'join_results'], 'expects' => ['result' => 'Both']]);
        $this->pastTheDoors(fn () => $two->waitsFor()->attach($one->id, ['kind' => 'result', 'office_id' => $this->oursOffice->id]));
        $this->aWorkerIsLostWhen('workforce_run_steps', $lostWhen);

        $skills->do['sales'] = static fn (): SkillResult => self::found('90.000');
        $me = ActingFor::person($this->insider, $this->oursOffice);
        $this->pastTheDoors(function () use ($one, $me): void {
            self::assertSame([[], [], []], [$this->boardOf()->reopen($one->refresh(), $me, 'Wrong'), $this->boardOf()->redirect($one->refresh(), $me, ['input' => ['skill' => ['limit' => 3]]], 'Wrong'), $this->boardOf()->goOn($one->refresh(), $me)]);
        });
        $this->work();

        foreach ([1, 2] as $_) {
            $this->travel(10)->minutes();
            $this->work();
        }

        self::assertSame([Stage::Completed, $byRun, 1], [$this->stageOf($two), $this->lastRun($two)->number, $two->attempts], (string) $two->stage_reason);
        self::assertSame('90.000', $this->results($two)->last()->result()->figures[0]['figure']->value);
        self::assertSame($byRun === 1 ? ['passed'] : ['kept_back', 'passed'], $this->results($two)->pluck('state')->all());
    }

    private function cancel(WorkforceOrder $order): void
    {
        $this->pastTheDoors(fn () => self::assertSame([], $this->boardOf()->cancel(WorkforceOrder::query()->findOrFail($order->id), ActingFor::person($this->insider, $this->oursOffice), 'Not wanted')));
    }

    /** The database ends the worker at that write, as a machine that is switched off would. */
    private function aWorkerIsLostWhen(string $table, string $when): void
    {
        $this->artisan('premier:workforce-turns');
        DB::statement("CREATE OR REPLACE FUNCTION a_worker_is_lost() RETURNS trigger AS \$\$ BEGIN IF {$when} THEN RAISE EXCEPTION 'the worker is lost'; END IF; RETURN NEW; END \$\$ LANGUAGE plpgsql");
        DB::statement("CREATE TRIGGER a_worker_is_lost BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION a_worker_is_lost()");
        $mine = app(RunTurns::class)->claim();

        try {
            app(RunCarrier::class)->carry($mine['run'], $mine['lease']);
            throw new RuntimeException('The worker was not lost.');
        } catch (Throwable $lost) {
            self::assertStringContainsString('the worker is lost', $lost->getMessage());
        }

        DB::statement("DROP TRIGGER a_worker_is_lost ON {$table}");
        self::assertSame(WorkforceRun::RUNNING, $this->pastTheDoors(static fn (): string => WorkforceRun::query()->findOrFail($mine['run'])->state));
    }

    private function work(): void
    {
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
    }
}

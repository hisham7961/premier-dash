<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Recovery;

use App\Domain\Workforce\Offices\OfficeDesk;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Work\RoomOnTheMachine;
use App\Domain\Workforce\Work\RunTurns;
use App\Jobs\Workforce\CarryARun;
use App\Jobs\Workforce\TakeUpAgain;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\SerializableClosure\SerializableClosure;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RhythmOfAnOffice;
use Tests\TestCase;

/** Whatever begins a run comes through the one gate, and there everybody has a turn. */
final class OneAdmissionTest extends TestCase
{
    use RefreshDatabase;
    use RhythmOfAnOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheRhythm();
    }

    #[Test]
    public function an_office_that_asks_for_a_hundred_keeps_none_of_nine_others_from_a_turn(): void
    {
        $offices = [$this->twoBooksOffice, $this->ownBooksOffice, $this->plannedOffice, $this->theirsOffice, $this->groupOffice];
        foreach (range(1, 4) as $i) {
            $company = $this->legalEntity(null, ['name' => 'Invented '.$i, 'name_ar' => 'مبتكرة '.$i, 'kind' => 'planned', 'status' => 'draft']);
            $offices[] = $this->putOffice(app(OfficeDesk::class)->forCompany($company, $this->owner), WorkforceOffice::ON);
        }
        foreach (range(1, 100) as $i) {
            $this->order($this->oursOffice, $this->analyst, ['stage' => 'queued', 'skill_key' => 'sales', 'expects' => ['result' => 'What was earned'], 'priority' => 'urgent']);
        }
        $others = array_map(fn (WorkforceOffice $one): WorkforceOrder => $this->queued($one, order: ['on_behalf_of' => $this->owner->id]), $offices);
        self::assertCount(9, $others);

        // Each time a worker comes the queue is as long as before. What is critical comes first, though never
        // twice in a row: after eighteen turns every other office had its one.
        $this->artisan('premier:workforce-turns');
        foreach (range(1, 18) as $turn) {
            $this->aWorkerComes();
            $this->travel(1)->seconds();
        }
        self::assertSame([Stage::Completed], collect($others)->map(fn (WorkforceOrder $one): Stage => $this->stageOf($one))->unique()->values()->all());
        self::assertSame(9, $this->pastTheDoors(static fn (): int => WorkforceOrder::query()->whateverItNeeds()->where('stage', 'completed')->where('priority', 'urgent')->count()));
    }

    #[Test]
    public function critical_work_comes_first_then_what_is_due_and_then_priority(): void
    {
        $as = fn (string $priority, ?int $hours = null): int => $this->queued($this->oursOffice, order: ['priority' => $priority] + ($hours === null ? [] : ['due_on' => now()->addHours($hours)->toDateString(), 'due_zone' => 'Asia/Kuwait', 'due_at' => now()->addHours($hours)]))->id;
        [$low, $high, $due, $far, $urgent] = [$as('low'), $as('high'), $as('normal', 5), $as('normal', 200), $as('urgent')];
        $this->artisan('premier:workforce-turns');
        $came = [];
        for ($i = 0; $i < 5; $i++) {
            $run = app(RunTurns::class)->claim()['run'];
            $came[] = $this->pastTheDoors(static fn () => WorkforceRun::query()->find($run)->order_id);
            DB::table('workforce_runs')->where('id', $run)->update(['state' => 'ended', 'outcome' => 'stopped', 'why' => 'invented', 'ended_at' => now(), 'lease' => null, 'lease_until' => null]);
        }
        self::assertSame([$urgent, $due, $high, $far, $low], $came);
    }

    #[Test]
    public function while_the_books_are_read_one_place_is_left_and_no_more(): void
    {
        self::assertSame(3, app(RoomOnTheMachine::class)->places());
        config(['premier.workforce.runs.gives_way_to' => ['sync' => 2]]);
        foreach (range(1, 3) as $i) {
            Queue::fake()->pushOn('sync', new CallQueuedClosure(new SerializableClosure(static fn () => null)));
        }
        $queue = Queue::fake();
        foreach (range(1, 3) as $i) {
            Queue::push(new TakeUpAgain(1), queue: 'sync');
        }
        self::assertSame(3, $queue->size('sync'));
        self::assertSame([1, 'sync'], [app(RoomOnTheMachine::class)->places(), app(RoomOnTheMachine::class)->isBusy()]);
        foreach ([$this->oursOffice, $this->twoBooksOffice] as $office) {
            $this->queued($office);
        }
        $this->artisan('premier:workforce-turns');
        self::assertSame([true, false], [app(RunTurns::class)->claim() !== null, app(RunTurns::class)->claim() !== null]);
    }

    #[Test]
    public function an_office_that_goes_on_begins_at_once(): void
    {
        $order = $this->queued($this->oursOffice);
        $this->artisan('premier:workforce-turns');
        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        $this->aWorkerComes();
        self::assertSame(Stage::Queued, $this->stageOf($order));

        Queue::fake([TakeUpAgain::class, CarryARun::class]);
        $this->putOffice($this->oursOffice, WorkforceOffice::ON);
        Queue::assertPushed(TakeUpAgain::class, fn (TakeUpAgain $job): bool => $job->office === $this->oursOffice->id && $job->queue === 'workforce');
        $this->pastTheDoors(static fn () => WorkforceRun::query()->where('order_id', $order->id)->update(['not_before' => now()->addMinutes(5)->utc(), 'why' => 'the_office_rests']));
        $this->app->call([new TakeUpAgain($this->oursOffice->id), 'handle']);
        $this->aWorkerComes();
        self::assertSame(Stage::Completed, $this->stageOf($order));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\LeaseIsGone;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\Questions;
use App\Domain\Workforce\Work\ResultOfASkill;
use App\Domain\Workforce\Work\Results;
use App\Domain\Workforce\Work\RunBook;
use App\Domain\Workforce\Work\RunTurns;
use App\Jobs\Workforce\CarryOutWork;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** Which result counts, who may say so, and that a result is what the engine gave. */
final class ResultsCountTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices();
        $this->checksSay(true);
        $this->reviewsAreKept();
        Queue::fake([CarryOutWork::class]);
    }

    #[Test]
    public function a_review_completes_it_sends_it_back_or_refuses_it(): void
    {
        $this->skillsDo(['sales' => self::found()], ['sales' => ['review' => 'person']]);
        $by = ActingFor::person($this->insider, $this->oursOffice);
        $settle = fn (WorkforceOrder $order, string $verdict, ?string $note = null, ?ActingFor $who = null): array => $this->pastTheDoors(fn (): array => app(Results::class)->settle((int) $this->results($order)->last()->id, $verdict, $who ?? $by, $note));

        $order = $this->looked();
        self::assertNull($this->passed($order));
        self::assertSame(['say_why'], $settle($order, 'sent_back'));
        self::assertSame(['ones_own_work'], $settle($order, 'passed', null, $this->pastTheDoors(fn (): ActingFor => ActingFor::employee($order->deployment, $this->insider, $this->oursOffice, [], $order))));
        self::assertSame([], $settle($order, 'sent_back', 'The period is another'));
        self::assertSame([Stage::Queued, 'sent_back_by_a_review'], [$this->stageOf($order), $order->stage_reason]);
        $this->work();
        self::assertSame(2, $this->skillsHere->times('sales'), 'What was sent back is not put together out of the same.');
        self::assertSame([], $settle($order, 'passed'));
        self::assertSame(Stage::Completed, $this->stageOf($order));
        self::assertSame((int) $this->results($order)->last()->id, $this->passed($order));
        self::assertSame(['nobody_waits_for_a_review'], $settle($order, 'passed'));

        $order = $this->looked();
        self::assertSame([], $settle($order, 'refused', 'It answers something else'));
        self::assertSame([Stage::Failed, 'refused_by_a_review'], [$this->stageOf($order), $order->stage_reason]);
        self::assertNull($this->passed($order));
    }

    #[Test]
    public function a_result_of_a_former_aim_counts_for_nothing(): void
    {
        $this->skillsDo(['sales' => self::found()], ['sales' => ['review' => 'person']]);
        $order = $this->looked();
        $by = ActingFor::person($this->insider, $this->oursOffice);
        $this->pastTheDoors(fn () => $this->boardOf()->redirect($order->refresh(), $by, ['purpose' => 'For the whole year'], 'The year is meant'));
        self::assertSame(['the_aim_is_another_by_now'], $this->pastTheDoors(fn (): array => app(Results::class)->settle((int) $this->results($order)->last()->id, 'passed', $by)));
        self::assertNull($this->passed($order));
    }

    #[Test]
    public function it_holds_exactly_what_the_engine_gave_and_is_never_rewritten(): void
    {
        $gave = new SkillResult(SkillResult::DONE, figures: [new Figure('margin', ['en' => 'Margin', 'ar' => 'الهامش'], '0.123456789', 'percent'), new Figure('cash', ['en' => 'Cash', 'ar' => 'النقد'], null, unknown: 'books_are_not_here')],
            tables: [['key' => 'lines', 'title' => ['en' => 'Lines', 'ar' => 'السطور'], 'columns' => [['key' => 'name', 'label' => ['en' => 'Name', 'ar' => 'الاسم'], 'kind' => 'text']], 'rows' => [['name' => 'Rosalie']]]],
            findings: [['key' => 'thin', 'words' => ['en' => 'It is thin.', 'ar' => 'الهامش ضئيل.'], 'severity' => 'high', 'rests_on' => []]], coverage: ['covered' => 3, 'of' => 5, 'what' => 'products'], unknown: ['cost_not_known']);
        $this->skillsDo(['sales' => $gave]);
        $order = $this->queued($this->oursOffice);
        $this->work();
        $made = $this->results($order)->sole();
        $result = $made->result();
        self::assertEquals($gave->figures, array_column($result->figures, 'figure'));
        self::assertSame([3, 5], [$result->coverage[0]['covered'], $result->coverage[0]['of']]);
        self::assertSame(['Rosalie'], array_column($result->tables[0]['rows'], 'name'));
        self::assertSame('It is thin.', $result->answer[0]['en']);
        self::assertStringContainsString('0.123456789%', $result->answer[1]['en']);
        self::assertEquals($gave, ResultOfASkill::read(json_decode((string) json_encode(ResultOfASkill::written($gave)), true)));

        $this->expectException(QueryException::class);
        $this->pastTheDoors(static fn () => DB::table('workforce_deliverables')->where('id', $made->id)->update(['content' => '{}']));
    }

    #[Test]
    public function a_worker_that_comes_back_after_its_lease_writes_nothing(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->oursOffice);
        $this->artisan('premier:workforce-turns');
        $first = app(RunTurns::class)->claim();
        $held = $this->pastTheDoors(static fn (): WorkforceRun => WorkforceRun::query()->findOrFail($first['run']));
        $this->travel(4)->minutes();
        $this->aWorkerComes();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);

        $this->expectException(LeaseIsGone::class);
        $this->pastTheDoors(static fn () => app(RunBook::class)->write($held, static fn (WorkforceRun $run): bool => $run->fill(['state' => 'ended', 'outcome' => 'failed', 'why' => 'late'])->save()));
    }

    #[Test]
    public function a_run_that_is_cut_off_again_and_again_ends_as_failed(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->oursOffice);
        $this->artisan('premier:workforce-turns');

        for ($i = 0; $i < 4; $i++) {
            self::assertNotNull(app(RunTurns::class)->claim());
            $this->travel(4)->minutes();
        }

        $this->aWorkerComes();
        self::assertSame([Stage::Failed, 'the_worker_stopped_too_often'], [$this->stageOf($order), $order->stage_reason]);
        self::assertSame(0, $this->skillsHere->times('sales'));
    }

    #[Test]
    public function no_model_is_asked_unless_the_order_the_terms_and_the_person_let_it(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $plain = $this->queued($this->oursOffice);
        $this->work();
        self::assertNull($this->lastRun($plain)->steps->firstWhere('kind', 'words'));

        foreach ([['terms_name_no_model', []], ['may_not_ask_a_model', ['model' => ['policy' => 'balanced', 'allowed' => []]]]] as [$why, $terms]) {
            $order = $this->queued($this->oursOffice, terms: $terms, order: ['expects' => ['result' => 'What was earned', 'words' => true]]);
            $this->work();
            $step = $this->lastRun($order)->steps->firstWhere('kind', 'words');
            self::assertSame(['skipped', $why, Stage::Completed], [$step->state, $step->why, $this->stageOf($order)]);
            self::assertNull($this->results($order)->sole()->result()->words);
        }
    }

    #[Test]
    public function the_kind_of_work_is_meant_by_its_words_in_both_languages_and_two_alike_are_a_question(): void
    {
        $methods = app(Methods::class);

        foreach (Methods::all() as $method) {
            self::assertNotSame([], $method->roles, $method->key);
            self::assertSame($method->steps === [] ? [] : ['en', 'ar'], $method->steps === [] ? [] : array_keys(array_filter($method->names)), $method->key);
        }

        $this->skillsDo(['receivables_review' => self::found(), 'cash_forecast' => self::found()]);
        $order = new WorkforceOrder(['purpose' => '-', 'input' => []]);
        $skills = array_values(array_unique(array_merge(...array_map(static fn ($one): array => $one->needs(), array_values(Methods::all())))));
        $of = static fn (string $title): ?string => $methods->meant($order, $skills, null, $title)?->key;
        $cash = $of('Cash forecast');
        self::assertNotNull($cash);
        self::assertSame($cash, $of('أعد توقع التدفق النقدي'));
        self::assertNull($of('Something else entirely'));

        $field = Questions::whichWork(array_values(Methods::all()));
        [$said] = Questions::form([$field], ['method' => Methods::all()[$cash]->names['ar']]);
        self::assertSame(['method' => $cash], $said);
        self::assertSame([[], ['day']], Questions::form([['name' => 'day', 'type' => 'day', 'choices' => null]], ['day' => '2027-02-30']));
        self::assertSame([['go' => false], []], Questions::form([['name' => 'go', 'type' => 'yes_or_no', 'choices' => null]], ['go' => false]));
    }

    #[Test]
    public function a_fault_of_what_was_made_by_hand_of_another_engine_moves_the_work_the_same_way(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->oursOffice);
        $by = $this->pastTheDoors(fn (): ActingFor => ActingFor::employee($order->deployment, $order->behalf, $this->oursOffice, [], $order));
        [$none, $why] = $this->pastTheDoors(static fn (): array => app(Deliverables::class)->make($order, [SkillResult::without(SkillResult::REFUSED, 'not_permitted')]));
        self::assertSame([null, ['nothing_came_out']], [$none, $why]);
        [$number, $problems] = $this->pastTheDoors(static fn (): array => app(Deliverables::class)->make($order, [self::found(), self::found('90.000')]));
        self::assertSame([], $problems);
        self::assertSame(WorkforceDeliverable::MADE, $this->results($order)->sole()->state);
        $this->pastTheDoors(fn () => $this->boardOf()->move($order, Stage::Running, $by));
        self::assertSame([], $this->pastTheDoors(static fn (): array => app(Results::class)->handOver($order, $number, $by)));
        self::assertSame([Stage::Completed, $number], [$this->stageOf($order), $this->passed($order)]);
    }

    private function looked(): WorkforceOrder
    {
        $order = $this->queued($this->oursOffice);
        $this->work();
        self::assertSame(Stage::InReview, $this->stageOf($order), (string) $order->stage_reason);

        return $order;
    }

    private function work(): void
    {
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
    }

    private function passed(WorkforceOrder $order): ?int
    {
        return app(Deliverables::class)->passed($this->pastTheDoors(static fn (): WorkforceOrder => $order->refresh()));
    }
}

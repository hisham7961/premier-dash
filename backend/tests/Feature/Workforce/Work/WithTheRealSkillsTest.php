<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Work\Fields;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\PutsTogether;
use App\Jobs\Workforce\CarryARun;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SkillWorld;
use Tests\TestCase;

/** Work carried out over a month of books with the skills as they are, and nothing invented but the books. */
final class WithTheRealSkillsTest extends TestCase
{
    use RefreshDatabase;
    use SkillWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheSkills();
        $this->checksSay(true);
        $this->reviewsAreKept();
        Http::fake();
        Queue::fake([CarryARun::class]);
        $this->aMonthOfBooks();
    }

    #[Test]
    public function an_answer_begins_with_what_was_found_and_how_it_was_worked_out_stands_under_the_findings(): void
    {
        $offices = [[$this->oursOffice, 'Net invoiced sales: 1,000.50 KWD, as of 31 May 2026, and 0 KWD the period before.'], [$this->twoBooksOffice, 'Net invoiced sales, Second Company: 100 AED, as of 31 May 2026, and 0 AED the period before.']];

        foreach ($offices as [$office, $first]) {
            $order = $this->given($office, 'finance_picture');
            $this->work();
            $made = $this->results($order)->sole()->result();
            self::assertSame($first, $made->answer[0]['en']);
            $asides = array_filter($made->findings, static fn (array $one): bool => $one['is_an_aside'] ?? false);
            self::assertNotSame([], $asides, 'Nothing of it is left out.');
            self::assertSame([], array_intersect(array_column(array_column($asides, 'words'), 'en'), array_column($made->answer, 'en')));
        }

        $this->given($this->oursOffice, 'finance_picture');
        $this->work();
        $this->actingAs($this->insider, 'sanctum')->getJson('/api/v1/workforce/offices/'.$this->oursOffice->id.'/results')->assertOk()->assertJsonCount(2, 'data');
    }

    #[Test]
    public function what_takes_a_list_of_things_with_parts_is_asked_part_by_part_and_put_together(): void
    {
        $order = $this->given($this->oursOffice, 'what_would_happen');
        $this->work();
        self::assertSame([Stage::NeedsAnswer, 'say_first'], [$this->stageOf($order), $order->refresh()->stage_reason]);

        $at = '/api/v1/workforce/offices/'.$this->oursOffice->id.'/orders/'.$order->id;
        $asked = $this->actingAs($this->insider, 'sanctum')->getJson($at.'/runs')->assertOk()->json('meta.asks.fields');
        self::assertSame([['assumptions__lever', 'choice'], ['assumptions__change_percent', 'text']], array_map(static fn (array $one): array => [$one['name'], $one['type']], $asked));
        self::assertSame(['selling_price', 'Selling price', 'سعر البيع'], [$asked[0]['choices'][0]['value'], $asked[0]['choices'][0]['label']['en'], $asked[0]['choices'][0]['label']['ar']]);

        $this->postJson($at.'/details', ['seen' => $order->refresh()->lock_version, 'answers' => ['assumptions__lever' => 'magic', 'assumptions__change_percent' => '3']])->assertUnprocessable()->assertJsonPath('fields', ['assumptions__lever']);
        $this->postJson($at.'/details', ['seen' => $order->refresh()->lock_version, 'answers' => ['assumptions__lever' => 'selling_price', 'assumptions__change_percent' => '3']])->assertOk();
        $this->travel(1)->minutes();
        $this->work();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->refresh()->stage_reason);
        $this->assertBeginsWithAFigure($order);
        self::assertSame([['lever' => 'selling_price', 'change_percent' => '3']], $this->lastRun($order)->steps->firstWhere('kind', 'skill')->input['assumptions']);
    }

    #[Test]
    public function whatever_is_asked_and_can_be_chosen_has_a_name_in_both_languages(): void
    {
        $seen = 0;

        foreach (app(Methods::class)->all() as $method) {
            foreach (app(Fields::class)->of($method, $this->oursOffice) as $field) {
                foreach ([['value' => $field['name'], 'label' => $field['label']], ...$field['choices'] ?? []] as $one) {
                    // How a file is written is called the same everywhere.
                    if (in_array($one['value'], ['xlsx', 'csv'], true)) {
                        continue;
                    }

                    $seen++;
                    self::assertMatchesRegularExpression('/\p{Arabic}/u', $one['label']['ar'], "{$field['name']}: {$one['value']}");
                    self::assertNotSame((string) $one['value'], $one['label']['en'], $field['name']);
                }
            }
        }

        self::assertGreaterThan(100, $seen);
        $report = collect(app(Fields::class)->of(app(Methods::class)->get('report_as_a_file'), $this->oursOffice))->keyBy('name');
        self::assertSame(['choice', 'day', 'To which day'], [$report['report']['type'], $report['to']['type'], $report['to']['label']['en']]);
    }

    #[Test]
    public function what_a_forecast_of_cash_does_not_know_stands_under_its_figures(): void
    {
        $order = $this->given($this->oursOffice, 'cash_outlook');
        $this->work();
        $this->assertBeginsWithAFigure($order);
        $made = $this->results($order)->sole()->result();
        $twice = PutsTogether::of($made->asked, [], others: array_map(static fn (int $n): array => ['id' => $n, 'order' => $n, 'title' => null, 'as_of' => null, 'result' => $made], [1, 2]), whole: true);
        self::assertSame(array_column($made->findings, 'key'), array_column($twice->findings, 'key'), 'Two that mind the same say it once.');
    }

    #[Test]
    public function what_names_itself_in_two_languages_is_a_source_in_both(): void
    {
        $order = $this->given($this->oursOffice, 'cash_outlook');
        $this->work();
        $history = new Known('company', 'It was allowed', ['kind' => 'history', 'id' => '1:a', 'title' => 'A decision'], 'owner_stated', about: 'A decision', aboutAr: 'قرار', textAr: 'سُمح به');
        $kept = new Known('company', 'Said once', ['kind' => 'plan', 'id' => 4, 'title' => 'Growth plan'], 'owner_stated', about: 'Growth', aboutAr: 'النمو');
        $wish = new Known('person', 'Every morning before nine', ['kind' => 'person', 'id' => 1, 'title' => null], 'owner_stated', kind: 'preference');
        $result = PutsTogether::of($this->results($order)->sole()->result()->asked, [], [$history, $kept, $wish]);

        self::assertSame([['A decision', 'قرار'], ['Growth plan', null], [null, null]], array_map(static fn (array $one): array => [$one['title'], $one['title_ar'] ?? null], $result->sources));
        // How its person likes work to be done is nothing the result rests on.
        self::assertSame([['en' => 'It was allowed', 'ar' => 'سُمح به'], ['en' => 'Said once', 'ar' => 'Said once']], array_column($result->assumptions, 'words'));
    }

    #[Test]
    public function a_figure_read_with_the_days_before_says_at_once_what_it_was_then(): void
    {
        $this->actingAs($this->insider, 'sanctum')->postJson('/api/v1/workforce/mine/preferences', ['kind' => 'working_rule', 'text' => 'Every morning before nine', 'office_id' => null])->assertCreated();
        $order = $this->given($this->oursOffice, 'sales_review');
        $this->work();
        $made = $this->results($order)->sole()->result();
        self::assertNotNull(array_find($made->figures, static fn (array $one): bool => $one['figure']->key === 'revenue.before' && $one['figure']->value !== null));
        self::assertMatchesRegularExpression('/^Revenue \\(orders\\): [\\d,.]+ KWD, as of [^,]+, and [\\d,.]+ KWD the period before\\.$/', $made->answer[0]['en']);
        self::assertStringContainsString('في الفترة السابقة', $made->answer[0]['ar']);
        self::assertContains('Every morning before nine', array_column($this->lastRun($order)->steps->firstWhere('kind', 'recall')->result['known'], 'text'));
        self::assertNotContains('Every morning before nine', array_column(array_column($made->assumptions, 'words'), 'en'));
    }

    private function assertBeginsWithAFigure(WorkforceOrder $order): void
    {
        $made = $this->results($order)->sole()->result();
        $figure = array_find($made->figures, static fn (array $one): bool => $one['figure']->value !== null)['figure'];
        self::assertStringContainsString($figure->label['en'], $made->answer[0]['en']);
        self::assertNotSame([], array_filter($made->findings, static fn (array $one): bool => $one['is_an_aside'] ?? false), 'Nothing of it is left out.');
    }

    #[Test]
    public function what_was_read_with_a_right_that_is_gone_is_not_given_out_again(): void
    {
        $order = $this->given($this->oursOffice, 'finance_picture');
        $this->work();
        self::assertSame(Stage::Completed, $this->stageOf($order));
        $again = function () use ($order): array {
            $this->pastTheDoors(function () use ($order): void {
                $me = ActingFor::person($this->owner, $this->oursOffice);
                self::assertSame([[], []], [$this->boardOf()->reopen($order->refresh(), $me, 'Once more'), $this->boardOf()->goOn($order->refresh(), $me)]);
            });
            $this->travel(1)->minutes();
            $this->work();

            return [$this->stageOf($order), $order->stage_reason, $this->lastRun($order)->steps->firstWhere('kind', 'skill')->state, $this->results($order)->count()];
        };

        self::assertSame([Stage::Completed, null, 'kept', 2], $again(), 'With the same rights it is not read a second time.');
        $this->takeAway(P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW);
        self::assertSame([Stage::Blocked, 'not_permitted', 'refused', 2], $again());
    }

    private function given(WorkforceOffice $office, string $method): WorkforceOrder
    {
        $skills = array_values(array_filter(array_map(static fn ($one): ?string => $one->skill, Methods::all()[$method]->steps)));

        return $this->order($office, $this->employeeWith($office, $skills), ['stage' => 'queued', 'input' => ['method' => $method, 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'expects' => ['result' => 'The month']]);
    }

    private function work(): void
    {
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
    }
}

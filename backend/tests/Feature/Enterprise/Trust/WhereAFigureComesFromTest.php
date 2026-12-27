<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Trust;

use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Reporting\AReportWasMade;
use App\Models\ReportExport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\TrustWorld;
use Tests\TestCase;

/** From a figure to the record behind it, and from an older report to what it would say today. */
final class WhereAFigureComesFromTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;
    use TrustWorld;

    private const string MAY = 'start=2026-05-01&end=2026-05-31';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-02 09:00', 'UTC'));
        $this->openTheTrust();
        $this->sold('store', ['1' => ['2026-05-04', '10'], '2' => ['2026-05-20', '7']]);
        $this->sold('store', ['2' => ['2026-05-20', '9', ['seen_at' => '2026-05-21T08:00:00Z']]]);
        $this->readings(new Covered((int) $this->at['store']->id, 'orders', Covered::WHOLE, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::now(), [], CarbonImmutable::now(), CarbonImmutable::now(), CarbonImmutable::now(), 60, 0, 60));
    }

    #[Test]
    public function a_figure_leads_to_its_rule_its_sources_and_its_records(): void
    {
        $its = $this->trace('store_sales');
        $this->assertSame(['19.000', 2], [$its['data']['result']['value'], $its['meta']['total']]);
        $this->assertNotSame('', $its['data']['version']);
        $this->assertSame([['Invented store-1', 2, null, true]], array_map(static fn (array $one): array => [$one['name'], $one['facts'], $one['version'], $one['counts']], $its['data']['sources']));
        $second = array_column($its['data']['records'], null, 'key')['2'];
        $this->assertSame(['2026-05-21T08:00:00+00:00', '2026-06-02T09:00:00+00:00', 'invented', 1, 2, 'incremental'], [$second['seen_at'], CarbonImmutable::parse($second['taken_at'])->startOfSecond()->toIso8601String(), $second['read_by'], $second['mapping'], $second['states'], $second['mode']]);
    }

    /** What was left out because it may tell the same a second time is named too. */
    #[Test]
    public function who_was_not_counted_is_named_beside_the_others(): void
    {
        $this->sold('table', ['x' => ['2026-05-05', '3']]);
        $beside = array_values(array_filter($this->trace('store_sales')['data']['sources'], static fn (array $one): bool => ! $one['counts']));
        $this->assertSame([['Invented tab-1', 0]], array_map(static fn (array $one): array => [$one['name'], $one['facts']], $beside));
    }

    #[Test]
    public function whoever_may_not_read_the_figure_is_told_no_origin_and_no_company_reaches_another(): void
    {
        $without = $this->userWith(['enterprise.view', 'strategy.view', 'enterprise.view_trust'], [$this->books['ours']->id]);
        $this->actingAs($without)->getJson('/api/v1/enterprise/views/figures/store_sales/trace?companies[]='.$this->ours->id.'&'.self::MAY)->assertNotFound();
        $this->app->forgetScopedInstances();
        $store = $this->sources($this->theirs)['store'];
        $this->sold($store, ['1' => ['2026-05-04', '1000']]);
        $this->readings(new Covered((int) $store->id, 'orders', Covered::WHOLE, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::now(), [], CarbonImmutable::now(), CarbonImmutable::now(), CarbonImmutable::now(), 60, 0, 60));
        $this->app->forgetScopedInstances();
        $all = $this->actingAs($this->stranger)->getJson('/api/v1/enterprise/views/figures/store_sales/trace?companies[]='.$this->theirs->id.'&'.self::MAY)->assertOk();
        $this->assertSame([(int) $this->theirs->id], array_values(array_unique(array_column($all->json('data.sources'), 'company'))));
        $this->assertSame(1, $all->json('meta.total'));
    }

    #[Test]
    public function the_same_stands_as_a_page_of_blocks(): void
    {
        $blocks = array_column($this->actingAs($this->insider)->getJson('/api/v1/enterprise/views/data.figure_origin?figure=store_sales&companies[]='.$this->ours->id.'&'.self::MAY)->assertOk()->json('data.blocks'), null, 'key');
        $this->assertSame(['result', 'rule', 'sources', 'records'], array_keys($blocks));
        $this->assertSame('19.000', $blocks['result']['tiles'][0]['value']['value']);
        $this->assertCount(2, $blocks['records']['rows']);
    }

    /** The report said 19. Read again from what was kept, the second order is 12, and the report still says 19. */
    #[Test]
    public function a_report_stays_as_it_was_and_says_what_it_would_be_after_a_replay(): void
    {
        $report = $this->report();
        $same = $this->today($report);
        $this->assertSame([['19.000', '19.000', 'Unchanged']], array_map(self::short(...), $same));

        $this->takeIn($this->at['store'], 'orders', [new Row('2', CarbonImmutable::parse('2026-05-21T08:00:00Z'), ['placed_at' => '2026-05-20T10:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'total' => '12', 'currency' => 'KWD'])], new Taking(Taking::REPLAY, 'invented', 2));
        $this->assertSame('22.000', $this->figure('store_sales', $this->ours)->decimal());
        $rows = $this->today($report);
        $this->assertSame([['19.000', '22.000', 'Restated']], array_map(self::short(...), $rows));
        $this->assertSame('Records were read again from what was kept.', $rows[0]['cells']['why']['text']);
        // Told once more, the replay adds nothing and nothing is there twice.
        $this->assertSame(2, DB::table('fabric_orders')->where('connect_source_id', $this->at['store']->id)->count());
    }

    /** Orders of the 4th and of the 20th, and one shop that was approved from the 15th on: one record on either side. */
    #[Test]
    public function each_window_of_an_authority_counts_the_records_of_its_own_days(): void
    {
        $this->believed('order_amount', 'store', '2026-05-15');
        $this->assertSame([[null, '2026-05-14', null, 1], ['2026-05-15', null, 1, 1]], array_map(static fn (array $one): array => [$one['from'], $one['to'], $one['version'], $one['facts']], $this->trace('store_sales')['data']['sources']));
        $this->believed('order_amount', 'store', '2026-07-01', version: 2);
        $this->assertCount(2, $this->trace('store_sales')['data']['sources']);
    }

    /** 19 were told to the file, and 5 more came before anybody wrote down what it told. */
    #[Test]
    public function a_report_is_held_to_what_its_file_was_told_and_not_to_what_came_after(): void
    {
        $listeners = Event::getRawListeners()[AReportWasMade::class];
        Event::forget(AReportWasMade::class);
        Event::listen(AReportWasMade::class, fn () => $this->sold('store', ['9' => ['2026-05-05', '5']]));
        array_map(static fn (mixed $one) => Event::listen(AReportWasMade::class, $one), $listeners);
        $report = $this->report();
        $rows = $this->today($report);
        $this->assertStringNotContainsString('several companies together', $this->noted($report));
        $this->assertSame([['19.000', '24.000', 'Restated']], array_map(self::short(...), $rows));
        $this->assertNotNull($rows[0]['cells']['why']);
    }

    #[Test]
    public function what_a_file_told_of_several_companies_together_is_said_to_be_worked_out_later(): void
    {
        $report = $this->report();
        $figure = ['figure' => 'store_order_count', 'companies' => [(int) $this->ours->id, (int) $this->theirs->id], 'from' => '2026-05-01', 'to' => '2026-05-31', 'currency' => 'KWD', 'with_tax' => false, 'result' => null, 'spoke' => [], 'seen_to' => []];
        event(new AReportWasMade(ReportExport::query()->findOrFail($report), [$figure]));
        $this->assertStringContainsString('several companies together', $this->noted($report));
    }

    private function noted(int $report): string
    {
        $this->app->forgetScopedInstances();

        return (string) $this->actingAs($this->insider)->getJson('/api/v1/enterprise/views/data.report_made?companies[]='.$this->ours->id.'&report='.$report)->assertOk()->getContent();
    }

    #[Test]
    public function what_came_late_and_who_is_believed_now_are_told_as_reasons(): void
    {
        $report = $this->report();
        $this->sold('store', ['3' => ['2026-05-30', '5']]);
        $this->assertStringContainsString('after the report was made', $this->today($report)[0]['cells']['why']['text']);
        $id = DB::table('fabric_authorities')->insertGetId(['legal_entity_id' => $this->ours->id, 'fact' => 'order_amount', 'version' => 1, 'from_day' => '2026-05-15', 'is_usual' => false, 'state' => 'stands', 'because' => 'Agreed by two people', 'proposed_by' => $this->insider->id, 'decided_by' => $this->owner->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('fabric_authority_voices')->insert(['legal_entity_id' => $this->ours->id, 'fabric_authority_id' => $id, 'connect_source_id' => $this->at['store']->id]);
        $this->assertStringContainsString('Somebody else is believed', $this->today($report)[0]['cells']['why']['text']);
    }

    #[Test]
    public function a_report_of_one_company_is_not_offered_to_the_reader_of_another(): void
    {
        $report = $this->report();
        $this->app->forgetScopedInstances();
        $this->actingAs($this->stranger)->getJson('/api/v1/enterprise/views/data.report_made?companies[]='.$this->theirs->id.'&report='.$report)->assertStatus(422);
        $this->app->forgetScopedInstances();
        $blocks = $this->actingAs($this->stranger)->getJson('/api/v1/enterprise/views/data.trust?companies[]='.$this->theirs->id)->assertOk()->getContent();
        $this->assertStringNotContainsString('report='.$report, (string) $blocks);
    }

    private function report(): int
    {
        Storage::fake('local');
        $this->app->forgetScopedInstances();
        $this->actingAs($this->owner)->postJson('/api/v1/enterprise/views/data.figure_origin/file?companies='.$this->ours->id, ['format' => 'csv', 'figure' => 'store_sales', 'start' => '2026-05-01', 'end' => '2026-05-31'])->assertSuccessful();

        return (int) ReportExport::query()->sole()->id;
    }

    /** @return list<array<string, mixed>> */
    private function today(int $report): array
    {
        $this->app->forgetScopedInstances();
        $blocks = array_column($this->actingAs($this->insider)->getJson('/api/v1/enterprise/views/data.report_made?companies[]='.$this->ours->id.'&report='.$report)->assertOk()->json('data.blocks'), null, 'key');

        return $blocks['figures']['rows'];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{0: string, 1: string, 2: string}
     */
    private static function short(array $row): array
    {
        return [$row['cells']['then']['value'], $row['cells']['now']['value'], $row['cells']['state']['said']['text']];
    }

    /** @return array<string, mixed> */
    private function trace(string $figure): array
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($this->insider)->getJson("/api/v1/enterprise/views/figures/{$figure}/trace?companies[]=".$this->ours->id.'&'.self::MAY)->assertOk()->json();
    }
}

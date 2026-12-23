<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Tools\Definitions\ForecastTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Intelligence\Forecast\Outlook;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * A quantity projected from months nobody has counted properly yet.
 *
 * While the invoice lines are being read again, some months hold the cost of a sale beside the sale and
 * some no longer do. A line fitted through both was drawn as a trend of the business, and the assistant
 * called every month of it measured.
 */
final class OutlookOfEstimatesTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;

    private Company $company;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-01-20 09:00:00'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->reader = $this->userWithEverything([$this->company->id]);

        // Three units in each month of 2025.
        foreach (range(1, 12) as $month) {
            foreach (['05', '15', '25'] as $day) {
                $this->document($this->company, sprintf('2025-%02d-%s', $month, $day), '100.000');
            }
        }
    }

    #[Test]
    public function a_month_that_is_an_estimate_is_said_to_be_one_beside_the_line_fitted_through_it(): void
    {
        $this->forgetALineOf(3, 12);
        $answer = $this->ask();

        self::assertTrue($answer->json('data.projection.available'));
        self::assertSame('3', $answer->json('data.history.2.value'), 'counted as it always was, and divided by nothing');
        self::assertSame('estimated', $answer->json('data.history.2.state'));
        self::assertStringContainsString('1 of the 3 invoice lines', $answer->json('data.history.2.basis'));
        self::assertArrayNotHasKey('state', $answer->json('data.history.0'));
        self::assertSame(2, $answer->json('meta.buckets_estimated'));
        self::assertStringStartsWith('2 of the 12 periods of this history are estimates', $answer->json('meta.notes.0.en'));
        self::assertStringContainsString('2025-12-01', $answer->json('meta.notes.0.ar'));
    }

    #[Test]
    public function nothing_is_projected_and_nothing_called_unusual_where_most_months_are_of_that_kind(): void
    {
        $this->forgetALineOf(1, 2, 3, 4, 5, 6);
        self::assertTrue($this->ask()->json('data.projection.available'), 'half of them is not most of them');

        $this->forgetALineOf(7);
        $answer = $this->ask();

        self::assertFalse($answer->json('data.projection.available'));
        self::assertStringStartsWith('7 of the 12 periods this projection would be fitted on', $answer->json('data.projection.reason'));
        self::assertStringStartsWith('7 من أصل 12 فترة', $answer->json('data.projection.reason_ar'));
        self::assertSame('no_baseline', $answer->json('meta.anomalies_unavailable.reason'));
        self::assertCount(12, $answer->json('data.history'), 'the months themselves stay to be seen');
    }

    #[Test]
    public function a_month_twice_as_high_for_lines_of_unknown_kind_is_not_called_unusual(): void
    {
        foreach (['06', '16', '26'] as $day) {
            $this->document($this->company, '2025-08-'.$day, '100.000');
        }

        self::assertSame(['2025-08-01 00:00:00'], array_column($this->ask()->json('data.anomalies'), 'bucket'));

        $this->forgetALineOf(8);
        self::assertSame([], $this->ask()->json('data.anomalies'));
    }

    #[Test]
    public function months_without_a_figure_say_why_there_is_none(): void
    {
        DB::table('invoice_items')->update(['display_type' => null]);
        $answer = $this->ask();

        self::assertSame([], $answer->json('data.history'));
        self::assertSame(12, $answer->json('meta.buckets_not_measured'));
        self::assertStringContainsString('That is so of all 3 of them', $answer->json('meta.notes.0.en'));
    }

    #[Test]
    public function the_assistant_is_handed_the_same_months_as_estimates_and_the_sentence_with_them(): void
    {
        $this->forgetALineOf(12);
        $result = $this->tool();
        $rows = array_column($result->payload()['rows'], null, 'period');

        self::assertSame('estimate', $rows['2025-12-01 00:00:00']['group']['basis']);
        self::assertSame('estimated', $rows['2025-12-01 00:00:00']['metrics']['invoiced_qty']['state']);
        self::assertSame('measured', $rows['2025-11-01 00:00:00']['group']['basis']);
        self::assertSame('ok', $rows['2025-11-01 00:00:00']['metrics']['invoiced_qty']['state']);
        self::assertStringContainsString('is an estimate and not a measured figure', $result->note['en']);
        self::assertStringContainsString('تقدير لا رقم مقاس', $result->note['ar']);
    }

    /** One line of each of these months loses the kind Odoo gave it, as before it was asked for. */
    private function forgetALineOf(int ...$months): void
    {
        foreach ($months as $month) {
            $id = DB::table('invoice_items')->whereMonth('invoice_date', $month)->whereNotNull('display_type')->min('id');
            DB::table('invoice_items')->where('id', $id)->update(['display_type' => null]);
        }
    }

    private function ask(): TestResponse
    {
        return $this->actingAs($this->reader)->getJson('/api/v1/analytics/forecast?'.http_build_query([
            'metric' => 'invoiced_qty', 'grain' => 'month', 'horizon' => 3,
            'range' => 'custom', 'start' => '2025-01-01', 'end' => '2025-12-31',
        ]))->assertOk();
    }

    private function tool(): ToolResult
    {
        $this->actingAs($this->reader);

        return (new ForecastTool(app(Outlook::class)))->run(
            ['metric' => 'invoiced_qty', 'grain' => 'month', 'range' => 'last_365_days'],
            new ToolContext($this->reader, app(CompanyContext::class)->resolve($this->reader), 'en'),
        );
    }
}

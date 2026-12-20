<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\SalesMetrics;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\ReportFile;
use App\Models\SalesOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One calendar day, read the same way everywhere.
 *
 * Timestamps are stored in UTC and Kuwait is three hours ahead, so an order placed between
 * midnight and 03:00 local carries a UTC timestamp dated the previous day. Every part of the
 * product has to agree about which business day that order belongs to; before this test they
 * did not, and the disagreement was invisible on the demo database because its generated
 * orders all fall between 08:00 and 19:00 UTC, where the two readings coincide.
 *
 * The fixture is June 2026, all KWD, one company:
 *
 *   SO-DAWN   1,000.000  2026-06-01 00:30 Kuwait  = 2026-05-31 21:30 UTC   first local day
 *   SO-NOON   2,000.000  2026-06-15 12:00 Kuwait  = 2026-06-15 09:00 UTC   unambiguous
 *   SO-LAST   4,000.000  2026-06-30 23:30 Kuwait  = 2026-06-30 20:30 UTC   last local day
 *   SO-NEXT   8,000.000  2026-07-01 00:00 Kuwait  = 2026-06-30 21:00 UTC   the next month
 *
 * June's confirmed order value is 7,000.000 over three orders. SO-NEXT belongs to July: it
 * sits exactly on the exclusive upper bound, which is where an inclusive comparison counts a
 * day that is not in the range.
 */
final class BusinessDayBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $company] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $company->id;

        $this->order('SO-DAWN', '1000.000', '2026-05-31 21:30:00');
        $this->order('SO-NOON', '2000.000', '2026-06-15 09:00:00');
        $this->order('SO-LAST', '4000.000', '2026-06-30 20:30:00');
        $this->order('SO-NEXT', '8000.000', '2026-06-30 21:00:00');
    }

    #[Test]
    public function the_headline_figure_covers_the_local_days_the_range_names(): void
    {
        $metric = app(SalesMetrics::class)->confirmedOrderValue($this->june());

        self::assertSame('7000.000', $metric->money()->toResponseString());
        self::assertSame(3, app(SalesMetrics::class)->confirmedOrderCount($this->june())->value);
    }

    #[Test]
    public function an_order_placed_after_midnight_locally_lands_in_that_local_days_bucket(): void
    {
        // Truncated in UTC this order falls under 31 May, a bucket the chart does not draw,
        // so its value was counted in the headline figure and then dropped from the chart.
        $trend = app(SalesMetrics::class)->trend($this->june());
        $points = collect($trend['points'])->keyBy('bucket');

        self::assertSame('1000.000', $points['2026-06-01 00:00:00']['value']);
        self::assertSame(1, $points['2026-06-01 00:00:00']['count']);
        self::assertSame('4000.000', $points['2026-06-30 00:00:00']['value']);
        self::assertArrayNotHasKey('2026-05-31 00:00:00', $points->all());
    }

    #[Test]
    public function the_chart_adds_up_to_the_headline_figure(): void
    {
        $sales = app(SalesMetrics::class);
        $context = $this->june();

        $trend = $sales->trend($context);
        $charted = array_sum(array_map(
            static fn (array $point): float => (float) ($point['value'] ?? 0),
            $trend['points'],
        ));

        self::assertSame('7000.000', $trend['total']->money()->toResponseString());
        self::assertEqualsWithDelta(7000.0, $charted, 0.0005);
        self::assertSame(
            $sales->confirmedOrderValue($context)->money()->toResponseString(),
            $trend['total']->money()->toResponseString(),
            'A chart that disagrees with the number above it is two different answers to one question.',
        );
    }

    #[Test]
    public function a_quotation_at_the_first_instant_of_the_next_month_is_not_counted_in_this_one(): void
    {
        // whereBetween is inclusive at both ends. Against an exclusive upper bound that counts
        // the very first instant of the day after the range — a whole extra order here.
        // withoutGlobalScopes: the company scope fails closed until a request resolves the
        // caller's companies, so a plain update here would silently match nothing.
        SalesOrder::withoutGlobalScopes()->where('name', 'SO-NEXT')->update(['state' => 'draft']);
        SalesOrder::withoutGlobalScopes()->where('name', 'SO-LAST')->update(['state' => 'sent']);

        $metric = app(SalesMetrics::class)->openQuotationValue($this->june());

        self::assertSame('4000.000', $metric->money()->toResponseString());
    }

    #[Test]
    public function the_order_list_shows_exactly_the_orders_the_figures_count(): void
    {
        $response = $this->actingAs($this->viewer())
            ->getJson('/api/v1/orders?from=2026-06-01&to=2026-06-30&per_page=50&sort=date&direction=asc');

        $response->assertOk();

        self::assertSame(
            ['SO-DAWN', 'SO-NOON', 'SO-LAST'],
            array_column($response->json('data'), 'number'),
        );
    }

    #[Test]
    public function an_export_of_a_month_includes_the_last_day_of_that_month(): void
    {
        $this->contextFor($this->viewer(), [$this->companyId]);

        $report = app(ReportFile::class)->build(
            ReportCatalogue::get('sales_orders'),
            ['from' => '2026-06-01', 'to' => '2026-06-30'],
            $this->viewer(),
        );

        $numbers = array_column(iterator_to_array($report['rows']), 0);

        // Newest first, which is the order the register itself declares and therefore the
        // order the screen shows. The file matching the view is the point; what this test
        // is about is that the last day of the month is in it at all.
        self::assertSame(['SO-LAST', 'SO-NOON', 'SO-DAWN'], $numbers);
    }

    #[Test]
    public function a_preset_names_the_same_days_to_a_list_as_it_does_to_a_figure(): void
    {
        // The record lists took only explicit dates, so every client worked the preset out
        // for itself — and the phone did, from the handset's clock (ARC-05). The preset now
        // resolves here, with the same DateRange the figures use. June is the fixture's
        // month, so "last month" on the 3rd of July has to be June's three orders.
        $this->travelTo(CarbonImmutable::parse('2026-07-03 10:00:00', 'Asia/Kuwait'));

        $viewer = $this->viewer();

        $byPreset = $this->actingAs($viewer)
            ->getJson('/api/v1/orders?range=last_month&per_page=50&sort=date&direction=asc');
        $byDates = $this->actingAs($viewer)
            ->getJson('/api/v1/orders?from=2026-06-01&to=2026-06-30&per_page=50&sort=date&direction=asc');

        $byPreset->assertOk();
        $byDates->assertOk();

        self::assertSame(
            ['SO-DAWN', 'SO-NOON', 'SO-LAST'],
            array_column($byPreset->json('data'), 'number'),
        );
        self::assertSame(
            array_column($byDates->json('data'), 'number'),
            array_column($byPreset->json('data'), 'number'),
        );
    }

    #[Test]
    public function an_unknown_preset_is_refused_rather_than_quietly_meaning_something_else(): void
    {
        $this->actingAs($this->viewer())
            ->getJson('/api/v1/orders?range=since_the_beginning_of_time')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['range']);
    }

    #[Test]
    public function explicit_dates_still_work_and_a_preset_wins_where_both_are_sent(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-07-03 10:00:00', 'Asia/Kuwait'));

        // A preset and a contradictory pair of dates: the preset is the one that was chosen
        // from the filter sheet, so it is the one that decides.
        $response = $this->actingAs($this->viewer())->getJson(
            '/api/v1/orders?range=last_month&from=2026-01-01&to=2026-01-31&per_page=50&sort=date&direction=asc',
        );

        $response->assertOk();
        self::assertSame(
            ['SO-DAWN', 'SO-NOON', 'SO-LAST'],
            array_column($response->json('data'), 'number'),
        );
    }

    private function june(): MetricContext
    {
        return MetricContext::from(
            $this->contextFor($this->viewer(), [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );
    }

    private function viewer(): User
    {
        return $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);
    }

    private function order(string $number, string $amount, string $utc): void
    {
        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'partner_odoo_id' => 1000,
            'commercial_partner_odoo_id' => 1000,
            'partner_name' => 'Orion Medical Centre',
            'state' => 'sale',
            'date_order' => CarbonImmutable::parse($utc, 'UTC'),
            'amount_untaxed' => $amount,
            'amount_tax' => '0.000',
            'amount_total' => $amount,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'invoice_status' => 'to invoice',
        ]);
    }
}

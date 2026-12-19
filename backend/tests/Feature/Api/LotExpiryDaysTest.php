<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Reporting\Definition\RecordSource;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\InventoryLot;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A batch one day past its date does not read as a batch expiring today.
 *
 * `days_remaining` was a business-timezone midnight differenced against a UTC-midnight date cast,
 * and the three-hour offset was then truncated toward zero by an int cast: −0.875 became 0, so a
 * lot that expired yesterday and a lot expiring today both reported nought. The same row was
 * listed as expired by the `expired_only` filter at the same time, so the two halves of one
 * response disagreed — and the expiring-batches report in the Reports Centre carried the identical
 * expression, under a comment saying negative days are the case that report exists for.
 */
final class LotExpiryDaysTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        // 09:00 in Kuwait on 2026-12-19, which is 06:00 UTC: the ordinary case, where UTC and
        // the business day agree on the date and the three-hour offset is pure noise in the
        // subtraction underneath.
        $this->travelTo('2026-12-19 06:00:00');

        $product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9001, 'company_id' => null,
            'name' => 'Amoxicillin 500mg', 'default_code' => 'AMX-500', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '3.000',
            'standard_price' => '1.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ]);

        foreach (['2026-12-18' => 'LOT-YESTERDAY', '2026-12-19' => 'LOT-TODAY', '2026-12-20' => 'LOT-TOMORROW'] as $date => $name) {
            InventoryLot::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => crc32($name) % 100000,
                'company_id' => $this->companyId,
                'product_id' => $product->id,
                'product_odoo_id' => $product->odoo_id,
                'name' => $name,
                'expiration_date' => $date,
                'product_qty' => '10',
                'synced_at' => now(),
            ]);
        }

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->contextFor($this->user, [$this->companyId]);
    }

    #[Test]
    public function the_lot_list_counts_a_day_already_past_as_minus_one(): void
    {
        $rows = $this->getJson('/api/v1/inventory/lots')->assertOk()->json('data');

        $byLot = [];

        foreach ($rows as $row) {
            $byLot[$row['lot']] = $row['days_remaining'];
        }

        self::assertSame(-1, $byLot['LOT-YESTERDAY']);
        self::assertSame(0, $byLot['LOT-TODAY']);
        self::assertSame(1, $byLot['LOT-TOMORROW']);
    }

    #[Test]
    public function the_expiring_batches_report_counts_it_the_same_way(): void
    {
        $report = ReportCatalogue::get('expiring_lots');

        $built = app(RecordSource::class)->for($report, ['companies' => [$this->companyId]], $this->user);

        $byLot = [];

        // The source hands back the query and the row mapper; the runner joins them. Joined here
        // the same way, so the figure asserted is the one a delivered file carries.
        foreach ($built['query']->get() as $record) {
            $row = ($built['map'])($record);
            $byLot[$row['lot']] = $row['days_remaining'];
        }

        self::assertSame(-1, $byLot['LOT-YESTERDAY']);
        self::assertSame(0, $byLot['LOT-TODAY']);
        self::assertSame(1, $byLot['LOT-TOMORROW']);
    }

    #[Test]
    public function a_lot_the_filter_calls_expired_does_not_report_nought_days(): void
    {
        // The two halves of one response. `expired_only` compares date strings and has always
        // been right; the day count beside it said the batch expires today.
        $rows = $this->getJson('/api/v1/inventory/lots?expired_only=1')->assertOk()->json('data');

        self::assertCount(1, $rows);
        self::assertSame('LOT-YESTERDAY', $rows[0]['lot']);
        self::assertLessThan(0, $rows[0]['days_remaining']);
    }

    #[Test]
    public function the_count_holds_in_the_hours_when_utc_is_still_the_day_before(): void
    {
        // 01:00 in Kuwait is 22:00 UTC the previous day, which is the shift the old subtraction
        // mixed into the day count.
        $this->travelTo(CarbonImmutable::parse('2026-12-18 22:00:00'));

        $rows = $this->getJson('/api/v1/inventory/lots')->assertOk()->json('data');

        $byLot = [];

        foreach ($rows as $row) {
            $byLot[$row['lot']] = $row['days_remaining'];
        }

        self::assertSame(-1, $byLot['LOT-YESTERDAY']);
        self::assertSame(0, $byLot['LOT-TODAY']);
        self::assertSame(1, $byLot['LOT-TOMORROW']);
    }
}

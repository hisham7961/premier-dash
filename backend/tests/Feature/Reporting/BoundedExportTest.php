<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Reporting\BoundedRows;
use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\ReportCancelled;
use App\Jobs\RunReportExport;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\ReportExport;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

/**
 * A report that takes minutes, run so that somebody can watch it and stop it.
 *
 * Five years of invoice lines is not work an HTTP request can wait for, and the previous
 * arrangement did exactly that: every export was built inside the request, the row said
 * `running` until the process either finished or was killed, and nothing could be observed or
 * interrupted. These tests are the four things that changes — queued execution, published
 * progress, cancellation at a chunk boundary, and a limit that explains itself — plus the
 * retention promise the status vocabulary had quietly broken.
 */
final class BoundedExportTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private OdooConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connection = $connection;
        $this->companyId = $first->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 7101,
            'name' => 'Queued Product',
            'default_code' => 'QP-001',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '12.500',
            'standard_price' => '7.250',
            'currency_code' => 'KWD',
            'active' => true,
        ]);

        $this->seedOrder($product, '2026-06-05', '100.000', '20');
    }

    #[Test]
    public function a_report_asked_for_asynchronously_is_queued_and_can_be_watched(): void
    {
        Queue::fake();

        $user = $this->exporter();

        $response = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'sales_by_product', 'format' => 'csv',
            'from' => '2026-06-01', 'to' => '2026-06-30', 'mode' => 'async',
        ])->assertStatus(202);

        $id = $response->json('data.id');

        self::assertSame(ReportExport::QUEUED, $response->json('data.status'));
        self::assertNotNull($response->json('data.queued_at'));
        self::assertNull($response->json('data.download_url'));

        Queue::assertPushed(RunReportExport::class, fn (RunReportExport $job): bool => $job->exportId === $id);

        // And the row is addressable on its own, which is what the client polls.
        $this->actingAs($user)->getJson("/api/v1/exports/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', ReportExport::QUEUED);
    }

    #[Test]
    public function the_worker_builds_the_queued_row_rather_than_a_second_one(): void
    {
        Queue::fake();

        $user = $this->exporter();

        $id = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'sales_by_product', 'format' => 'csv',
            'from' => '2026-06-01', 'to' => '2026-06-30', 'mode' => 'async',
        ])->json('data.id');

        $this->runJobFor($id);

        $export = ReportExport::query()->findOrFail($id);

        self::assertSame(ReportExport::COMPLETED, $export->status);
        self::assertSame(1, ReportExport::query()->count(), 'The worker must finish the row the reader is watching.');
        self::assertNotNull($export->file_path);
        self::assertSame($export->row_count, $export->progress_rows);
        self::assertSame(1, $export->attempts);
        self::assertStringContainsString('Queued Product', (string) $export->file()?->contents());
    }

    /** Nothing was sold that month. That is an answer, so it is a file, with its headings and no row. */
    #[Test]
    public function a_report_of_a_month_in_which_nothing_happened_is_a_file_all_the_same(): void
    {
        $id = $this->actingAs($this->exporter())->postJson('/api/v1/exports', [
            'report' => 'sales_by_product', 'format' => 'csv', 'from' => '2020-01-01', 'to' => '2020-01-31',
        ])->assertCreated()->assertJsonPath('data.row_count', 0)->json('data.id');

        self::assertStringContainsString('Revenue (orders)', (string) ReportExport::query()->findOrFail($id)->file()?->contents());
    }

    #[Test]
    public function a_worker_finishes_a_report_of_a_month_in_which_nothing_happened(): void
    {
        Queue::fake();
        $id = $this->actingAs($this->exporter())->postJson('/api/v1/exports', [
            'report' => 'sales_by_product', 'format' => 'csv', 'from' => '2020-01-01', 'to' => '2020-01-31', 'mode' => 'async',
        ])->assertStatus(202)->json('data.id');

        $this->runJobFor($id);

        $export = ReportExport::query()->findOrFail($id);
        self::assertSame(ReportExport::COMPLETED, $export->status, (string) $export->error);
        self::assertSame(0, $export->row_count);
        self::assertStringContainsString('Revenue (orders)', (string) $export->file()?->contents());
    }

    #[Test]
    public function a_report_cancelled_before_a_worker_sees_it_is_never_built(): void
    {
        Queue::fake();

        $user = $this->exporter();

        $id = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'sales_by_product', 'format' => 'csv',
            'from' => '2026-06-01', 'to' => '2026-06-30', 'mode' => 'async',
        ])->json('data.id');

        $this->actingAs($user)->postJson("/api/v1/exports/{$id}/cancel")
            ->assertStatus(202)
            ->assertJsonPath('data.cancel_requested', true);

        $this->runJobFor($id);

        $export = ReportExport::query()->findOrFail($id);

        self::assertSame(ReportExport::CANCELLED, $export->status);
        self::assertNull($export->file_path);
        self::assertSame(0, (int) $export->attempts, 'Nothing was built, so nothing was attempted.');
    }

    #[Test]
    public function a_cancelled_report_is_not_downloadable_and_says_which_state_it_is_in(): void
    {
        $user = $this->exporter();

        $export = ReportExport::query()->create([
            'user_id' => $user->id,
            'report_key' => 'sales_by_product',
            'format' => 'csv',
            'filters' => ['companies' => [$this->companyId]],
            'status' => ReportExport::CANCELLED,
            'download_token' => str_repeat('c', 64),
        ]);

        $this->actingAs($user)->getJson('/api/v1/exports/download/'.$export->download_token)
            ->assertStatus(409)
            ->assertJsonPath('status', ReportExport::CANCELLED);

        // And it cannot be cancelled twice: the second answer says it has already finished.
        $this->actingAs($user)->postJson("/api/v1/exports/{$export->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('error', 'not_running');
    }

    #[Test]
    public function one_reader_cannot_watch_or_stop_anothers_report(): void
    {
        $mine = $this->exporter();
        $theirs = $this->exporter();

        $export = ReportExport::query()->create([
            'user_id' => $mine->id,
            'report_key' => 'sales_by_product',
            'format' => 'csv',
            'filters' => ['companies' => [$this->companyId]],
            'status' => ReportExport::QUEUED,
            'download_token' => str_repeat('d', 64),
            'queued_at' => CarbonImmutable::now(),
        ]);

        $this->actingAs($theirs)->getJson("/api/v1/exports/{$export->id}")->assertNotFound();
        $this->actingAs($theirs)->postJson("/api/v1/exports/{$export->id}/cancel")->assertNotFound();

        self::assertNull($export->fresh()?->cancel_requested_at);
    }

    #[Test]
    public function a_worker_that_dies_leaves_a_row_that_says_so(): void
    {
        $user = $this->exporter();

        $export = ReportExport::query()->create([
            'user_id' => $user->id,
            'report_key' => 'sales_by_product',
            'format' => 'csv',
            'filters' => ['companies' => [$this->companyId]],
            'status' => ReportExport::RUNNING,
            'download_token' => str_repeat('e', 64),
            'started_at' => CarbonImmutable::now(),
        ]);

        (new RunReportExport($export->id))->failed(new \RuntimeException('worker killed'));

        $fresh = $export->fresh();

        self::assertSame(ReportExport::FAILED, $fresh?->status);
        self::assertNotNull($fresh?->error);
        self::assertNotNull($fresh?->completed_at);
    }

    /**
     * The place the files are kept in was asked for before anything was watched over, so where it could not
     * be reached the report stood there being written until somebody gave up on it.
     */
    #[Test]
    public function a_report_with_nowhere_to_be_kept_says_that_it_failed(): void
    {
        config(['premier.exports.disk' => 'a_disk_that_is_not_there']);
        Queue::fake();

        $id = $this->actingAs($this->exporter())->postJson('/api/v1/exports', [
            'report' => 'sales_by_product', 'format' => 'csv',
            'from' => '2026-06-01', 'to' => '2026-06-30', 'mode' => 'async',
        ])->assertStatus(202)->json('data.id');

        try {
            $this->runJobFor($id);
            self::fail('A worker that is not told of it does not try again.');
        } catch (\InvalidArgumentException) {
            // The queue hears of it, and tries once more.
        }

        $export = ReportExport::query()->findOrFail($id);

        self::assertSame(ReportExport::FAILED, $export->status);
        self::assertNotNull($export->error);
        self::assertNotNull($export->completed_at);
        self::assertNull($export->file_path);
    }

    // ------------------------------------------------- what happens between two rows

    #[Test]
    public function progress_is_published_as_the_file_is_written(): void
    {
        $export = $this->row();

        iterator_to_array(BoundedRows::wrap($this->rows(1_200), $export, 100_000, 0), false);

        self::assertSame(1_200, (int) $export->fresh()?->progress_rows);
    }

    #[Test]
    public function a_cancellation_stops_the_stream_at_the_next_chunk_boundary(): void
    {
        $export = $this->row();
        $export->forceFill(['cancel_requested_at' => CarbonImmutable::now()])->save();

        $seen = 0;

        try {
            foreach (BoundedRows::wrap($this->rows(10_000), $export, 100_000, 0) as $ignored) {
                $seen++;
            }
            self::fail('A cancelled report must stop.');
        } catch (ReportCancelled) {
            // Stopped at the first boundary after the request: 499 rows handed over, and the
            // 500th — the one whose boundary carried the check — never yielded. Not at the
            // end of the file, and not in the middle of a row.
            self::assertSame(499, $seen);
        }
    }

    #[Test]
    public function the_row_ceiling_stops_the_stream_at_the_moment_it_is_crossed(): void
    {
        $export = $this->row();

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage('more than 1000 rows, above the 1000 row limit');

        iterator_to_array(BoundedRows::wrap($this->rows(5_000), $export, 1_000, 0), false);
    }

    /** A package hands over tables, and it is the records inside them that take the time and the space. */
    #[Test]
    public function a_package_is_held_to_the_rows_of_all_its_tables_together(): void
    {
        $export = $this->row();
        $table = fn (string $name, int $rows): BundledTable => new BundledTable($name, $name, ['n' => ['Number', 'number']], (function () use ($rows): Generator {
            for ($i = 0; $i < $rows; $i++) {
                yield ['n' => $i];
            }
        })());
        $tables = fn (): Generator => yield from [$table('first', 700), $table('second', 500)];
        $read = static function (Generator $package): int {
            $seen = 0;

            foreach ($package as $one) {
                $seen += iterator_count($one->lines());
            }

            return $seen;
        };

        self::assertSame(1_200, $read(BoundedRows::wrap($tables(), $export, 1_200, 0)));
        self::assertSame(1_200, (int) $export->fresh()?->progress_rows);

        // One row fewer and it is refused, in words about a package: nobody can choose a shorter period for one.
        try {
            $read(BoundedRows::wrap($tables(), $export, 1_199, 0));
            self::fail('A package above the limit must be refused.');
        } catch (UnprocessableEntityHttpException $e) {
            self::assertStringContainsString('The package has more than 1199 rows', $e->getMessage());
            self::assertStringNotContainsString('date range', $e->getMessage());
        }
    }

    #[Test]
    public function a_report_that_outlives_its_time_budget_is_stopped_and_says_why(): void
    {
        $export = $this->row();

        // The generator is the test's, so it can move the clock the way a slow query would.
        $slow = (function (): Generator {
            for ($i = 0; $i < 5_000; $i++) {
                if ($i === 499) {
                    $this->travel(70)->seconds();
                }

                yield [$i];
            }
        })();

        try {
            iterator_to_array(BoundedRows::wrap($slow, $export, 100_000, 60), false);
            self::fail('A report past its budget must stop.');
        } catch (UnprocessableEntityHttpException $e) {
            self::assertStringContainsString('above the 60s limit', $e->getMessage());
            // The sentence names what was done as well as what was refused, because "narrow
            // the range" is only actionable next to how far it got.
            self::assertStringContainsString('500 rows written', $e->getMessage());
        }

        self::assertSame(500, (int) $export->fresh()?->progress_rows);
    }

    // ------------------------------------------------------------------ retention

    #[Test]
    public function the_pruner_deletes_a_finished_file_past_retention_and_keeps_the_row(): void
    {
        $user = $this->exporter();

        Storage::disk('local')->put('exports/old.csv', 'Revenue,100.000');

        $export = ReportExport::query()->create([
            'user_id' => $user->id,
            'report_key' => 'sales_by_product',
            'format' => 'csv',
            'filters' => ['companies' => [$this->companyId]],
            'status' => ReportExport::COMPLETED,
            'file_path' => 'exports/old.csv',
            'file_size' => 16,
            'row_count' => 1,
            'download_token' => str_repeat('f', 64),
            'expires_at' => CarbonImmutable::now()->subHour(),
        ]);

        $this->artisan('premier:prune-exports')->assertSuccessful();

        // The file goes — it is financial detail past its retention window — and the record
        // that somebody took a copy stays, which is the whole point of keeping the row.
        self::assertFalse(Storage::disk('local')->exists('exports/old.csv'));

        $fresh = $export->fresh();

        self::assertSame(ReportExport::EXPIRED, $fresh?->status);
        self::assertNull($fresh?->file_path);
        self::assertSame('sales_by_product', $fresh?->report_key);
    }

    // ------------------------------------------------------------------ helpers

    private function exporter(): User
    {
        return $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW],
            [$this->companyId],
        );
    }

    /** A row to publish progress onto, without running a report to get one. */
    private function row(): ReportExport
    {
        return ReportExport::query()->create([
            'user_id' => $this->exporter()->id,
            'report_key' => 'sales_by_product',
            'format' => 'csv',
            'filters' => ['companies' => [$this->companyId]],
            'status' => ReportExport::RUNNING,
            'download_token' => str_repeat('a', 63).ReportExport::query()->count(),
            'started_at' => CarbonImmutable::now(),
        ]);
    }

    /** @return Generator<int, array<int, mixed>> */
    private function rows(int $count): Generator
    {
        for ($i = 0; $i < $count; $i++) {
            yield [$i];
        }
    }

    private function runJobFor(int $id): void
    {
        $this->app->call([new RunReportExport($id), 'handle']);
    }

    private function seedOrder(Product $product, string $date, string $amount, string $qty, int $seed = 0): void
    {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 9100 + $seed,
            'company_id' => $this->companyId, 'name' => 'SO/'.(9100 + $seed),
            'partner_odoo_id' => 911, 'commercial_partner_odoo_id' => 911, 'partner_name' => 'Customer',
            'date_order' => $date.' 10:00:00', 'state' => 'sale', 'invoice_status' => 'to invoice',
            'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount,
            'salesperson_name' => 'Dana', 'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 91000 + $seed,
            'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId, 'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id, 'name' => $product->name,
            'product_uom_qty' => $qty, 'qty_delivered' => $qty, 'qty_invoiced' => '0',
            'price_unit' => '5.000', 'discount' => '0', 'price_subtotal' => $amount,
            'price_total' => $amount, 'price_tax' => '0', 'purchase_price' => '3.000',
            'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }
}

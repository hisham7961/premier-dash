<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\ReportFile;
use App\Models\Invoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An export is one reading of the ledger, not several.
 *
 * The walk crosses a page boundary every 500 rows, and a sync writes to the same tables on a
 * different worker pool the whole time — `account.move` every 180 seconds, and a nightly
 * reconcile that marks `removed_at` on everything Odoo no longer holds. With offset paging
 * each page was a separate statement, so a row that arrived or left between two pages shifted
 * every offset behind it: the file repeated one invoice and dropped another, with nothing in
 * it saying so, and its own totals then disagreed with the dashboard.
 *
 * Both directions are pinned below. The writes happen at exactly the point the old paging
 * broke — after the first page has been consumed and before the second is asked for — and the
 * assertion is the whole emitted sequence, because "no duplicates" and "nothing skipped" are
 * the same property read twice.
 *
 * What the walk owes the reader is a file as of one instant. A row that arrives after the
 * walk began is therefore absent from it, and a row removed after the walk began is still in
 * it; the alternative, a file whose contents depend on when each page happened to be fetched,
 * is the defect itself.
 */
final class ExportSnapshotTest extends TestCase
{
    use RefreshDatabase;

    /** One more than the walk's page, so the sequence has to survive a page boundary. */
    private const ROWS = 501;

    /** Where the mid-walk write lands: the last row of the first page. */
    private const BOUNDARY = 500;

    private User $user;

    private int $connectionId;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = (int) $connection->id;
        $this->companyId = (int) $first->id;

        // Dated so that the report's own default sort — invoice_date descending, then id —
        // puts INV-0001 first and INV-0501 last, and every date is distinct, so the expected
        // order is total and no tie-break is being relied on.
        $rows = [];

        for ($i = 1; $i <= self::ROWS; $i++) {
            $rows[] = $this->invoice(
                odooId: 80_000 + $i,
                name: 'INV-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                date: '2025-01-01',
                daysAfter: self::ROWS - $i,
            );
        }

        DB::table('invoices')->insert($rows);

        $this->user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::FINANCE_VIEW], [$first->id]);
        $this->contextFor($this->user, [$first->id]);
    }

    #[Test]
    public function an_invoice_that_arrives_mid_walk_neither_repeats_nor_replaces_a_row(): void
    {
        $emitted = $this->walk(function (): void {
            // A sync lands a document that sorts ahead of every row already emitted. Under
            // offset paging this shifted the second page by one and re-emitted INV-0500.
            DB::table('invoices')->insert([$this->invoice(
                odooId: 99_001,
                name: 'INV-0000',
                date: '2026-12-01',
                daysAfter: 0,
            )]);
        });

        self::assertSame($this->expected(), $emitted);
    }

    #[Test]
    public function an_invoice_removed_mid_walk_does_not_take_another_row_with_it(): void
    {
        $emitted = $this->walk(function (): void {
            // The sync's own deletion detection: `removed_at` on the document that sorts
            // first, which `PresentInOdooScope` then filters out of the query. Under offset
            // paging the second page came back one row short and INV-0501 was never written.
            DB::table('invoices')->where('name', 'INV-0001')->update(['removed_at' => now()]);
        });

        self::assertSame($this->expected(), $emitted);
    }

    /**
     * Consume the real export walk, running `$write` once the first page has been emitted.
     *
     * @return list<string>
     */
    private function walk(callable $write): array
    {
        $built = app(ReportFile::class)->build(
            ReportCatalogue::get('invoices'),
            ['from' => '2025-01-01', 'to' => '2026-12-31'],
            $this->user,
        );

        $column = array_search('number', $built['columns'], true);
        self::assertIsInt($column, 'The invoice register must carry the document number.');

        $emitted = [];
        $written = false;

        foreach ($built['rows'] as $row) {
            $emitted[] = (string) $row[$column];

            if (! $written && count($emitted) === self::BOUNDARY) {
                $write();
                $written = true;
            }
        }

        self::assertTrue($written, 'The walk must have crossed the page boundary.');

        return $emitted;
    }

    /** @return list<string> */
    private function expected(): array
    {
        $names = [];

        for ($i = 1; $i <= self::ROWS; $i++) {
            $names[] = 'INV-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT);
        }

        return $names;
    }

    /** @return array<string, mixed> */
    private function invoice(int $odooId, string $name, string $date, int $daysAfter): array
    {
        $on = CarbonImmutable::parse($date)->addDays($daysAfter)->toDateString();

        return [
            'odoo_connection_id' => $this->connectionId,
            'company_id' => $this->companyId,
            'odoo_id' => $odooId,
            'name' => $name,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'partner_odoo_id' => 900,
            'commercial_partner_odoo_id' => 900,
            'partner_name' => 'Al Nahda Trading',
            'date' => $on,
            'invoice_date' => $on,
            'invoice_date_due' => $on,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '1000.000000',
            'amount_tax' => '0',
            'amount_total' => '1000.000000',
            'amount_residual' => '250.000000',
            'amount_total_signed' => '1000.000000',
            'payment_state' => 'partial',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}

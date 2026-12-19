<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use App\Models\SalesOrder;
use App\Models\SyncError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakeFieldsGet;
use Tests\TestCase;

/**
 * Deletion detection has to survive the models that are big enough to matter.
 *
 * Reconciliation decides what Odoo no longer has by comparing the mirror against every id
 * the pass read. Handing those ids to Postgres one bind parameter at a time works
 * beautifully on the chart of accounts and fails on exactly the tables the owner reads —
 * invoices, invoice lines, order lines — because the protocol stops at 65,535 parameters.
 * The failure is nightly, silent to the dashboard and total: nothing is reconciled at all.
 */
final class ReconcileAtScaleTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_reconciliation_of_more_records_than_postgres_takes_parameters_still_runs(): void
    {
        [$connection] = $this->seedCompanies();

        // Postgres' wire protocol caps a statement at 65,535 bind parameters. Two years of
        // invoice lines on a busy estate passes that comfortably, so the pass is proved at a
        // size above the cap rather than below it.
        $seenCount = 70_001;

        $connection->forceFill(['page_size' => 5_000])->save();

        $company = Company::query()->where('odoo_id', 1)->firstOrFail();

        // One row Odoo still returns, so the mark is cleared again...
        $this->order($connection->id, $company->id, 7, 'SO-ALIVE', removed: true);
        // ...and one it does not, which is what the pass is for.
        $this->order($connection->id, $company->id, 999_999, 'SO-GONE', removed: false);

        $job = (new SyncRunner($connection, new ManyIdsProvider($seenCount)))
            ->run('sales_orders', 'reconcile');

        // The run itself has to finish. A reconciliation that throws leaves the mirror
        // exactly as it was, which is why this went unnoticed: the dashboard keeps showing
        // the figures it showed yesterday.
        self::assertSame('succeeded', $job->status, (string) SyncError::query()->value('message'));

        self::assertNotNull(
            SalesOrder::query()->withoutCompanyScope()->withRemoved()->where('odoo_id', 999_999)->first()?->removed_at,
            'a record that was not in a complete pass should be marked removed however many were',
        );

        self::assertNull(
            SalesOrder::query()->withoutCompanyScope()->withRemoved()->where('odoo_id', 7)->first()?->removed_at,
            'a record the pass did read should have its earlier mark cleared',
        );
    }

    private function order(int $connectionId, int $companyId, int $odooId, string $name, bool $removed): void
    {
        SalesOrder::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => $name,
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_total' => '100.000',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0.000',
            'date_order' => '2026-12-01 00:00:00',
            'removed_at' => $removed ? '2026-12-02 00:00:00' : null,
        ]);
    }
}

/**
 * A provider that returns a great many ids and nothing else worth mapping.
 *
 * The records carry no company, so every one of them is skipped by the mapper — which is
 * the point: this test is about the size of the id set the reconciliation pass carries, not
 * about what gets written. Keeping the rows unmappable keeps the run to one pass over
 * seventy thousand ids instead of seventy thousand upserts.
 */
final class ManyIdsProvider implements OdooProvider
{
    private int $issued = 0;

    public function __construct(
        private readonly int $total,
    ) {}

    public function name(): string
    {
        return 'many-ids';
    }

    public function isDemo(): bool
    {
        return true;
    }

    public function testConnection(): array
    {
        return ['ok' => true];
    }

    public function version(): array
    {
        return ['server_version' => '19.0+e'];
    }

    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array
    {
        return FakeFieldsGet::for($model);
    }

    public function searchRead(
        string $model,
        array $domain,
        array $fields,
        int $offset = 0,
        int $limit = 200,
        array $options = [],
    ): OdooPage {
        $records = [];

        while ($this->issued < $this->total && count($records) < $limit) {
            $this->issued++;
            $records[] = [
                'id' => $this->issued,
                'write_date' => '2026-12-01 00:00:00',
            ];
        }

        // No totalCount: a page as long as the limit means there may be more, a short one
        // means the pass has reached the end — the same signal a real provider gives.
        return new OdooPage(records: $records, offset: $offset, limit: $limit);
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        return $this->total;
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        return [];
    }

    public function readGroup(string $model, array $domain, array $fields, array $groupBy, array $options = []): array
    {
        return [];
    }

    public function modelIsAvailable(string $model): bool
    {
        return true;
    }

    public function checkAccessRights(string $model, string $operation): ?bool
    {
        return $operation === 'read';
    }
}

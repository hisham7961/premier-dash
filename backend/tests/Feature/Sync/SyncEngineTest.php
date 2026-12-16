<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductCompanyCost;
use App\Models\SalesOrder;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakeFieldsGet;
use Tests\TestCase;

/**
 * The sync engine must not lose a record.
 *
 * Everything the dashboard says comes from the mirror this engine fills. A dropped record
 * does not look like a bug — it looks like a slightly smaller number, and nobody notices a
 * slightly smaller number. So the properties that keep records from being dropped are pinned
 * here: where the checkpoint lands, how far back the next window reaches, and what happens
 * to the checkpoint when a run fails.
 */
final class SyncEngineTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_checkpoint_lands_on_the_runs_start_not_its_end(): void
    {
        [$connection] = $this->seedCompanies();

        // A run that takes longer than the overlap margin. Advancing the cursor to the end
        // of it would put the first minutes of the run outside the next window, and a record
        // written then — into a page already walked past — would never be read again.
        config(['odoo.overlap_minutes' => 10]);

        $startedAt = CarbonImmutable::parse('2026-12-13 09:00:00');
        CarbonImmutable::setTestNow($startedAt);

        $provider = new RecordingProvider(
            pages: [[['id' => 1, 'name' => 'First Company', 'currency_id' => [1, 'KWD']]]],
            // Thirty minutes pass while the run pages through Odoo.
            onRead: static fn () => CarbonImmutable::setTestNow($startedAt->addMinutes(30)),
        );

        (new SyncRunner($connection, $provider))->run('companies', 'initial');

        $checkpoint = SyncCheckpoint::query()->where('step_key', 'companies')->firstOrFail();

        $this->assertSame(
            $startedAt->toDateTimeString(),
            CarbonImmutable::parse($checkpoint->cursor_write_date)->toDateTimeString(),
            'the cursor should be the moment the run began, so the next window covers the whole run',
        );

        CarbonImmutable::setTestNow();
    }

    #[Test]
    public function the_next_window_reaches_back_before_the_previous_run_began(): void
    {
        [$connection] = $this->seedCompanies();
        config(['odoo.overlap_minutes' => 10]);

        $firstRun = CarbonImmutable::parse('2026-12-13 09:00:00');
        CarbonImmutable::setTestNow($firstRun);

        $provider = new RecordingProvider(
            pages: [[['id' => 1, 'name' => 'First Company', 'currency_id' => [1, 'KWD']]]],
            onRead: static fn () => CarbonImmutable::setTestNow($firstRun->addMinutes(30)),
        );

        $runner = new SyncRunner($connection, $provider);
        $runner->run('companies', 'initial');

        // Second run, an hour later.
        CarbonImmutable::setTestNow($firstRun->addHour());
        $provider->domains = [];
        $runner->run('companies', 'incremental');

        $from = $this->writeDateFloorOf($provider->domains[0] ?? []);

        $this->assertNotNull($from, 'an incremental run should carry a write_date floor');
        $this->assertSame(
            $firstRun->subMinutes(10)->format('Y-m-d H:i:s'),
            $from,
            'the window should start a margin before the previous run began, not before it ended',
        );

        CarbonImmutable::setTestNow();
    }

    #[Test]
    public function an_initial_run_asks_for_everything_with_no_date_floor(): void
    {
        [$connection] = $this->seedCompanies();

        $provider = new RecordingProvider(
            pages: [[['id' => 1, 'name' => 'First Company', 'currency_id' => [1, 'KWD']]]],
        );

        (new SyncRunner($connection, $provider))->run('companies', 'initial');

        $this->assertNull(
            $this->writeDateFloorOf($provider->domains[0] ?? []),
            'an initial run reads the whole model; a date floor would silently skip history',
        );
    }

    #[Test]
    public function a_record_edited_while_the_run_is_paging_is_not_skipped(): void
    {
        // ODO-04. Odoo is live while the engine pages through it, and an incremental run
        // reads a closed window — so a record edited mid-run drops OUT of the result set,
        // and under `LIMIT/OFFSET` every record behind it slides one place forward, past
        // the next offset, unread. Here Alpha is edited just after the first page is
        // served; with offset paging Charlie is the one nobody ever reads. The engine asks
        // instead for the records after the last key it saw, which nothing can slide past.
        [$connection] = $this->seedCompanies();
        config(['odoo.overlap_minutes' => 10]);
        CarbonImmutable::setTestNow('2026-12-13 09:00:00');

        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $connection->id,
            'step_key' => 'companies',
            'model' => 'res.company',
            'cursor_write_date' => '2026-11-01 00:00:00',
            'backfill_complete' => true,
            'total_records' => 0,
        ]);

        $table = new LiveTableProvider(
            rows: [
                ['id' => 1, 'name' => 'Alpha', 'currency_id' => [1, 'KWD'], 'write_date' => '2026-12-01 08:00:00'],
                ['id' => 2, 'name' => 'Bravo', 'currency_id' => [1, 'KWD'], 'write_date' => '2026-12-01 08:00:01'],
                ['id' => 3, 'name' => 'Charlie', 'currency_id' => [1, 'KWD'], 'write_date' => '2026-12-01 08:00:02'],
                ['id' => 4, 'name' => 'Delta', 'currency_id' => [1, 'KWD'], 'write_date' => '2026-12-01 08:00:03'],
                ['id' => 5, 'name' => 'Echo', 'currency_id' => [1, 'KWD'], 'write_date' => '2026-12-01 08:00:04'],
            ],
            pageSize: 2,
            // Somebody edits Alpha in Odoo between the first page and the second. Its new
            // write_date is after this run began, so it leaves this run's window.
            afterFirstPage: static fn (LiveTableProvider $provider) => $provider->touch(1, '2026-12-13 09:30:00'),
        );

        $connection->forceFill(['page_size' => 2])->save();

        (new SyncRunner($connection, $table))->run('companies', 'incremental');

        $synced = Company::query()
            ->where('odoo_connection_id', $connection->id)
            ->pluck('name', 'odoo_id')
            ->all();

        foreach ([2 => 'Bravo', 3 => 'Charlie', 4 => 'Delta', 5 => 'Echo'] as $odooId => $name) {
            self::assertArrayHasKey($odooId, $synced, "company {$odooId} ({$name}) was skipped while paging");
            self::assertSame($name, $synced[$odooId]);
        }
    }

    #[Test]
    public function an_incremental_window_closes_at_the_moment_the_run_began(): void
    {
        // The other half of ODO-04: anything written while the run is in flight belongs to
        // the NEXT run's window, not this one. The checkpoint is the run's start time, so
        // the next window reaches back over it; without the closing bound a record could be
        // read in a page already walked past and then never read again.
        [$connection] = $this->seedCompanies();
        config(['odoo.overlap_minutes' => 10]);

        $startedAt = CarbonImmutable::parse('2026-12-13 09:00:00');
        CarbonImmutable::setTestNow($startedAt);

        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $connection->id,
            'step_key' => 'companies',
            'model' => 'res.company',
            'cursor_write_date' => '2026-12-13 08:00:00',
            'backfill_complete' => true,
            'total_records' => 0,
        ]);

        $provider = new RecordingProvider(pages: [[]]);
        (new SyncRunner($connection, $provider))->run('companies', 'incremental');

        $bounds = [];

        foreach ($provider->domains[0] as $condition) {
            if (is_array($condition) && ($condition[0] ?? null) === 'write_date') {
                $bounds[$condition[1]] = $condition[2];
            }
        }

        self::assertSame('2026-12-13 07:50:00', $bounds['>='] ?? null, 'the window should open an overlap before the last cursor');
        self::assertSame('2026-12-13 09:00:00', $bounds['<='] ?? null, 'the window should close where this run began');
    }

    #[Test]
    public function reconciliation_marks_what_odoo_no_longer_has(): void
    {
        // ODO-05. Incremental synchronisation reads by write_date, and a deleted record has
        // no write_date left to read — so without this pass a thrown-away draft invoice or
        // a deleted order stays in the mirror and keeps being counted for ever.
        [$connection] = $this->seedCompanies();

        $gone = Company::query()->where('odoo_id', 2)->firstOrFail();

        SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 900,
            'company_id' => $gone->id,
            'name' => 'SO-GONE',
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_total' => '100.000',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0.000',
            'date_order' => '2026-12-01 00:00:00',
        ]);

        $table = new LiveTableProvider(rows: [], pageSize: 50);

        // One record still exists, so the pass is a real answer rather than an empty one.
        $table->touch(0, '');

        (new SyncRunner($connection, new LiveTableProvider(
            rows: [[
                'id' => 901,
                'name' => 'SO-ALIVE',
                'state' => 'sale',
                'currency_id' => [1, 'KWD'],
                'company_id' => [1, 'First Company'],
                'date_order' => '2026-12-02 00:00:00',
                'amount_total' => 50.0,
                'amount_untaxed' => 50.0,
                'amount_tax' => 0.0,
                'write_date' => '2026-12-02 00:00:00',
            ]],
            pageSize: 50,
        )))->run('sales_orders', 'reconcile');

        self::assertNull(
            SalesOrder::query()->withoutCompanyScope()->where('odoo_id', 900)->first(),
            'a record Odoo no longer returns should be out of every figure',
        );

        $marked = SalesOrder::query()->withoutCompanyScope()->withRemoved()->where('odoo_id', 900)->first();

        self::assertNotNull($marked, 'the row itself should be kept, not deleted');
        self::assertNotNull($marked->removed_at);
    }

    #[Test]
    public function a_reconciliation_that_reads_nothing_marks_nothing(): void
    {
        // An empty answer is far more likely to be a changed domain or a withdrawn
        // permission than every record in the model being deleted at once. Acting on it
        // would empty the dashboard rather than correct it.
        [$connection] = $this->seedCompanies();

        $company = Company::query()->where('odoo_id', 1)->firstOrFail();

        SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 910,
            'company_id' => $company->id,
            'name' => 'SO-KEEP',
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_total' => '100.000',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0.000',
            'date_order' => '2026-12-01 00:00:00',
        ]);

        (new SyncRunner($connection, new LiveTableProvider(rows: [], pageSize: 50)))
            ->run('sales_orders', 'reconcile');

        self::assertNotNull(
            SalesOrder::query()->withoutCompanyScope()->where('odoo_id', 910)->first(),
            'an empty read should leave the mirror alone',
        );
    }

    #[Test]
    public function an_incremental_run_never_marks_anything_removed(): void
    {
        // Only a complete pass can tell an absence from a record that simply was not
        // written today. An incremental window reads a sliver of the model by design.
        [$connection] = $this->seedCompanies();

        $company = Company::query()->where('odoo_id', 1)->firstOrFail();

        SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 920,
            'company_id' => $company->id,
            'name' => 'SO-OLD',
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_total' => '100.000',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0.000',
            'date_order' => '2026-12-01 00:00:00',
        ]);

        (new SyncRunner($connection, new RecordingProvider(pages: [[]])))
            ->run('sales_orders', 'incremental');

        self::assertNotNull(SalesOrder::query()->withoutCompanyScope()->where('odoo_id', 920)->first());
    }

    #[Test]
    public function records_are_ordered_by_write_date_and_id_together(): void
    {
        [$connection] = $this->seedCompanies();

        $provider = new RecordingProvider(
            pages: [[['id' => 1, 'name' => 'First Company', 'currency_id' => [1, 'KWD']]]],
        );

        (new SyncRunner($connection, $provider))->run('companies', 'initial');

        // Odoo write_dates collide to the second constantly. Without the id as a tiebreak
        // there is no defined order inside a second, and offset paging across a page
        // boundary that lands in one skips and repeats records.
        $this->assertSame('write_date asc, id asc', $provider->options[0]['order'] ?? null);
    }

    #[Test]
    public function a_shared_exchange_rate_is_stored_once_however_often_it_is_synced(): void
    {
        // Odoo serves a company-independent rate with company_id false, which this mirror
        // stores as NULL. The upsert key used to include company_id directly, and in SQL
        // NULL never conflicts with NULL, so every sync inserted the whole shared series
        // again. The converter then picked one of the copies by date order alone, which made
        // the rate a report used depend on insertion order.
        [$connection] = $this->seedCompanies();

        $page = [[
            'id' => 7001,
            'currency_id' => [2, 'SAR'],
            'company_id' => false,
            'name' => '2026-06-15',
            'company_rate' => 8.15,
        ]];

        foreach ([1, 2, 3] as $pass) {
            (new SyncRunner($connection, new RecordingProvider(pages: [$page])))
                ->run('currency_rates', 'initial');
        }

        $rows = DB::table('currency_rates')
            ->where('currency_code', 'SAR')
            ->whereNull('company_id')
            ->where('rate_date', '2026-06-15')
            ->get();

        self::assertCount(1, $rows, 'Three syncs of one shared rate must leave one row.');
    }

    #[Test]
    public function a_step_cannot_end_up_with_two_watermarks(): void
    {
        // Every checkpoint this runner creates has company_id NULL, and the unique key named
        // company_id directly, so in SQL it held for none of them. SyncRunner::checkpoint()
        // reads with firstOrCreate — a SELECT and then an INSERT — so two workers starting the
        // same step together each found nothing and each inserted. The step then had two
        // watermarks, each advancing past windows the other had already consumed, and the
        // records written between them were read twice or not at all.
        [$connection] = $this->seedCompanies();

        (new SyncRunner($connection, new RecordingProvider(pages: [[]])))->run('companies', 'initial');

        $existing = DB::table('sync_checkpoints')->where('step_key', 'companies')->sole();
        $duplicate = array_diff_key((array) $existing, array_flip(['id', 'company_key']));

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('sync_checkpoints')->insert($duplicate);
    }

    #[Test]
    public function a_company_dependent_field_is_read_in_one_company_at_a_time(): void
    {
        // Odoo answers a company-dependent field from allowed_company_ids[0]. Asking for both
        // companies at once therefore returned the FIRST company's cost for the second
        // company's products, and cost is the input to gross margin.
        [$connection, $first, $second] = $this->seedCompanies();

        $provider = new RecordingProvider(pages: [
            // The main pass: both companies, one product.
            [['id' => 7, 'name' => 'Insulin Glargine', 'standard_price' => '4.000']],
            // Then one page per company for the dependent field, each followed by nothing.
            [['id' => 7, 'standard_price' => '4.000']],
            [['id' => 7, 'standard_price' => '9.500']],
        ]);

        (new SyncRunner($connection, $provider))->run('products', 'initial');

        $companyScopes = array_map(
            static fn (array $options): array => $options['company_ids'] ?? [],
            $provider->options,
        );

        self::assertSame([$first->odoo_id, $second->odoo_id], $companyScopes[0], 'The main pass reads both.');
        self::assertSame([$first->odoo_id], $companyScopes[1]);
        self::assertSame([$second->odoo_id], $companyScopes[2]);

        $product = Product::query()->withoutGlobalScopes()->where('odoo_id', 7)->sole();

        self::assertSame('9.500000', (string) ProductCompanyCost::query()
            ->where('product_id', $product->id)
            ->where('company_id', $second->id)
            ->value('standard_price'));
        self::assertSame('4.000000', (string) ProductCompanyCost::query()
            ->where('product_id', $product->id)
            ->where('company_id', $first->id)
            ->value('standard_price'));
    }

    #[Test]
    public function reading_the_same_record_twice_updates_it_rather_than_duplicating_it(): void
    {
        [$connection] = $this->seedCompanies();

        $provider = new RecordingProvider(pages: [[
            ['id' => 1, 'name' => 'Renamed Company', 'currency_id' => [1, 'KWD']],
        ]]);

        $runner = new SyncRunner($connection, $provider);
        $runner->run('companies', 'initial');
        $runner->run('companies', 'initial');

        // The overlapping window only costs a write because the upsert is keyed on the
        // external identity. If it were not, every overlap would double the table.
        $this->assertSame(
            1,
            Company::query()->withoutGlobalScopes()->where('odoo_id', 1)->count(),
        );
        $this->assertSame(
            'Renamed Company',
            Company::query()->withoutGlobalScopes()->where('odoo_id', 1)->value('name'),
        );
    }

    #[Test]
    public function a_permission_failure_leaves_the_checkpoint_where_it_was(): void
    {
        [$connection] = $this->seedCompanies();

        $before = CarbonImmutable::parse('2026-12-01 08:00:00');
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $connection->id,
            'step_key' => 'companies',
            'model' => 'res.company',
            'company_id' => null,
            'cursor_write_date' => $before,
            'backfill_complete' => false,
        ]);

        $provider = new RecordingProvider(
            pages: [],
            throw: new OdooPermissionException('res.company: not permitted'),
        );

        $job = (new SyncRunner($connection, $provider))->run('companies', 'incremental');

        $this->assertSame('failed', $job->status);

        $checkpoint = SyncCheckpoint::query()->where('step_key', 'companies')->firstOrFail();

        // A permission error says nothing about whether records exist. Moving the cursor
        // forward would skip whatever was in the window; deleting anything would be worse.
        $this->assertSame(
            $before->toDateTimeString(),
            CarbonImmutable::parse($checkpoint->cursor_write_date)->toDateTimeString(),
        );
        $this->assertSame(1, (int) $checkpoint->consecutive_failures);
        $this->assertSame(2, Company::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_failure_is_recorded_with_its_reason_rather_than_swallowed(): void
    {
        [$connection] = $this->seedCompanies();

        $provider = new RecordingProvider(
            pages: [],
            throw: new OdooPermissionException('res.company: not permitted'),
        );

        (new SyncRunner($connection, $provider))->run('companies', 'incremental');

        $error = SyncError::query()->firstOrFail();

        $this->assertSame('res.company', $error->model);
        $this->assertStringContainsString('not permitted', (string) $error->message);
        $this->assertNull($error->resolved_at);
    }

    #[Test]
    public function an_unavailable_model_is_skipped_rather_than_failed(): void
    {
        [$connection] = $this->seedCompanies();

        // An uninstalled Odoo module, or a model the integration user cannot read, disables
        // the feature. It is not an error, and it must not count towards the failure streak
        // that opens the circuit breaker.
        $provider = new RecordingProvider(pages: [], available: false);

        $job = (new SyncRunner($connection, $provider))->run('companies', 'incremental');

        $this->assertSame('skipped', $job->status);
        $this->assertSame(0, SyncError::query()->count());
    }

    #[Test]
    public function a_record_the_mapper_cannot_use_is_skipped_not_written_half_empty(): void
    {
        [$connection] = $this->seedCompanies();

        $provider = new RecordingProvider(pages: [[
            ['id' => 1, 'name' => 'First Company', 'currency_id' => [1, 'KWD']],
            // No readable base currency: every figure for this company would be in an
            // unknown unit, so the mapper refuses it rather than guessing one.
            ['id' => 77, 'name' => 'Currencyless Company'],
        ]]);

        $job = (new SyncRunner($connection, $provider))->run('companies', 'initial');

        $this->assertSame('succeeded', $job->status);
        $this->assertSame(2, (int) $job->records_read);
        $this->assertSame(1, (int) $job->records_skipped);
        $this->assertSame(
            0,
            Company::query()->withoutGlobalScopes()->where('odoo_id', 77)->count(),
        );
    }

    /**
     * @param  list<mixed>  $domain
     */
    private function writeDateFloorOf(array $domain): ?string
    {
        foreach ($domain as $clause) {
            if (is_array($clause) && ($clause[0] ?? null) === 'write_date' && ($clause[1] ?? null) === '>=') {
                return (string) $clause[2];
            }
        }

        return null;
    }
}

/**
 * A provider that answers from a script and records what it was asked.
 *
 * Not a mock library: the assertions here are about the *shape of the request* — the domain,
 * the order — and a fake that keeps them is clearer to read than an expectation chain.
 */
final class RecordingProvider implements OdooProvider
{
    /** @var list<list<mixed>> */
    public array $domains = [];

    /** @var list<array<string, mixed>> */
    public array $options = [];

    private int $call = 0;

    /**
     * @param  list<list<array<string, mixed>>>  $pages
     */
    public function __construct(
        private readonly array $pages = [],
        private readonly ?\Throwable $throw = null,
        private readonly bool $available = true,
        private readonly ?\Closure $onRead = null,
    ) {}

    public function name(): string
    {
        return 'recording';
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
        if (! $this->available) {
            // What JSON-2 answers for a model whose module is not installed.
            throw new OdooPermissionException("Odoo has no endpoint for {$model}.fields_get (404).", ['category' => 'not_found', 'http_status' => 404]);
        }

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
        if ($this->throw !== null) {
            throw $this->throw;
        }

        $this->domains[] = $domain;
        $this->options[] = $options;

        ($this->onRead)?->__invoke();

        $records = $this->pages[$this->call] ?? [];
        $this->call++;

        // A short page tells the runner it has reached the end.
        return new OdooPage(records: $records, offset: $offset, limit: $limit, totalCount: count($records));
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        return 0;
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        return [];
    }

    public function readGroup(
        string $model,
        array $domain,
        array $fields,
        array $groupBy,
        array $options = [],
    ): array {
        return [];
    }

    public function modelIsAvailable(string $model): bool
    {
        return $this->available;
    }

    public function checkAccessRights(string $model, string $operation): ?bool
    {
        return $operation === 'read';
    }
}

/**
 * A provider that answers from a table it actually holds, and lets the test edit it mid-run.
 *
 * `RecordingProvider` hands back canned pages whatever is asked of it, which is right for
 * testing what the engine *sends*. This one is for testing what the engine *reads*: it
 * evaluates the domain, sorts by (write_date, id) as Odoo does, and applies the offset and
 * limit — so a record that moves while the engine is paging really does move underneath it.
 */
final class LiveTableProvider implements OdooProvider
{
    /** @var list<array<string, mixed>> */
    private array $rows;

    private int $call = 0;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(
        array $rows,
        private readonly int $pageSize = 2,
        private readonly ?\Closure $afterFirstPage = null,
    ) {
        $this->rows = $rows;
    }

    public function touch(int $id, string $writeDate): void
    {
        foreach ($this->rows as $index => $row) {
            if ($row['id'] === $id) {
                $this->rows[$index]['write_date'] = $writeDate;
            }
        }
    }

    public function name(): string
    {
        return 'live-table';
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
        $matching = array_values(array_filter($this->rows, fn (array $row) => self::matches($row, $domain)));

        usort($matching, static function (array $a, array $b): int {
            return [$a['write_date'], $a['id']] <=> [$b['write_date'], $b['id']];
        });

        $page = array_slice($matching, $offset, min($limit, $this->pageSize));

        $this->call++;

        if ($this->call === 1) {
            ($this->afterFirstPage)?->__invoke($this);
        }

        return new OdooPage(
            records: $page,
            offset: $offset,
            limit: min($limit, $this->pageSize),
            totalCount: count($matching),
        );
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        return count(array_filter($this->rows, fn (array $row) => self::matches($row, $domain)));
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

    /**
     * Odoo's prefix domain notation, for the shapes this engine sends: leaves, `&` and `|`.
     *
     * @param  array<string, mixed>  $row
     * @param  list<mixed>  $domain
     */
    private static function matches(array $row, array $domain): bool
    {
        $tokens = $domain;
        $position = 0;

        $evaluate = function () use (&$evaluate, &$tokens, &$position, $row): bool {
            $token = $tokens[$position++] ?? null;

            if ($token === '|') {
                $left = $evaluate();
                $right = $evaluate();

                return $left || $right;
            }

            if ($token === '&') {
                $left = $evaluate();
                $right = $evaluate();

                return $left && $right;
            }

            if (! is_array($token)) {
                return true;
            }

            [$field, $operator, $value] = $token;
            $actual = $row[$field] ?? null;

            return match ($operator) {
                '=' => $actual === $value,
                '!=' => $actual !== $value,
                '>' => $actual > $value,
                '>=' => $actual >= $value,
                '<' => $actual < $value,
                '<=' => $actual <= $value,
                'in' => in_array($actual, (array) $value, true),
                default => true,
            };
        };

        // Several top-level terms are an implicit AND, as they are in Odoo.
        while ($position < count($tokens)) {
            if (! $evaluate()) {
                return false;
            }
        }

        return true;
    }
}

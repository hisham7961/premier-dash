<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Quality\Checks\MapperFailures;
use App\Domain\Quality\Checks\SkippedSyncRecords;
use App\Domain\Quality\QualityScope;
use App\Domain\Sync\Mappers\BaseMapper;
use App\Domain\Sync\Mappers\CompanyMapper;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordingProvider;
use Tests\TestCase;

/**
 * A mapper that throws on one record out of a page: what is left behind.
 *
 * `sync_errors` has exactly one writer, `SyncRunner::recordError()`, and until this test was
 * written the only callers were the catch blocks around the whole step. A per-record failure
 * inside `writePage()` incremented a counter and wrote a log line, so: the step reported
 * `succeeded`, `MapperFailures` found nothing to report, `SkippedSyncRecords` was filtering a
 * status the engine never writes and so found nothing either, and the checkpoint advanced past
 * the record — which put it behind every future incremental window.
 *
 * One malformed record — a currency Odoo serves as `false`, a missing required relation —
 * therefore dropped out of revenue, cost or stock for good, with every signal green.
 */
final class MapperFailureRecordingTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array<string, mixed>> */
    private function page(): array
    {
        return [
            ['id' => 41, 'name' => 'Fine One', 'currency_id' => [1, 'KWD'], 'write_date' => '2026-12-01 08:00:00'],
            ['id' => 77, 'name' => 'Throws', 'currency_id' => [1, 'KWD'], 'write_date' => '2026-12-01 08:00:01'],
            ['id' => 42, 'name' => 'Fine Two', 'currency_id' => [1, 'KWD'], 'write_date' => '2026-12-01 08:00:02'],
        ];
    }

    #[Test]
    public function a_record_the_mapper_threw_on_is_recorded_and_the_step_does_not_report_success(): void
    {
        [$connection] = $this->seedCompanies();
        $this->seedPermissions();
        $this->app->bind(CompanyMapper::class, ThrowsOnOneCompanyMapper::class);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        $job = (new SyncRunner($connection, new RecordingProvider(pages: [$this->page()])))
            ->run('companies', 'incremental');

        // The step is not a success: records were read and could not be written.
        self::assertSame('partial', $job->status);
        self::assertSame(1, (int) $job->records_skipped);

        // The failure reached the one table that has a reader.
        $error = SyncError::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('model', 'res.company')
            ->where('error_code', 'mapping')
            ->first();

        self::assertNotNull($error, 'nothing was written to sync_errors');
        self::assertSame(77, (int) $error->odoo_id);
        self::assertSame($job->id, (int) $error->sync_job_id);
        self::assertSame('write', $error->context['stage'] ?? null);
        self::assertStringNotContainsString('#0 ', (string) $error->message, 'no traceback in a stored message');

        // And the data-quality page reports it by name.
        $findings = (new MapperFailures)->run($this->scope());
        $titles = array_map(static fn (object $f): string => (string) ($f->title['en'] ?? ''), $findings);

        self::assertNotSame([], array_filter($titles, static fn (string $t): bool => str_contains($t, 'res.company')), implode(' | ', $titles));

        // The two records that mapped cleanly are in the mirror; the one that threw is not.
        self::assertSame(
            [1, 2, 41, 42],
            Company::query()->withoutGlobalScopes()->orderBy('odoo_id')->pluck('odoo_id')->map(intval(...))->all(),
        );
    }

    #[Test]
    public function the_checkpoint_does_not_advance_past_the_record_that_failed(): void
    {
        [$connection] = $this->seedCompanies();
        $this->app->bind(CompanyMapper::class, ThrowsOnOneCompanyMapper::class);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        (new SyncRunner($connection, new RecordingProvider(pages: [$this->page()])))
            ->run('companies', 'incremental');

        $checkpoint = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', 'companies')
            ->firstOrFail();

        self::assertNotNull($checkpoint->cursor_write_date);
        self::assertSame(
            '2026-12-01 08:00:01',
            $checkpoint->cursor_write_date->format('Y-m-d H:i:s'),
            'the cursor moved past the record the mapper could not write, so no later window reaches it',
        );
        self::assertFalse((bool) $checkpoint->backfill_complete, 'a pass that dropped records claimed completeness');
        self::assertSame(1, (int) $checkpoint->consecutive_failures);
        self::assertSame('mapping', $checkpoint->last_error_code);

        // So the next incremental window reaches back over it, and once the record maps the
        // mirror catches up on its own rather than waiting for a full pass by hand.
        $this->app->bind(CompanyMapper::class, CompanyMapper::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 10:00:00'));

        $second = (new SyncRunner($connection, new RecordingProvider(pages: [$this->page()])))
            ->run('companies', 'incremental');

        self::assertSame('succeeded', $second->status);
        self::assertSame(
            [1, 2, 41, 42, 77],
            Company::query()->withoutGlobalScopes()->orderBy('odoo_id')->pluck('odoo_id')->map(intval(...))->all(),
        );
    }

    #[Test]
    public function a_record_the_mapper_declined_is_not_recorded_as_a_failure(): void
    {
        // The other half of the distinction, and the reason this cannot simply treat every
        // skip as an error: a mapper returning null is a deliberate decline, the step is a
        // success, and the checkpoint advances normally.
        [$connection] = $this->seedCompanies();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        $job = (new SyncRunner($connection, new RecordingProvider(pages: [[
            ['id' => 41, 'name' => 'Fine', 'currency_id' => [1, 'KWD'], 'write_date' => '2026-12-01 08:00:00'],
            // No currency: CompanyMapper returns null for this one.
            ['id' => 78, 'name' => 'Declined', 'currency_id' => false, 'write_date' => '2026-12-01 08:00:01'],
        ]])))->run('companies', 'incremental');

        self::assertSame('succeeded', $job->status);
        self::assertSame(1, (int) $job->records_skipped);
        self::assertSame(0, SyncError::query()->count());

        $checkpoint = SyncCheckpoint::query()->where('step_key', 'companies')->firstOrFail();
        self::assertSame('2026-12-13 09:00:00', $checkpoint->cursor_write_date->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function the_skipped_records_check_reads_the_status_the_engine_writes(): void
    {
        [$connection] = $this->seedCompanies();
        $this->seedPermissions();

        // A finished job exactly as SyncRunner::finish() writes one. The check used to filter
        // `status = 'completed'`, which the engine has never written, so this reported clean.
        SyncJob::query()->create([
            'odoo_connection_id' => $connection->id,
            'model' => 'res.partner',
            'step_key' => 'partners',
            'mode' => 'incremental',
            'status' => 'succeeded',
            'provider' => 'json2',
            'batch_id' => (string) Str::uuid(),
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
            'records_read' => 100,
            'records_written' => 40,
            'records_skipped' => 60,
            'skipped_sample' => [1, 2, 3],
        ]);

        $findings = (new SkippedSyncRecords)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame('confirmed', $findings[0]->state);
        self::assertSame('partners', $findings[0]->evidence['step']);
        self::assertSame(60, $findings[0]->evidence['skipped_percent']);
        self::assertSame([1, 2, 3], $findings[0]->evidence['skipped_sample']);
    }

    private function scope(): QualityScope
    {
        return QualityScope::of(
            $this->userWithEverything(),
            Company::query()->withoutGlobalScopes()->pluck('id')->all(),
        );
    }
}

/**
 * `CompanyMapper` with one record it cannot write, which is what a real mapper does when Odoo
 * serves a required value as `false`.
 */
final class ThrowsOnOneCompanyMapper extends BaseMapper
{
    private CompanyMapper $inner;

    public function __construct()
    {
        $this->inner = new CompanyMapper;
    }

    public function model(): string
    {
        return 'res.company';
    }

    public function table(): string
    {
        return 'companies';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $this->inner->preload($records, $resolver);
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        if ((int) ($record['id'] ?? 0) === 77) {
            throw new \RuntimeException('currency_code for odoo_id 77 is false');
        }

        return $this->inner->map($record, $connection, $resolver);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Analytics\Support\FirstReading;
use App\Domain\Business\AccountsThatCarryTax;
use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\Support\OdooErrorDiagnostics;
use App\Domain\Support\AccountVersion;
use App\Domain\Support\Redactor;
use App\Domain\Sync\Mappers\Mapper;
use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Runs one synchronisation step: read a model from Odoo, map it, upsert it, move the
 * checkpoint.
 *
 * Three things together make this safe to re-run and hard to lose a record to:
 *
 * 1. **A composite sort — (write_date, odoo_id) — resumed by exclusion, not by comparison.**
 *    Odoo write_dates collide to the second constantly; a batch import writes a hundred
 *    records in the same second. Paging by offset over a sort on write_date alone has no
 *    defined order within a second, so a page boundary that lands inside one skips and
 *    repeats records at the whim of the database. Sorting on both gives a stable total order.
 *
 *    But the cursor cannot be read off that pair, because the write_date on the wire is
 *    truncated to the second while Odoo sorts on the microsecond behind it, and the ids inside
 *    one second are in no order relative to those microseconds. So the resume names the
 *    boundary second and the records of it already read, and asks for the rest — see after().
 *
 * 2. **An overlapping window.** An incremental run starts a margin before the last
 *    checkpoint, and the checkpoint is the time the previous run *started*. Together those
 *    guarantee the window reaches back over everything the previous run could have raced
 *    with while it was paging.
 *
 * 3. **Idempotent upserts** on the external identity. Which is what makes 2 affordable:
 *    re-reading a record costs one write and changes nothing. Only a page that did change something
 *    raises the number the kept answers of this account carry ({@see MirrorWrite}).
 */
final class SyncRunner
{
    private int $recordsRead = 0;

    private int $recordsWritten = 0;

    private int $recordsSkipped = 0;

    private int $apiCalls = 0;

    private int $recordsRemoved = 0;

    /** What a pass declined to retire for want of authorisation; see refusesToRetire(). */
    private int $refusedToRemove = 0;

    private bool $largeRemovalAuthorised = false;

    /** The most a pass may retire although it is authorised; null where nobody named a number. */
    private ?int $largeRemovalUpTo = null;

    private int $recordsRestored = 0;

    private int $pagesProcessed = 0;

    private int $recordsInserted = 0;

    private int $recordsUpdated = 0;

    /** A page limit stopped the read while Odoo still had records to give. */
    private bool $truncated = false;

    /**
     * Records the mapper THREW on, as against records it declined.
     *
     * Two very different conditions used to share `recordsSkipped` alone: a line with no
     * product on a step that stores product lines is a deliberate decline, while a currency
     * Odoo served as `false` is a record the mapper tried to write and could not. The second
     * has to reach `sync_errors`, hold the checkpoint and stop the step reporting success; the
     * first must do none of those.
     */
    private int $recordsFailed = 0;

    /**
     * The earliest `write_date` among the records the mapper threw on, so the checkpoint can
     * be held at the last successfully written key rather than advanced past the failure.
     */
    private ?string $failedFrom = null;

    /** @var list<int> a bounded sample of Odoo ids the mapper could not place */
    private array $skippedSample = [];

    private ?SyncJob $job = null;

    /** Written once with the row and worked out by a pass over the whole table from then on. */
    private const SETTLED_LATER = ['is_leaf'];

    /** Above this many skipped ids only the count grows; the sample is for investigation. */
    private const SKIPPED_SAMPLE = 25;

    /**
     * How many ids of one Odoo second a resume domain will carry before it gives up and falls
     * back to the positional form. See after(). Overridable as `odoo.resume_id_limit`.
     */
    private const RESUME_ID_LIMIT = 5000;

    /**
     * Where in the step the run is, so a failure names it: `discovery` (asking Odoo for the
     * field map), `validation` (checking the request against it), `read` (search_read),
     * `write` (mapping and upserting a page), `company_fields` (the per-company pass) or
     * `checkpoint`.
     */
    private string $stage = 'start';

    public function __construct(
        private readonly OdooConnection $connection,
        private readonly OdooProvider $provider,
    ) {}

    /**
     * @param  'initial'|'incremental'|'backfill'|'reconcile'  $mode
     */
    public function run(string $stepKey, string $mode = 'incremental', ?int $pageLimit = null, ?int $syncRunId = null): SyncJob
    {
        $step = MapperRegistry::step($stepKey);

        if ($step === null) {
            throw new \InvalidArgumentException("Unknown sync step '{$stepKey}'.");
        }

        /** @var Mapper $mapper */
        $mapper = app($step['mapper']);
        $model = $step['model'];

        // The moment the run began, kept for the checkpoint. See advanceCheckpoint().
        $runStartedAt = CarbonImmutable::now();

        $job = SyncJob::create([
            'odoo_connection_id' => $this->connection->id,
            'model' => $model,
            'step_key' => $stepKey,
            'mode' => $mode,
            'status' => 'running',
            'provider' => $this->provider->name(),
            'batch_id' => (string) Str::uuid(),
            'started_at' => $runStartedAt,
            'sync_run_id' => $syncRunId,
            'page_limit' => $pageLimit,
            'progress_at' => $runStartedAt,
        ]);
        $this->job = $job;

        $this->pagesProcessed = $this->recordsInserted = $this->recordsUpdated = 0;
        $this->truncated = false;
        $this->skippedSample = [];
        $this->recordsRead = $this->recordsWritten = $this->recordsSkipped = $this->apiCalls = 0;
        $this->recordsRemoved = $this->recordsRestored = $this->refusedToRemove = 0;
        $this->recordsFailed = 0;
        $this->failedFrom = null;
        $this->stage = 'start';
        $startedAt = microtime(true);
        $capability = null;

        try {
            $this->stage = 'discovery';
            $capability = (new CapabilityDiscovery($this->provider, $this->connection))->ensure($model);

            if (ModelRegistry::mayBeLeftOut($model) && $capability->obstacle() !== null) {
                return $this->leaveOut($job, $capability, $startedAt);
            }

            if (! $capability->available) {
                // Not an error: a module that is not installed disables the feature
                // gracefully. It is reported as skipped, never as succeeded. A checkpoint that has
                // only ever counted failures goes with it: it was counting the same answer.
                SyncCheckpoint::query()
                    ->where('odoo_connection_id', $this->connection->id)
                    ->where('step_key', $stepKey)
                    ->whereNull('last_success_at')
                    ->delete();

                $this->finish($job, 'skipped', $startedAt, "Model {$model} is not installed on this Odoo database.");

                return $job->refresh();
            }

            if (! $capability->readable) {
                throw new OdooPermissionException(
                    "The Odoo integration user cannot read {$model}. ".($capability->notes ?? ''),
                    ['model' => $model, 'method' => 'search_count', 'retry' => OdooErrorDiagnostics::DETERMINISTIC],
                );
            }

            $checkpoint = $this->checkpoint($stepKey, $model);
            $window = $this->window($checkpoint, $mode, $runStartedAt);

            $this->paginate($step, $mapper, $window, $pageLimit, $mode, $capability);

            $this->stage = 'checkpoint';
            $this->advanceCheckpoint($checkpoint, $mode, $runStartedAt);

            if ($this->truncated) {
                // A page limit is a smoke test, never an import. The job says so, and the
                // checkpoint above neither moved its cursor nor claimed completeness.
                $this->finish($job, 'partial', $startedAt, "Stopped by the limit of pages ({$pageLimit}); Odoo had more records. This read is not complete.", $window);
            } elseif ($this->recordsFailed > 0) {
                // Records Odoo gave us and the mapper could not write. Each one is a row in
                // `sync_errors`; the step is NOT a success, and advanceCheckpoint() above held
                // the cursor at the earliest of them so the next window reaches back over it.
                $this->finish(
                    $job,
                    'partial',
                    $startedAt,
                    "Records that were read and could not be mapped: {$this->recordsFailed}. See the recorded errors for this step. This read is not complete.",
                    $window,
                );
            } else {
                $this->finish($job, 'succeeded', $startedAt, null, $window);
            }

            AccountHealth::readingWorked($this->connection, $this->provider);
        } catch (OdooPermissionException $e) {
            // Taken away since it was last asked about. Being refused because of the companies the
            // user may see is another matter: that is wrong for every dataset, and stays a failure.
            if ($capability !== null && ModelRegistry::mayBeLeftOut($model) && ($e->context['category'] ?? null) !== 'company_scope') {
                CapabilityDiscovery::turnedDown($capability, Redactor::string($e->getMessage()));

                return $this->leaveOut($job, $capability, $startedAt);
            }

            // A permission failure says NOTHING about whether records were deleted. The
            // checkpoint is left untouched and nothing is removed.
            $this->recordError($job, $model, $e->kind(), $e);
            $this->finish($job, $this->recordsWritten > 0 ? 'partial' : 'failed', $startedAt, Redactor::string($e->getMessage()));
            $this->bumpFailure($stepKey, OdooErrorDiagnostics::DETERMINISTIC, $e->kind());
            AccountHealth::readingFailed($this->connection, $this->provider, $e);
        } catch (OdooException $e) {
            $this->recordError($job, $model, $e->kind(), $e);
            // Records written before the failure stay: every write is an idempotent upsert
            // of something Odoo really returned. The checkpoint does NOT move, so the next
            // run reads the same window again and nothing between is skipped.
            $this->finish($job, $this->recordsWritten > 0 ? 'partial' : 'failed', $startedAt, Redactor::string($e->getMessage()));
            $this->bumpFailure($stepKey, self::failureKind($e), $e->kind());
            AccountHealth::readingFailed($this->connection, $this->provider, $e);
        } catch (\Throwable $e) {
            /*
             * Not an `OdooException`, which means Odoo is not the one refusing: something in this
             * platform threw while talking to it or while writing what came back.
             *
             * Reported as `unknown` and retried for ever until the owner's second account showed
             * what that costs — thirty-three datasets, seventy-eight consecutive failures each, and
             * a screen whose honest answer was *the cause of this failure has not been classified*.
             * The failure was unclassifiable; the *class* of it never was. A fault in this code
             * does not get better by being asked again, and the scheduler should stop asking.
             *
             * One exception, and it is the one that genuinely might: a write this platform could
             * not make against its own mirror — a lock, a deadlock, a disk — may well work on the
             * next pass, so it keeps the transient reading it has always had.
             */
            $internal = ! $e instanceof QueryException;

            $this->recordError($job, $model, $internal ? 'internal_error' : 'mirror_write_failed', $e);
            $this->finish($job, $this->recordsWritten > 0 ? 'partial' : 'failed', $startedAt, Redactor::string($e->getMessage()));
            $this->bumpFailure(
                $stepKey,
                $internal ? OdooErrorDiagnostics::DETERMINISTIC : OdooErrorDiagnostics::TRANSIENT,
                $internal ? 'internal_error' : 'mirror_write_failed',
            );
        }

        return $job->refresh();
    }

    /**
     * End the step without a failure, because the account is as healthy without this dataset.
     *
     * Its checkpoint goes. A row that can never succeed reads as a dataset that has stopped, on the
     * status page, in the alerts and in how fresh every figure is said to be. And a model Odoo offers
     * again has to be read from its beginning.
     */
    private function leaveOut(SyncJob $job, OdooCapability $capability, float $startedAt): SyncJob
    {
        SyncCheckpoint::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('step_key', $job->step_key)
            ->delete();

        $this->finish($job, 'skipped', $startedAt, match ($capability->obstacle()) {
            OdooCapability::NOT_INSTALLED => "Model {$job->model} is not installed on this Odoo database.",
            OdooCapability::FIELDS_MISSING => "Odoo does not offer {$job->model} with these fields: ".implode(', ', $capability->requiredButMissing()).'.',
            default => "The Odoo integration user may not read {$job->model}.",
        });

        return $job->refresh();
    }

    /**
     * @param  array{key:string, model:string, mapper:class-string<Mapper>, domain:list<mixed>, tier:string}  $step
     * @param  array{from:?CarbonImmutable, to:?CarbonImmutable}  $window
     */
    private function paginate(array $step, Mapper $mapper, array $window, ?int $pageLimit, string $mode, OdooCapability $capability): void
    {
        $model = $step['model'];
        $pageSize = max(50, $this->connection->page_size);

        // Only fields this database reported. Never the registry's whole list, which names
        // the alternatives every Odoo version uses for the same fact.
        $fields = CapabilityDiscovery::fieldsFor($model, $capability);
        $hasWriteDate = in_array('write_date', $fields, true);
        $order = $hasWriteDate ? 'write_date asc, id asc' : 'id asc';
        $resolver = new ReferenceResolver($this->connection->id);

        // A reconciliation pass reads the model whole, so what it brings back is the
        // complete truth about which records exist. Only then is an absence meaningful —
        // and only for a table that has somewhere to record one.
        $reconciling = $mode === 'reconcile'
            && $pageLimit === null
            && Schema::hasColumn($mapper->table(), 'removed_at');

        $seenTable = $reconciling ? $this->openSeenTable() : null;
        $seenCount = 0;

        $domain = MapperRegistry::domainFor($step, $capability);

        if (! $hasWriteDate && ($window['from'] !== null || $window['to'] !== null)) {
            // No write_date means no incremental window: read the model whole. Upserts are
            // idempotent, so that costs time, not correctness.
            $window = ['from' => null, 'to' => null];
        }

        if ($window['from'] !== null) {
            // Overlapping window: >= rather than >, so a record written in the same second
            // as the last cursor is re-read rather than lost.
            // Odoo compares datetimes in UTC, whatever this application's timezone is.
            $domain[] = ['write_date', '>=', $window['from']->utc()->format('Y-m-d H:i:s')];
        }

        if ($window['to'] !== null) {
            $domain[] = ['write_date', '<=', $window['to']->utc()->format('Y-m-d H:i:s')];
        }

        $companyIds = $this->companyOdooIds();

        $this->stage = 'validation';
        CapabilityDiscovery::assertQueryable($model, $capability, $domain, $order);

        // Most models are read for every company at once. A model whose answer depends on
        // which company is FIRST in allowed_company_ids is read once per company instead,
        // and a record shared by several companies is written once, from the first.
        $scopes = (ModelRegistry::get($model)['per_company_context'] ?? false) && count($companyIds) > 1
            ? array_map(static fn (int $id): array => [$id], $companyIds)
            : [$companyIds];
        $written = [];

        foreach ($scopes as $scope) {
            $this->readScope($model, $mapper, $domain, $fields, $order, $scope, $pageSize, $pageLimit, $resolver, $seenTable, $seenCount, $written, count($scopes) > 1);
        }

        $this->stage = 'company_fields';
        $this->syncCompanyDependentFields($model, $domain, $fields, $resolver, $companyIds, $pageSize);

        if ($seenTable !== null) {
            $this->stage = 'write';
            $this->markRemoved($mapper, $seenTable, $seenCount);
            DB::statement("DROP TABLE IF EXISTS {$seenTable}");
        }
    }

    /**
     * Page through one company scope.
     *
     * @param  list<mixed>  $domain
     * @param  list<string>  $fields
     * @param  list<int>  $companyIds
     * @param  array<int, true>  $written  ids already written by an earlier scope of this run
     */
    private function readScope(
        string $model,
        Mapper $mapper,
        array $domain,
        array $fields,
        string $order,
        array $companyIds,
        int $pageSize,
        ?int $pageLimit,
        ReferenceResolver $resolver,
        ?string $seenTable,
        int &$seenCount,
        array &$written,
        bool $dedupe,
    ): void {
        // Walk by key, not by offset, where the model gives us a key to walk.
        //
        // `LIMIT ... OFFSET n` only lands on the right record while nothing before it moves.
        // Odoo is a live database: a record edited while we page gets a new write_date,
        // leaves the stretch of `(write_date, id)` we have already read and joins the end —
        // and every record behind it slides one place forward, straight past the next
        // offset. Asking instead for "the records after this exact key" cannot slide,
        // whatever anybody else is doing to the data meanwhile.
        //
        // What the key cannot be is `(write_date, id)` read off the wire. Odoo serialises
        // write_date to the second while it sorts on the microsecond behind it, and the ids
        // inside one second are in no order relative to those microseconds — so no comparison
        // against the pair can name a position within a second. after() names the second and
        // the records of it already read instead; cursorOf() builds that.
        $keyset = $order === 'write_date asc, id asc';
        $cursor = null;
        $offset = 0;
        $pages = 0;

        while (true) {
            $this->stage = 'read';
            $page = $this->provider->searchRead(
                $model,
                $cursor === null ? $domain : array_merge(self::after($cursor), $domain),
                $fields,
                $keyset ? ($cursor === null ? 0 : self::resumeOffset($cursor)) : $offset,
                $pageSize,
                [
                    'company_ids' => $companyIds,
                    'order' => $order,
                ],
            );

            $this->apiCalls += $page->apiCalls;
            $this->recordsRead += $page->count();

            if ($page->isEmpty()) {
                break;
            }

            $this->stage = 'write';
            $records = $page->records;

            if ($dedupe) {
                $records = array_values(array_filter($records, static fn (array $r): bool => ! isset($written[(int) ($r['id'] ?? 0)])));

                foreach ($records as $record) {
                    $written[(int) ($record['id'] ?? 0)] = true;
                }
            }

            $this->writePage($mapper, $records, $resolver);

            if ($seenTable !== null) {
                $seenCount += $this->recordSeen($seenTable, $page->records);
            }

            $pages++;
            $this->pagesProcessed++;
            $this->reportProgress();

            if ($keyset) {
                $cursor = self::cursorOf($page->records, $cursor);

                if ($cursor === null) {
                    // The last record of the page has no key to resume from. Stopping here
                    // re-reads the page next run; carrying on would loop over it forever.
                    break;
                }
            } else {
                $offset = $page->nextOffset();
            }

            if (! $page->hasMore()) {
                break;
            }

            if ($pageLimit !== null && $pages >= $pageLimit) {
                $this->truncated = true;

                break;
            }
        }
    }

    /**
     * A scratch table for the ids one reconciliation pass has read.
     *
     * The ids used to be collected in a PHP array and handed to `whereNotIn`, which fails
     * twice over on the models that matter. Postgres' wire protocol stops at 65,535 bind
     * parameters, so deletion detection threw on exactly the big tables — invoices, invoice
     * lines, order lines — and succeeded on the small ones, quietly, every night. And the
     * array itself held every id in the model in memory at once.
     *
     * A temporary table costs one small insert per page and turns the comparison into an
     * anti-join the database can do itself. It lives for the session, so a pass that threw
     * before reaching the drop below can leave one behind; dropping before creating makes
     * that harmless.
     */
    private function openSeenTable(): string
    {
        $table = 'sync_seen_odoo_ids';

        DB::statement("DROP TABLE IF EXISTS {$table}");
        DB::statement("CREATE TEMPORARY TABLE {$table} (odoo_id bigint PRIMARY KEY)");

        return $table;
    }

    /**
     * Note the ids on one page as read, and say how many were new.
     *
     * An id can arrive twice — the overlapping window re-reads the edge of the previous
     * page, and a record edited mid-pass can be read again further on — so the insert
     * ignores conflicts and the count is of rows actually added.
     *
     * @param  list<array<string, mixed>>  $records
     */
    private function recordSeen(string $table, array $records): int
    {
        $rows = [];

        foreach ($records as $record) {
            if (is_int($record['id'] ?? null)) {
                $rows[] = ['odoo_id' => $record['id']];
            }
        }

        $inserted = 0;

        foreach (array_chunk($rows, 5_000) as $chunk) {
            $inserted += DB::table($table)->insertOrIgnore($chunk);
        }

        return $inserted;
    }

    /**
     * Mark what Odoo no longer has, and un-mark what it has again.
     *
     * Only ever called after a complete pass: a partial read would make every record it
     * never reached look deleted, which would wipe the dashboard rather than correct it.
     * The absence is recorded, not acted on — nothing is deleted locally, and a record that
     * comes back on a later pass simply has its mark cleared.
     *
     * @param  string  $seenTable  the scratch table openSeenTable() filled, one row per id read
     * @param  int  $seenCount  how many distinct ids that was
     */
    private function markRemoved(Mapper $mapper, string $seenTable, int $seenCount): void
    {
        $table = $mapper->table();

        // Nothing came back at all. That is far more likely to be a domain or permission
        // change than every record in the model being deleted, so it is reported and
        // nothing is marked.
        if ($seenCount === 0) {
            $count = DB::table($table)
                ->where('odoo_connection_id', $this->connection->id)
                ->whereNull('removed_at')
                ->count();

            if ($count > 0) {
                Log::channel(config('odoo.log_channel', 'stack'))->warning('sync.reconcile_returned_nothing', [
                    'model' => $mapper->model(),
                    'table' => $table,
                    'held' => $count,
                ]);
            }

            return;
        }

        // What this pass would retire, counted before anything is written.
        //
        // The same anti-join as the update below, asked as a question. It costs one more scan of
        // a table the update is about to scan anyway, and it is what makes the refusal below
        // possible: a ceiling applied after the fact is not a ceiling.
        $wouldRemove = (int) DB::scalar(<<<SQL
            SELECT count(*) FROM {$table} AS m
             WHERE m.odoo_connection_id = ?
               AND m.removed_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM {$seenTable} AS s WHERE s.odoo_id = m.odoo_id)
        SQL, [$this->connection->id]);

        $held = (int) DB::table($table)
            ->where('odoo_connection_id', $this->connection->id)
            ->whereNull('removed_at')
            ->count();

        if ($this->refusesToRetire($mapper, $table, $wouldRemove, $held)) {
            return;
        }

        // Both statements are anti-joins against the scratch table rather than a list of
        // ids, so the number of records read changes how much work Postgres does and not
        // whether it will accept the statement at all. The table names are this class's
        // own: a mapper's table and the scratch table above, never anything a caller chose.
        //
        // One `now()` for the whole statement, which is what makes the pass undoable: every row
        // this pass retires carries the same `removed_at` to the microsecond, so
        // {@see MirrorRepair} can name exactly this pass's rows and no other's.
        $this->recordsRemoved += DB::update(<<<SQL
            UPDATE {$table} AS m
               SET removed_at = ?
             WHERE m.odoo_connection_id = ?
               AND m.removed_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM {$seenTable} AS s WHERE s.odoo_id = m.odoo_id)
        SQL, [CarbonImmutable::now(), $this->connection->id]);

        $this->recordsRestored += DB::update(<<<SQL
            UPDATE {$table} AS m
               SET removed_at = NULL
             WHERE m.odoo_connection_id = ?
               AND m.removed_at IS NOT NULL
               AND EXISTS (SELECT 1 FROM {$seenTable} AS s WHERE s.odoo_id = m.odoo_id)
        SQL, [$this->connection->id]);

        $this->changed($this->recordsRemoved + $this->recordsRestored);
    }

    /**
     * Write a page, and with it which accounts its taxes stand on: who may open the lines of an account
     * rests on that, so nobody may read the one without the other.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $uniqueBy
     * @param  list<string>  $update
     */
    private function put(string $table, array $rows, array $uniqueBy, array $update): int
    {
        if (! in_array($table, AccountsThatCarryTax::WRITTEN_BY, true)) {
            return MirrorWrite::put($table, $rows, $uniqueBy, $update);
        }

        return DB::transaction(function () use ($table, $rows, $uniqueBy, $update): int {
            $changed = MirrorWrite::put($table, $rows, $uniqueBy, $update);

            if ($changed > 0) {
                AccountsThatCarryTax::arrived((int) $this->connection->id, array_column($rows, 'odoo_id'));
            }

            return $changed;
        });
    }

    /**
     * Say that figures of this account rest on something else now, where they do.
     *
     * At once and not at the end of the step: a step that is cut off has written its pages, and the next
     * reading finds nothing left to change in them.
     */
    private function changed(int $rows): void
    {
        if ($rows > 0) {
            AccountVersion::raise((int) $this->connection->id);
        }
    }

    /**
     * Whether this pass is retiring too much of the table to be believed without authorisation.
     *
     * A reconciliation marks every mirrored record Odoo did not return. That is correct when the
     * records were deleted and a catastrophe when the *read* was narrowed instead — a changed
     * domain, a permission taken off the integration user, a company unticked, a saved filter.
     * The two are indistinguishable from here: Odoo answers fewer records, and every one it left
     * out is, as far as this code can tell, gone.
     *
     * `markRemoved()` already refuses the extreme of that — a pass that brought back nothing at
     * all — and this is the same judgement applied to the slope rather than the cliff. Past a
     * share of what the table holds *and* past a floor of records, the pass retires nothing and
     * says what it would have done. The floor matters: a share alone would block a table of eight
     * records losing three, which is an ordinary Tuesday.
     *
     * **Nothing here is permanent.** The refusal is of this pass, not of the removal: an owner who
     * has established that the records really are gone authorises it with
     * {@see self::allowLargeRemoval()} and runs the pass again. The counts are logged either way,
     * so the refusal is itself the dry run — it reports the size of the removal having written
     * nothing.
     */
    private function refusesToRetire(Mapper $mapper, string $table, int $wouldRemove, int $held): bool
    {
        $floor = (int) config('odoo.max_removal_floor', 100);
        $share = (float) config('odoo.max_removal_share', 0.25);

        // Somebody who allows eight hundred allows those eight hundred and what may go unasked, not
        // whatever is missing by then because a right to read was taken away in the meantime.
        $allowed = $this->largeRemovalAuthorised
            && ($this->largeRemovalUpTo === null || $wouldRemove <= $this->largeRemovalUpTo + $floor);

        if ($allowed || $wouldRemove === 0) {
            return false;
        }

        if ($wouldRemove <= $floor || $held === 0 || ($wouldRemove / $held) <= $share) {
            return false;
        }

        Log::channel(config('odoo.log_channel', 'stack'))->warning('sync.reconcile_refused_a_large_removal', [
            'model' => $mapper->model(),
            'table' => $table,
            'would_remove' => $wouldRemove,
            'held' => $held,
            'share_allowed' => $share,
            'floor_allowed' => $floor,
        ]);

        $this->refusedToRemove = $wouldRemove;

        return true;
    }

    /**
     * Let this run retire as much of a table as the source says is gone.
     *
     * The authorisation the owner's own instruction asks for, spelled as a method rather than a
     * configuration value so that it is a decision about *this run* and cannot be left switched on.
     *
     * @param  int|null  $upTo  the number of records the person was shown when they said yes
     */
    public function allowLargeRemoval(?int $upTo = null): self
    {
        $this->largeRemovalAuthorised = true;
        $this->largeRemovalUpTo = $upTo;

        return $this;
    }

    /**
     * Read the company-dependent fields again, once per company.
     *
     * Odoo resolves a company-dependent field — `standard_price` above all — from
     * `allowed_company_ids[0]`, so the main pass above, which asks for every company at
     * once, brings back the FIRST company's value for every record. Cost is the input to
     * gross margin, so for a two-company estate one of the two margins was quietly wrong.
     *
     * This is a second, deliberately thin pass: ids and the dependent fields only, no
     * mapper, written to `product_company_costs` rather than over the mirror row, because a
     * single mirror row cannot hold two costs. It runs over the same window and domain as
     * the main pass, so it costs one light call per company per page of changed records.
     *
     * @param  list<mixed>  $domain
     * @param  list<string>  $fields  the fields the main pass asked for, already narrowed
     *                                to what this deployment exposes
     * @param  list<int>  $companyIds
     */
    private function syncCompanyDependentFields(
        string $model,
        array $domain,
        array $fields,
        ReferenceResolver $resolver,
        array $companyIds,
        int $pageSize,
    ): void {
        $dependent = ModelRegistry::get($model)['company_dependent'] ?? [];

        // Only the fields this deployment actually exposes: a renamed or removed field must
        // not fail the pass, the same rule the main projection follows.
        $dependent = array_values(array_intersect($dependent, $fields));

        if ($dependent === [] || count($companyIds) < 2 || $model !== 'product.product') {
            // With one company in scope the main pass already read it in that company's
            // context, so there is nothing to correct. `product.product` is the only model
            // with somewhere to put a per-company value today; `product.template` declares
            // its dependent field so the registry stays truthful, and is skipped here.
            return;
        }

        $resolver->preload('companies', $companyIds);

        foreach ($companyIds as $companyOdooId) {
            $companyId = $resolver->resolve('companies', $companyOdooId);

            if ($companyId === null) {
                continue;
            }

            // The currency the amount about to be read is denominated in. Odoo resolves
            // `standard_price` in the context company's own currency, so a per-company cost row
            // is only interpretable beside the currency of the company whose context read it.
            $companyCurrency = Company::query()
                ->where('odoo_connection_id', $this->connection->id)
                ->where('odoo_id', $companyOdooId)
                ->value('currency_code');

            $offset = 0;

            while (true) {
                $page = $this->provider->searchRead(
                    $model,
                    $domain,
                    ['id', ...$dependent],
                    $offset,
                    $pageSize,
                    [
                        'company_ids' => [$companyOdooId],
                        'order' => 'id asc',
                    ],
                );

                $this->apiCalls += $page->apiCalls;

                if ($page->isEmpty()) {
                    break;
                }

                $this->writeCompanyCosts($page->records, $resolver, $companyId, is_string($companyCurrency) ? $companyCurrency : null);

                $offset = $page->nextOffset();

                if (! $page->hasMore()) {
                    break;
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    private function writeCompanyCosts(array $records, ReferenceResolver $resolver, int $companyId, ?string $companyCurrency): void
    {
        $resolver->preload('products', array_map(
            static fn (array $record): ?int => isset($record['id']) ? (int) $record['id'] : null,
            $records,
        ));

        $rows = [];
        $now = CarbonImmutable::now();

        foreach ($records as $record) {
            $productId = $resolver->resolve('products', isset($record['id']) ? (int) $record['id'] : null);

            if ($productId === null) {
                // The product itself has not been mirrored yet. Skipped rather than guessed;
                // the next pass picks it up once the main step has written it.
                continue;
            }

            $rows[] = [
                'odoo_connection_id' => $this->connection->id,
                'product_id' => $productId,
                'company_id' => $companyId,
                'standard_price' => OdooValue::nullableDecimal($record['standard_price'] ?? null),
                // Written, and in the update list below, because a row without it cannot be
                // valued: `InventoryMetrics` used to read the amount from here and the currency
                // from `products.currency_code`, which is the SELLING currency of the product
                // and is set by the first company in the context. On a two-company,
                // two-currency estate that priced the second company's cost in the first
                // company's currency and then converted it again.
                'currency_code' => $companyCurrency,
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            $this->changed(MirrorWrite::put(
                'product_company_costs',
                $chunk,
                ['product_id', 'company_id'],
                ['standard_price', 'currency_code', 'synced_at', 'updated_at'],
            ));
        }

        $this->recordsWritten += count($rows);
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    private function writePage(Mapper $mapper, array $records, ReferenceResolver $resolver): void
    {
        $mapper->preload($records, $resolver);

        $rows = [];

        foreach ($records as $record) {
            try {
                $row = $mapper->map($record, $this->connection, $resolver);
            } catch (\Throwable $e) {
                // A record the mapper THREW on, which is a different fact from one it
                // declined. It used to be counted as skipped and logged and nothing else: the
                // only writer of `sync_errors` is recordError(), the catch blocks around the
                // whole step were the only callers, and so the one data-quality check that
                // reads that table saw nothing. The run reported `succeeded` with the record
                // missing from every figure, and the checkpoint moved past it.
                $this->recordsSkipped++;
                $this->recordsFailed++;
                $this->noteSkipped($record);
                $this->noteFailedFrom($record);

                if ($this->job !== null) {
                    $this->recordError(
                        $this->job,
                        $mapper->model(),
                        'mapping',
                        $e,
                        is_int($record['id'] ?? null) ? $record['id'] : null,
                    );
                }

                Log::channel(config('odoo.log_channel', 'stack'))->warning('sync.map_failed', [
                    'model' => $mapper->model(),
                    'odoo_id' => $record['id'] ?? null,
                    'error' => Redactor::string($e->getMessage()),
                ]);

                continue;
            }

            if ($row === null) {
                $this->recordsSkipped++;
                $this->noteSkipped($record);

                continue;
            }

            $rows[] = $row;
        }

        if ($rows === []) {
            return;
        }

        // Idempotent upsert on the external identity. Re-reading a record is harmless,
        // which is what makes the overlapping window safe.
        $uniqueBy = $mapper->uniqueBy();
        $update = array_values(array_diff(array_keys($rows[0]), [...$uniqueBy, 'created_at', ...self::SETTLED_LATER]));

        $byOdooId = $uniqueBy === ['odoo_connection_id', 'odoo_id'];

        foreach (array_chunk($rows, 500) as $chunk) {
            if ($byOdooId) {
                // Inserted versus updated, so a re-read is visibly a re-read and not new data.
                $existing = DB::table($mapper->table())
                    ->where('odoo_connection_id', $this->connection->id)
                    ->whereIn('odoo_id', array_column($chunk, 'odoo_id'))
                    ->count();
                $this->recordsUpdated += $existing;
                $this->recordsInserted += count($chunk) - $existing;
            }

            $this->changed($this->put($mapper->table(), $chunk, $uniqueBy, $update));
            $this->recordsWritten += count($chunk);
        }
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function noteSkipped(array $record): void
    {
        if (count($this->skippedSample) < self::SKIPPED_SAMPLE && is_int($record['id'] ?? null)) {
            $this->skippedSample[] = $record['id'];
        }
    }

    /**
     * Remember the earliest point the checkpoint may advance to.
     *
     * The walk is in `write_date` order, so the first record the mapper throws on is the
     * earliest; a later page cannot lower it. A record with no usable write_date pins the
     * cursor where it already was, which is the safe reading of "we do not know".
     *
     * @param  array<string, mixed>  $record
     */
    private function noteFailedFrom(array $record): void
    {
        $writeDate = $record['write_date'] ?? null;

        if (! is_string($writeDate) || $writeDate === '') {
            $this->failedFrom ??= '';

            return;
        }

        if ($this->failedFrom === null || ($this->failedFrom !== '' && $writeDate < $this->failedFrom)) {
            $this->failedFrom = $writeDate;
        }
    }

    /**
     * Publish the running counters on the job row, once per page, so the control centre can
     * show which model is being read and how far it has got while it is still running.
     */
    private function reportProgress(): void
    {
        if ($this->job === null) {
            return;
        }

        SyncJob::query()->whereKey($this->job->id)->update([
            'records_read' => $this->recordsRead,
            'records_written' => $this->recordsWritten,
            'records_skipped' => $this->recordsSkipped,
            'records_inserted' => $this->recordsInserted,
            'records_updated' => $this->recordsUpdated,
            'pages_processed' => $this->pagesProcessed,
            'api_calls' => $this->apiCalls,
            'progress_at' => CarbonImmutable::now(),
        ]);

        if ($this->job->sync_run_id !== null) {
            DB::table('sync_runs')->where('id', $this->job->sync_run_id)->update(['heartbeat_at' => CarbonImmutable::now()]);
        }
    }

    private function checkpoint(string $stepKey, string $model): SyncCheckpoint
    {
        return SyncCheckpoint::firstOrCreate(
            [
                'odoo_connection_id' => $this->connection->id,
                'step_key' => $stepKey,
                'company_id' => null,
            ],
            [
                'model' => $model,
                'backfill_complete' => false,
                'backfill_target_date' => CarbonImmutable::now()
                    ->subYears((int) config('odoo.backfill_years', 3))
                    ->toDateString(),
            ],
        );
    }

    /**
     * The domain for "everything this walk has not read yet", in Odoo's prefix notation.
     *
     * The cursor cannot name a position *inside* a second, so it names the second and the
     * records of it already consumed:
     *
     *   `write_date > S OR (write_date >= S AND id NOT IN consumed)`
     *
     * Odoo rewrites `> S` to `>= S + 1s` with the microseconds zeroed, so the first branch is
     * "every later second" and the second branch is "the whole of S, minus what we have". The
     * union is exactly the unread remainder, and it cannot slide under a concurrent write the
     * way an offset can.
     *
     * Past `resume_id_limit` ids in one second the list is no longer carried and the resume
     * degrades to `write_date >= S` with resumeOffset() skipping that second's consumed
     * prefix. That form is positional, so a record of S edited mid-walk can shift it; the
     * trade is deliberate, because a domain carrying tens of thousands of ids is its own
     * failure. Only a bulk write of more than `resume_id_limit` records inside one second
     * reaches it.
     *
     * @param  array{second:string, consumed:int, ids:list<int>}  $cursor
     * @return list<mixed>
     */
    private static function after(array $cursor): array
    {
        if (self::resumeOffset($cursor) > 0) {
            return [['write_date', '>=', $cursor['second']]];
        }

        return [
            '|',
            ['write_date', '>', $cursor['second']],
            '&',
            ['write_date', '>=', $cursor['second']],
            ['id', 'not in', $cursor['ids']],
        ];
    }

    /**
     * How many records of the boundary second the re-read has to skip, which is none unless
     * the cursor had to give up carrying that second's ids.
     *
     * @param  array{second:string, consumed:int, ids:list<int>}  $cursor
     */
    private static function resumeOffset(array $cursor): int
    {
        return $cursor['ids'] === [] ? $cursor['consumed'] : 0;
    }

    /**
     * Where to resume after this page: the second the page ended in, and the records of that
     * second this walk has now consumed.
     *
     * Odoo serialises `write_date` through DEFAULT_SERVER_DATETIME_FORMAT, so the value on the
     * wire is already truncated to the second; it never identifies a record within one. The
     * ids do, and they carry over from the previous cursor while the boundary second is the
     * same one — so a second spanning many pages accumulates, and a second that is left behind
     * is forgotten.
     *
     * @param  list<array<string, mixed>>  $records
     * @param  array{second:string, consumed:int, ids:list<int>}|null  $previous
     * @return array{second:string, consumed:int, ids:list<int>}|null
     */
    private static function cursorOf(array $records, ?array $previous): ?array
    {
        $last = $records[array_key_last($records)] ?? null;

        if (! is_array($last)) {
            return null;
        }

        $second = $last['write_date'] ?? null;

        if (! is_string($second) || $second === '' || ! is_int($last['id'] ?? null)) {
            return null;
        }

        $carry = $previous !== null && $previous['second'] === $second;
        $seen = $carry ? array_fill_keys($previous['ids'], true) : [];
        // Carried forward when the list was already dropped, so the count keeps growing even
        // though the ids no longer do.
        $dropped = $carry && $previous['ids'] === [] && $previous['consumed'] > 0;
        $consumed = $carry ? $previous['consumed'] : 0;

        foreach ($records as $record) {
            if (($record['write_date'] ?? null) !== $second || ! is_int($record['id'] ?? null)) {
                continue;
            }

            if (! $dropped && isset($seen[$record['id']])) {
                continue;
            }

            $consumed++;
            $seen[$record['id']] = true;
        }

        $limit = max(1, (int) config('odoo.resume_id_limit', self::RESUME_ID_LIMIT));

        return [
            'second' => $second,
            'consumed' => $consumed,
            // Dropped wholesale rather than truncated: a partial list would exclude some of
            // the second's consumed records and not others, which is neither form's contract.
            'ids' => $dropped || count($seen) > $limit ? [] : array_map(intval(...), array_keys($seen)),
        ];
    }

    /**
     * @return array{from:?CarbonImmutable, to:?CarbonImmutable}
     */
    private function window(SyncCheckpoint $checkpoint, string $mode, CarbonImmutable $runStartedAt): array
    {
        if ($mode === 'initial' || $mode === 'backfill' || $mode === 'reconcile') {
            // Read everything. The provider pages through it; the checkpoint is set to
            // "now" only once the whole pass has succeeded.
            return ['from' => null, 'to' => null];
        }

        $from = $checkpoint->cursor_write_date !== null
            ? CarbonImmutable::parse($checkpoint->cursor_write_date)
                ->subMinutes((int) config('odoo.overlap_minutes', 10))
            : null;

        // Closed at the top, at the moment this run began. Odoo keeps being written to
        // while we page: without this bound, a record edited mid-run has its write_date
        // moved to now, which takes it out of the stretch of the sort we have already
        // walked and into the stretch we have not. With the bound it simply falls outside
        // this run's window, and the next run — which starts an overlap before this run
        // began — reads it. The checkpoint is this run's start time for the same reason.
        return ['from' => $from, 'to' => $runStartedAt];
    }

    private function advanceCheckpoint(SyncCheckpoint $checkpoint, string $mode, CarbonImmutable $runStartedAt): void
    {
        if ($this->truncated) {
            // A truncated read proves nothing about the records it never reached. Moving the
            // cursor to this run's start would put every one of them behind the next
            // incremental window for good, so the cursor stays where it was and no
            // completeness flag is touched.
            $checkpoint->forceFill([
                'last_attempt_at' => CarbonImmutable::now(),
                'total_records' => $checkpoint->total_records + $this->recordsWritten,
            ])->save();

            return;
        }

        $full = in_array($mode, ['initial', 'backfill', 'reconcile'], true);

        if ($this->recordsFailed > 0) {
            // Records were read and could not be written. Advancing the cursor past them
            // would put them behind every future incremental window, so nothing would re-read
            // them until somebody ran a full pass by hand — which is how one malformed record
            // used to drop out of revenue for good.
            //
            // The cursor goes to the earliest failing record's own write_date instead: the
            // step keeps the ground it covered and the next window reaches back over the
            // failure. The failure is also counted against the step, which is what makes
            // RunOdooSyncCycle::isDue() back a deterministic failure off to the capability TTL
            // rather than re-reading the growing window every cadence interval.
            $held = $this->failedFrom !== null && $this->failedFrom !== ''
                ? CarbonImmutable::parse($this->failedFrom)
                : $checkpoint->cursor_write_date;

            $checkpoint->forceFill([
                'cursor_write_date' => $held,
                'last_attempt_at' => CarbonImmutable::now(),
                'consecutive_failures' => $checkpoint->consecutive_failures + 1,
                'last_failure_kind' => OdooErrorDiagnostics::DETERMINISTIC,
                'last_error_code' => 'mapping',
                'total_records' => $checkpoint->total_records + $this->recordsWritten,
                // No completeness is claimed for a pass that knows it dropped records, so the
                // alert engine keeps saying the mirror is not confirmed complete.
            ])->save();

            return;
        }

        // Read for the first time, and be it nothing: what was unknown is a figure now, or a nought.
        $first = $checkpoint->last_success_at === null;

        $checkpoint->forceFill([
            // Advance to when this run STARTED, not to now.
            //
            // Paging walks a window by offset while Odoo keeps being written to. A record
            // written at the start of a run, into a page the run has already walked past,
            // is not in this run's output. Advancing the cursor to the end of the run would
            // leave it outside the next run's window too, and the record would be lost for
            // good once the run outlasted the overlap margin — a 30-minute initial sync with
            // a 10-minute overlap loses 20 minutes of writes, silently.
            //
            // Anchoring on the start time means the next window always reaches back over
            // everything this run could have raced with. The cost is re-reading one run's
            // worth of records, and upserts are idempotent, so re-reading costs a write.
            'cursor_write_date' => $runStartedAt,
            'last_success_at' => CarbonImmutable::now(),
            'last_attempt_at' => CarbonImmutable::now(),
            'consecutive_failures' => 0,
            'last_failure_kind' => null,
            'last_error_code' => null,
            'total_records' => $checkpoint->total_records + $this->recordsWritten,
            // The nightly reading brings back every record too, so it ends a dataset's first reading as
            // well as an import does. Somebody who only waited would otherwise wait for a mode that
            // the schedule never uses.
            'backfill_complete' => $full ? true : $checkpoint->backfill_complete,
            // The last read that walked the WHOLE model, every page, from this provider. An
            // incremental run never sets it: a window of recent edits says nothing about
            // the history before it.
            'full_import_completed_at' => $full ? CarbonImmutable::now() : $checkpoint->full_import_completed_at,
            'full_import_provider' => $full ? $this->provider->name() : $checkpoint->full_import_provider,
            'full_import_mode' => $full ? $mode : $checkpoint->full_import_mode,
        ])->save();

        $this->changed((int) $first);

        $this->latchInitialSyncCompletion();
    }

    /**
     * Mark the connection's first full read as finished, once and for all.
     *
     * The alert engine has to know whether the mirror is still half-filled. It is a latch rather than a
     * live query because every new checkpoint starts with `backfill_complete = false`: asking "is any
     * step incomplete?" means that adding one model to the registry, long after go-live, reads as a
     * reinstall and silences every alert — the sync's own health warning included.
     *
     * Asked after a dataset was read, which shows that the account answers: a dataset that did not come
     * is then the dataset's own trouble, and holds up nothing but what rests on it.
     */
    private function latchInitialSyncCompletion(): void
    {
        if ($this->connection->initial_sync_completed_at !== null || ! FirstReading::hasEnded($this->connection)) {
            return;
        }

        $this->connection->forceFill([
            'initial_sync_completed_at' => CarbonImmutable::now(),
        ])->save();
    }

    /**
     * Count a failure against the step, and remember what kind it was.
     *
     * The checkpoint row is created if this is the step's first ever run, so a step that has
     * never once succeeded is still visible as failing — and as retryable — rather than
     * simply absent from the status screen.
     */
    private function bumpFailure(string $stepKey, string $kind, string $code): void
    {
        $step = MapperRegistry::step($stepKey);
        $checkpoint = $this->checkpoint($stepKey, $step['model'] ?? 'unknown');

        SyncCheckpoint::query()
            ->whereKey($checkpoint->id)
            ->update([
                'last_attempt_at' => CarbonImmutable::now(),
                'consecutive_failures' => DB::raw('consecutive_failures + 1'),
                'last_failure_kind' => $kind,
                'last_error_code' => mb_substr($code, 0, 48),
            ]);
    }

    /**
     * Whether repeating the same request could succeed.
     */
    private static function failureKind(OdooException $e): string
    {
        $declared = $e->context['retry'] ?? null;

        if (in_array($declared, [OdooErrorDiagnostics::DETERMINISTIC, OdooErrorDiagnostics::TRANSIENT], true)) {
            return $declared;
        }

        return $e->retryable ? OdooErrorDiagnostics::TRANSIENT : OdooErrorDiagnostics::DETERMINISTIC;
    }

    private function finish(SyncJob $job, string $status, float $startedAt, ?string $error = null, ?array $window = null): void
    {
        $job->forceFill([
            'status' => $status,
            'finished_at' => CarbonImmutable::now(),
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'records_read' => $this->recordsRead,
            'records_written' => $this->recordsWritten,
            'records_skipped' => $this->recordsSkipped,
            'records_removed' => $this->recordsRemoved,
            'records_restored' => $this->recordsRestored,
            // What the pass declined to retire, kept apart from what it did retire. Nought on
            // every ordinary pass; a figure here means the mirror still holds those records and
            // the removal is waiting on somebody's authorisation.
            'records_removal_refused' => $this->refusedToRemove,
            'records_inserted' => $this->recordsInserted,
            'records_updated' => $this->recordsUpdated,
            'pages_processed' => $this->pagesProcessed,
            'truncated' => $this->truncated,
            'skipped_sample' => $this->skippedSample === [] ? null : $this->skippedSample,
            'progress_at' => CarbonImmutable::now(),
            'api_calls' => $this->apiCalls,
            'window_start' => $window['from'] ?? null,
            'window_end' => $window['to'] ?? null,
            'error_summary' => $error !== null ? Redactor::string($error) : null,
            'stage' => $status === 'succeeded' ? null : $this->stage,
        ])->save();
    }

    private function recordError(SyncJob $job, string $model, string $code, \Throwable $e, ?int $odooId = null): void
    {
        SyncError::create([
            'sync_job_id' => $job->id,
            'odoo_connection_id' => $this->connection->id,
            'model' => $model,
            // Which record, when the failure was about one. The column has existed since
            // migration 2026_01_01_000900 and nothing wrote it, so every mapper failure was
            // recorded — once recorded at all — without saying which record it was about.
            'odoo_id' => $odooId,
            'severity' => in_array($code, ['permission', 'company_scope', 'auth'], true) ? 'critical' : 'error',
            'error_code' => mb_substr($code, 0, 48),
            'message' => Redactor::string($e->getMessage()),
            // The structured diagnosis — model, method, HTTP status, Odoo's exception type,
            // its sanitised message, the field it named — plus where in the step it happened
            // and whether repeating it could help. Never a raw response body or traceback.
            'context' => Redactor::array([
                ...($e instanceof OdooException ? $e->context : ['exception' => class_basename($e)]),
                'stage' => $this->stage,
                'retry' => $e instanceof OdooException ? self::failureKind($e) : OdooErrorDiagnostics::TRANSIENT,
            ]),
            'occurred_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * @return list<int>
     */
    private function companyOdooIds(): array
    {
        // Ordered, because Odoo resolves a company-dependent field against
        // `allowed_company_ids[0]`. Left to the database's own order, which company that is
        // can change between two runs of the same code — and with it the meaning of every
        // company-dependent value read in that pass.
        return Company::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('is_active', true)
            ->orderBy('odoo_id')
            ->pluck('odoo_id')
            ->map(intval(...))
            ->values()
            ->all();
    }

    public function stats(): array
    {
        return [
            'read' => $this->recordsRead,
            'written' => $this->recordsWritten,
            'skipped' => $this->recordsSkipped,
            'api_calls' => $this->apiCalls,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Support\Redactor;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncCompletenessCheck;
use App\Models\SyncJob;
use App\Models\SyncRun;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Read-only source-to-mirror verification: does the mirror hold what Odoo holds?
 *
 * For every sync step it asks Odoo to COUNT the records the step reads — the same model, the
 * same domain (an invoice step counts invoices, not journal entries; invoice lines count
 * product lines of invoices, not the whole ledger) and the same company scope the sync
 * passes — and compares that with the distinct rows the mirror holds for the step. Where the
 * counts differ and the model is small enough, it reads the ids themselves (`search_read` of
 * `id` only, paged) and names the records missing on either side.
 *
 * Nothing is written to Odoo and nothing in the mirror is changed. A count that could not be
 * obtained is reported as unverifiable, never as zero.
 */
final class CompletenessVerifier
{
    /** Above this many source records ids are not compared; counts only. */
    public const ID_LIMIT = 50_000;

    private const ID_PAGE = 2_000;

    private const SAMPLE = 25;

    public const STATES = [
        'complete',          // Odoo and the mirror agree
        'incomplete',        // the mirror lacks records Odoo has, after a full import
        'incremental_only',  // the mirror lacks records and no full live import was ever completed
        'diverged',          // the mirror holds records Odoo did not return (demo or deleted)
        'in_progress',       // a run is reading this step right now
        'failed',            // the step's last run failed
        'access_restricted', // Odoo refused the integration user
        'unavailable',       // the model is not installed on this database
        'unverifiable',      // the verification itself could not count this step
    ];

    public function __construct(
        private readonly OdooProvider $provider,
        private readonly OdooConnection $connection,
    ) {}

    /**
     * @param  list<string>|null  $stepKeys  null = every step
     * @return array{batch_id: string, rows: list<SyncCompletenessCheck>}
     */
    public function verify(?array $stepKeys = null, bool $compareIds = true, bool $perCompany = true): array
    {
        $batch = (string) Str::uuid();
        $rows = [];
        $discovery = new CapabilityDiscovery($this->provider, $this->connection);
        $companies = Company::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('is_active', true)
            ->orderBy('odoo_id')
            ->get(['id', 'odoo_id', 'name']);
        $companyOdooIds = $companies->pluck('odoo_id')->map(intval(...))->all();
        $liveSince = $this->provider->isDemo() ? null : DataSource::liveSince($this->connection);
        $running = $this->runningSteps();

        foreach (MapperRegistry::steps() as $step) {
            if ($stepKeys !== null && ! in_array($step['key'], $stepKeys, true)) {
                continue;
            }

            $table = app($step['mapper'])->table();
            $base = [
                'odoo_connection_id' => $this->connection->id,
                'batch_id' => $batch,
                'step_key' => $step['key'],
                'model' => $step['model'],
                'company_id' => null,
                'checked_at' => CarbonImmutable::now(),
            ];

            if (! Schema::hasColumn($table, 'odoo_id') || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                $rows[] = SyncCompletenessCheck::create([...$base, 'status' => 'unverifiable',
                    'note' => 'This table is keyed by a natural key, not the Odoo id, so it cannot be compared record by record.']);

                continue;
            }

            try {
                $capability = $discovery->ensure($step['model']);
            } catch (OdooException $e) {
                $refused = ModelRegistry::mayBeLeftOut($step['model']) ? 'unavailable' : 'access_restricted';
                $rows[] = SyncCompletenessCheck::create([...$base, 'status' => $e instanceof OdooPermissionException ? $refused : 'unverifiable',
                    'local_count' => $this->localCount($table), 'note' => Redactor::string(mb_substr($e->getMessage(), 0, 280))]);

                continue;
            }

            if (! $capability->available) {
                $rows[] = SyncCompletenessCheck::create([...$base, 'status' => 'unavailable', 'local_count' => $this->localCount($table),
                    'note' => 'The model is not installed on this Odoo database.']);

                continue;
            }

            if (! $capability->readable) {
                // What the account may do without is not there, rather than kept from it.
                $rows[] = SyncCompletenessCheck::create([...$base, 'local_count' => $this->localCount($table),
                    'status' => ModelRegistry::mayBeLeftOut($step['model']) ? 'unavailable' : 'access_restricted',
                    'note' => 'The integration user cannot read this model.']);

                continue;
            }

            if (ModelRegistry::mayBeLeftOut($step['model']) && $capability->obstacle() !== null) {
                $rows[] = SyncCompletenessCheck::create([...$base, 'status' => 'unavailable', 'local_count' => $this->localCount($table),
                    'note' => 'Odoo does not offer: '.implode(', ', $capability->requiredButMissing()).'.']);

                continue;
            }

            $domain = MapperRegistry::domainFor($step, $capability);
            $rows[] = $this->compare($base, $step, $table, $domain, $companyOdooIds, null, $compareIds, $liveSince, $running);

            // A model whose own company says something else than whose record it is (the company of
            // whoever attached a file) is compared as a whole only.
            $field = (ModelRegistry::get($step['model'])['company_field'] ?? null) === null
                ? null
                : ($capability->fields['company_id'] ?? null);
            $scalarCompany = is_array($field) && ($field['type'] ?? null) === 'many2one';

            if ($perCompany && $scalarCompany && $step['key'] !== 'companies' && Schema::hasColumn($table, 'company_id') && $companies->count() > 1) {
                foreach ($companies as $company) {
                    $rows[] = $this->compare(
                        [...$base, 'company_id' => $company->id],
                        $step,
                        $table,
                        [...$domain, ['company_id', '=', (int) $company->odoo_id]],
                        [(int) $company->odoo_id],
                        (int) $company->id,
                        $compareIds,
                        $liveSince,
                        $running,
                    );
                }
            }
        }

        return ['batch_id' => $batch, 'rows' => $rows];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array{key:string, model:string}  $step
     * @param  list<mixed>  $domain
     * @param  list<int>  $companyOdooIds
     * @param  list<string>  $running
     */
    private function compare(
        array $base,
        array $step,
        string $table,
        array $domain,
        array $companyOdooIds,
        ?int $localCompanyId,
        bool $compareIds,
        ?CarbonImmutable $liveSince,
        array $running,
    ): SyncCompletenessCheck {
        $local = $this->localQuery($table, $localCompanyId);
        $localCount = (clone $local)->count();
        $demoCount = $liveSince !== null && Schema::hasColumn($table, 'synced_at')
            ? (clone $local)->where('synced_at', '<', $liveSince)->count()
            : 0;

        try {
            $source = $this->provider->searchCount($step['model'], $domain, ['company_ids' => $companyOdooIds]);
        } catch (OdooPermissionException $e) {
            return SyncCompletenessCheck::create([...$base, 'status' => 'access_restricted', 'local_count' => $localCount, 'demo_count' => $demoCount,
                'note' => Redactor::string(mb_substr($e->getMessage(), 0, 280))]);
        } catch (OdooException $e) {
            return SyncCompletenessCheck::create([...$base, 'status' => 'unverifiable', 'local_count' => $localCount, 'demo_count' => $demoCount,
                'note' => Redactor::string(mb_substr($e->getMessage(), 0, 280))]);
        }

        $missing = null;
        $unexpected = null;
        $missingSample = null;
        $unexpectedSample = null;
        $idsCompared = false;

        if ($compareIds && $source <= self::ID_LIMIT && ($source !== $localCount || $demoCount > 0)) {
            try {
                $sourceIds = $this->sourceIds($step['model'], $domain, $companyOdooIds);
                $localIds = (clone $local)->pluck('odoo_id')->map(intval(...))->all();
                $missingIds = array_values(array_diff($sourceIds, $localIds));
                $unexpectedIds = array_values(array_diff($localIds, $sourceIds));
                sort($missingIds);
                sort($unexpectedIds);
                $missing = count($missingIds);
                $unexpected = count($unexpectedIds);
                $missingSample = array_slice($missingIds, 0, self::SAMPLE);
                $unexpectedSample = array_slice($unexpectedIds, 0, self::SAMPLE);
                $idsCompared = true;
            } catch (OdooException $e) {
                // Counts still stand; the id comparison is reported as not done.
            }
        }

        if (! $idsCompared) {
            $missing = max(0, $source - $localCount);
            $unexpected = max(0, $localCount - $source);
        }

        $checkpoint = SyncCheckpoint::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('step_key', $step['key'])
            ->whereNull('company_id')
            ->first();

        $status = self::classify(
            missing: $missing,
            unexpected: $unexpected,
            fullImport: $checkpoint?->full_import_completed_at !== null && $checkpoint->full_import_provider === $this->provider->name(),
            failing: ($checkpoint?->consecutive_failures ?? 0) > 0,
            running: in_array($step['key'], $running, true),
        );

        return SyncCompletenessCheck::create([
            ...$base,
            'status' => $status,
            'source_count' => $source,
            'local_count' => $localCount,
            'demo_count' => $demoCount,
            'missing_count' => $missing,
            'unexpected_count' => $unexpected,
            'ids_compared' => $idsCompared,
            'missing_sample' => $missingSample,
            'unexpected_sample' => $unexpectedSample,
            'note' => $this->note($idsCompared, $source, $demoCount),
        ]);
    }

    public static function classify(int $missing, int $unexpected, bool $fullImport, bool $failing, bool $running): string
    {
        if ($running) {
            return 'in_progress';
        }

        if ($failing) {
            return 'failed';
        }

        if ($missing > 0) {
            return $fullImport ? 'incomplete' : 'incremental_only';
        }

        if ($unexpected > 0) {
            return 'diverged';
        }

        return 'complete';
    }

    private function note(bool $idsCompared, int $source, int $demo): ?string
    {
        $notes = [];

        if (! $idsCompared && $source > self::ID_LIMIT) {
            $notes[] = 'Counts only: more than '.number_format(self::ID_LIMIT).' records, ids not compared.';
        }

        if ($demo > 0) {
            $notes[] = "{$demo} mirrored row(s) were last written before the switch to the live server (demo residue).";
        }

        return $notes === [] ? null : implode(' ', $notes);
    }

    /**
     * Every id Odoo returns for the domain, paged by id.
     *
     * @param  list<mixed>  $domain
     * @param  list<int>  $companyOdooIds
     * @return list<int>
     */
    private function sourceIds(string $model, array $domain, array $companyOdooIds): array
    {
        $ids = [];
        $after = 0;

        while (true) {
            $page = $this->provider->searchRead(
                $model,
                [...$domain, ['id', '>', $after]],
                ['id'],
                0,
                self::ID_PAGE,
                ['company_ids' => $companyOdooIds, 'order' => 'id asc'],
            );

            foreach ($page->records as $record) {
                if (is_int($record['id'] ?? null)) {
                    $ids[] = $record['id'];
                }
            }

            // Stop on an empty page, not a short one: a server may cap the page below the
            // limit asked for, and a short page is then not the last.
            if ($page->isEmpty()) {
                break;
            }

            $last = max(array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $page->records));

            if ($last <= $after) {
                break;
            }

            $after = $last;

            if (count($ids) > self::ID_LIMIT) {
                break;
            }
        }

        return array_values(array_unique($ids));
    }

    private function localQuery(string $table, ?int $companyId): Builder
    {
        return DB::table($table)
            ->where('odoo_connection_id', $this->connection->id)
            ->when(Schema::hasColumn($table, 'removed_at'), fn ($q) => $q->whereNull('removed_at'))
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId));
    }

    private function localCount(string $table): int
    {
        return $this->localQuery($table, null)->count();
    }

    /** @return list<string> */
    private function runningSteps(): array
    {
        return SyncJob::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('status', 'running')
            ->where('progress_at', '>=', CarbonImmutable::now()->subMinutes(SyncRun::STALE_AFTER_MINUTES))
            ->pluck('step_key')
            ->unique()
            ->values()
            ->all();
    }
}

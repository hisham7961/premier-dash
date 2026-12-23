<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\FirstReading;
use App\Domain\Notifications\WaitingAlerts;
use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Reconciliation\InvoiceLineRefresh;
use App\Domain\Sync\AccountHealth;
use App\Domain\Sync\CompletenessVerifier;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\SyncFailure;
use App\Http\Controllers\Controller;
use App\Http\Support\WaitingNotices;
use App\Jobs\RefreshOdooCapabilities;
use App\Jobs\RunOdooSyncCycle;
use App\Jobs\VerifySyncCompleteness;
use App\Models\Company;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncCompletenessCheck;
use App\Models\SyncError;
use App\Models\SyncJob;
use App\Models\SyncRun;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\Dispatcher as EventDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\UniqueJobSkipped;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Sync health, and the one button that starts a run by hand.
 *
 * "Stale" here means a step has not succeeded for three times its own interval — long enough
 * that a single slow run does not raise an alarm, short enough that a step which has quietly
 * stopped is visible within minutes rather than at the end of the day.
 */
final class SyncController extends Controller
{
    private const STALE_INTERVAL_MULTIPLIER = 3;

    public function __construct(private readonly AuditLogger $audit) {}

    public function status(Request $request): JsonResponse
    {
        $connection = $this->connection($request);
        $now = CarbonImmutable::now();

        // The connection is already in hand, so hand it to each checkpoint: `intervalSeconds()`
        // reads the account's cadence floor off it, and without this each row would fetch the
        // same connection again.
        $checkpoints = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->orderBy('step_key')
            ->get()
            ->each(fn (SyncCheckpoint $checkpoint) => $checkpoint->setRelation('connection', $connection));

        // The latest run of each step, so a model that failed is visibly failed even while an
        // older success still sits on its checkpoint.
        $latest = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('id', SyncJob::query()->selectRaw('max(id)')->where('odoo_connection_id', $connection->id)->groupBy('step_key'))
            ->get()
            ->keyBy('step_key');

        $unique = $this->uniqueCounts($connection);
        $capabilities = OdooCapability::query()
            ->where('odoo_connection_id', $connection->id)
            ->get(['model', 'available', 'readable'])
            ->keyBy('model');
        $notOffered = $this->notOffered($connection);

        $steps = $checkpoints->map(function (SyncCheckpoint $checkpoint) use ($now, $latest, $unique, $capabilities, $connection): array {
            $interval = $checkpoint->intervalSeconds();
            $age = $checkpoint->last_success_at === null
                ? null
                : (int) $checkpoint->last_success_at->diffInSeconds($now);

            return [
                'step_key' => $checkpoint->step_key,
                'model' => $checkpoint->model,
                'interval_seconds' => $interval,
                // Where that number came from, because three things can set it and an owner
                // asking "why is this still only checked every ten minutes?" deserves an answer
                // rather than a number.
                'interval_override_seconds' => $checkpoint->interval_seconds,
                'interval_source' => $this->intervalSource($checkpoint, $connection),
                'last_success_at' => $checkpoint->last_success_at?->toIso8601String(),
                'last_attempt_at' => $checkpoint->last_attempt_at?->toIso8601String(),
                'seconds_since_success' => $age,
                'state' => $this->stepState($checkpoint, $age, $interval),
                'consecutive_failures' => $checkpoint->consecutive_failures,
                'total_records' => $checkpoint->total_records,
                'cursor_write_date' => $checkpoint->cursor_write_date?->toIso8601String(),
                'backfill_complete' => $checkpoint->backfill_complete,
                'last_run_status' => $latest[$checkpoint->step_key]?->status ?? null,
                'last_run_stage' => $latest[$checkpoint->step_key]?->stage ?? null,
                'last_failure_kind' => $checkpoint->last_failure_kind,
                'last_error_code' => $checkpoint->last_error_code,
                // The same token, said in words: what it was, whether it will happen again
                // however many times it is tried, what to do about it, and the setup step that
                // answers it where the guided setup has one. A reader given `unsafe_host` and
                // nothing else learns that something called a host is unsafe.
                'last_failure' => $checkpoint->last_error_code === null
                    ? null
                    : SyncFailure::describe($checkpoint->last_error_code),
                // Distinct records the mirror holds for this step right now — NOT the
                // cumulative number of writes, which counts every re-read again.
                'unique_records' => $unique[$checkpoint->step_key] ?? null,
                'records_written_total' => $checkpoint->total_records,
                'full_import_completed_at' => $checkpoint->full_import_completed_at?->toIso8601String(),
                'full_import_provider' => $checkpoint->full_import_provider,
                'coverage' => $this->coverage($checkpoint, $connection, $latest[$checkpoint->step_key] ?? null, $capabilities),
                'last_run_skipped' => $latest[$checkpoint->step_key]?->records_skipped ?? null,
            ];
        })->all();

        $recent = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (SyncJob $job): array => [
                'id' => $job->id,
                'step_key' => $job->step_key,
                'mode' => $job->mode,
                'status' => $job->status,
                'started_at' => $job->started_at?->toIso8601String(),
                'finished_at' => $job->finished_at?->toIso8601String(),
                'duration_ms' => $job->duration_ms,
                'records_read' => $job->records_read,
                'records_written' => $job->records_written,
                'records_inserted' => $job->records_inserted,
                'records_updated' => $job->records_updated,
                'records_skipped' => $job->records_skipped,
                'skipped_sample' => $job->skipped_sample,
                'pages_processed' => $job->pages_processed,
                'truncated' => $job->truncated,
                'progress_at' => $job->progress_at?->toIso8601String(),
                'api_calls' => $job->api_calls,
                'error_summary' => $job->error_summary,
                'stage' => $job->stage,
                'provider' => $job->provider,
                'records_removal_refused' => $job->records_removal_refused,
            ])->all();

        $stale = array_values(array_filter($steps, static fn (array $s): bool => $s['state'] !== 'fresh'));

        /*
         * The newest failure's own three facts, which every category's advice points at.
         *
         * `the cause of this failure has not been classified — look at the sanitised message and
         * the stage beside this` was on the owner's screen with neither beside it. The message is
         * already redacted where it was stored, `exception` is a class basename and `stage` is one
         * of the runner's own words; none of the three can carry a credential or a record.
         */
        $newestError = SyncError::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereNull('resolved_at')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first();

        $health = AccountHealth::of($connection);

        return response()->json([
            'data' => [
                'connection' => [
                    'id' => $connection->id,
                    'name' => $connection->name,
                    'provider' => $connection->provider,
                    'is_active' => $connection->is_active,
                    'is_demo' => $connection->isMock(),
                    'health_state' => $health['state'],
                    'circuit_state' => $health['circuit_state'],
                    // What the last reading of this account met with, and until when it is left alone.
                    'health' => $health,
                    'read_only_verified' => $connection->isVerified(),
                    'api_key_days_remaining' => $connection->keyDaysRemaining(),
                ],
                // The accounts this reader may choose between here.
                'accounts' => OdooConnection::query()
                    ->whereIn('id', app(CompanyContext::class)->administeredConnectionIds())
                    ->orderBy('id')
                    ->get(['id', 'name', 'is_active'])
                    ->map(static fn (OdooConnection $one): array => $one->only(['id', 'name', 'is_active']))
                    ->all(),
                // Why a synchronisation asked for now would be refused, or null.
                'blocking' => $this->whatHoldsItUp($connection),
                'first_reading' => $this->firstReading($connection),
                'steps' => $steps,
                'not_offered' => $notOffered,
                'recent_jobs' => $recent,
                'active_run' => $this->presentRun(SyncRun::active($connection->id), $connection),
                'last_run' => $this->presentRun(
                    SyncRun::query()->where('odoo_connection_id', $connection->id)->whereNotIn('status', SyncRun::ACTIVE)->latest('id')->first(),
                    $connection,
                ),
                'historical_import' => $this->historicalImport($steps, $connection, $capabilities, array_column($notOffered, 'step_key')),
                'last_error' => $newestError === null ? null : [
                    'model' => $newestError->model,
                    'error_code' => $newestError->error_code,
                    'message' => $newestError->message,
                    'stage' => $newestError->context['stage'] ?? null,
                    'exception' => $newestError->context['exception'] ?? null,
                    'occurred_at' => $newestError->occurred_at?->toIso8601String(),
                ],
                'last_successful_sync_at' => collect($steps)->pluck('last_success_at')->filter()->max(),
            ],
            'meta' => [
                'registered_steps' => count(MapperRegistry::keys()),
                'stale_steps' => array_column($stale, 'step_key'),
                'failed_steps' => RunOdooSyncCycle::failedSteps($connection, MapperRegistry::keys()),
                'unresolved_errors' => SyncError::query()
                    ->where('odoo_connection_id', $connection->id)
                    ->whereNull('resolved_at')
                    ->count(),
                'overall' => $stale === [] ? 'healthy' : 'degraded',
                'stale_after_multiple' => self::STALE_INTERVAL_MULTIPLIER,
            ],
        ]);
    }

    /**
     * Queue a sync run. The work happens on the sync queue, one step at a time, exactly as the
     * scheduler would run it — this endpoint only decides when, never how.
     */
    /**
     * Set or clear one step's cadence on one account — the override `sync_checkpoints`
     * has carried, unwritten, since the first migration.
     *
     * The column was added as an "adaptive override", read by `SyncCheckpoint::intervalSeconds()`
     * and printed by `odoo:sync-status`, and nothing in the platform could set it. V3 §14 asks
     * for per-connection scheduling; until now the only way to have any was to edit the
     * database by hand.
     *
     * A null clears the override and returns the step to the per-model interval raised to the
     * account's floor. The floor itself is a property of the account, set on the connection,
     * not here: this endpoint is about one model on one account.
     */
    public function cadence(Request $request): JsonResponse
    {
        $connection = $this->connection($request);

        $data = $request->validate([
            'step_key' => ['required', 'string', Rule::in(MapperRegistry::keys())],
            // The 60-second lower bound is the tightest per-model interval there is. Below it
            // the platform would be asking Odoo for the same window over and over, which costs
            // the owner's API budget and returns the same rows.
            'interval_seconds' => ['present', 'nullable', 'integer', 'min:60', 'max:32767'],
        ]);

        $checkpoint = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', $data['step_key'])
            ->first();

        if ($checkpoint === null) {
            return response()->json([
                'error' => 'step_has_never_run',
                'message' => 'This step has no checkpoint on this connection yet. Run it once, then set its cadence.',
                'message_ar' => 'لا توجد نقطة تحقق لهذه الخطوة على هذا الاتصال بعد. شغّلها مرة واحدة ثم اضبط وتيرتها.',
            ], 422);
        }

        $previous = $checkpoint->interval_seconds;
        $checkpoint->forceFill(['interval_seconds' => $data['interval_seconds']])->save();
        $checkpoint->setRelation('connection', $connection);

        $this->audit->log('admin.sync_cadence_changed', $checkpoint, context: [
            'connection_id' => $connection->id,
            'step_key' => $checkpoint->step_key,
            'from' => $previous,
            'to' => $data['interval_seconds'],
        ]);

        return response()->json([
            'data' => [
                'step_key' => $checkpoint->step_key,
                'interval_override_seconds' => $checkpoint->interval_seconds,
                'interval_seconds' => $checkpoint->intervalSeconds(),
                'interval_source' => $this->intervalSource($checkpoint, $connection),
            ],
        ]);
    }

    /**
     * Which of the three opinions about this step's cadence actually decided it.
     *
     * `override` — this step, on this account, set by an administrator.
     * `connection_floor` — the account's "never more often than this", which is above the
     *   per-model interval and therefore the number in force.
     * `model` — the per-model interval from configuration, which is the normal answer.
     */
    private function intervalSource(SyncCheckpoint $checkpoint, OdooConnection $connection): string
    {
        if ($checkpoint->interval_seconds) {
            return 'override';
        }

        $intervals = (array) config('odoo.intervals', []);
        $model = (int) ($intervals[$checkpoint->model] ?? $intervals['default'] ?? 600);

        return (int) ($connection->min_sync_interval_seconds ?? 0) > $model ? 'connection_floor' : 'model';
    }

    public function run(Request $request): JsonResponse
    {
        $connection = $this->connection($request);

        $data = $request->validate([
            'steps' => ['sometimes', 'array'],
            'steps.*' => [Rule::in(MapperRegistry::keys())],
            // incremental: records Odoo changed since the last run.
            // initial: a full historical import — every record of every model, from the start.
            // backfill: the same full read, for steps whose history was never completed.
            // reconcile: a full read that also marks mirrored records Odoo no longer has.
            'mode' => ['sometimes', Rule::in(['incremental', 'initial', 'backfill', 'reconcile'])],
            'only_due' => ['sometimes', 'boolean'],
            // Re-run only the models whose last run failed or stopped part-way, each in the
            // mode it needs. Nothing that succeeded is re-read.
            'failed_only' => ['sometimes', 'boolean'],
            // The heavy modes read every record Odoo holds. Asked for explicitly, every time.
            'confirm' => ['sometimes', 'boolean'],
            // Authorise this run to retire a large share of a table. A reconciliation marks every
            // mirrored record Odoo did not return, and a read narrowed by a changed domain or a
            // permission looks exactly like a mass deletion from in here — so past a share of the
            // table the pass retires nothing until a person says to. This is that person saying so,
            // for this run only. Nothing is deleted and nothing is written to Odoo; a pass can be
            // put back with `odoo:mirror-repair`.
            'allow_large_removal' => ['sometimes', 'boolean'],
            // The number that person was shown. A pass that would retire clearly more is refused again.
            'at_most' => ['sometimes', 'integer', 'min:1', 'prohibited_unless:allow_large_removal,true'],
        ]);

        $mode = $data['mode'] ?? 'incremental';
        $failedOnly = (bool) ($data['failed_only'] ?? false);
        $allowLargeRemoval = (bool) ($data['allow_large_removal'] ?? false);

        // Only a reconciliation retires anything, so the authorisation is refused rather than
        // ignored anywhere else: silently accepting it on an incremental run would teach a caller
        // that sending it is harmless, and the next caller would send it with the mode that bites.
        if ($allowLargeRemoval && $mode !== 'reconcile') {
            return response()->json([
                'error' => 'not_a_reconciliation',
                'message' => 'Only a reconciliation retires mirrored records, so only a '
                    .'reconciliation can be authorised to retire a large share of a table.',
                'message_ar' => 'المطابقة وحدها هي التي تزيل السجلات المنسوخة، فلا يُؤذن لغيرها بإزالة جزء كبير من جدول.',
            ], 422);
        }

        if (! $failedOnly && $mode !== 'incremental' && ! ($data['confirm'] ?? false)) {
            return response()->json([
                'error' => 'confirmation_required',
                'message' => 'A full read of every model is heavy. Confirm it explicitly (confirm: true).',
                'message_ar' => 'القراءة الكاملة لكل الجداول ثقيلة. أكّد أنك تريدها.',
            ], 422);
        }

        // The same preflight the scheduler runs, answered here as a refusal rather than as thirty
        // failures. An owner who presses Sync on an account whose address nobody has approved gets
        // the step, the reason and the route that advances it — not a queued run, a green-looking
        // progress bar and thirty datasets reporting a host they have never heard of.
        if (($blocking = $this->whatHoldsItUp($connection)) !== null) {
            $say = static fn (string $locale): string => (string) trans('odoo.refused.setup_incomplete', [
                'account' => "\u{2068}{$connection->name}\u{2069}",
                'reason' => $blocking['reason_text'][$locale],
            ], $locale);

            return response()->json([
                'error' => 'setup_incomplete',
                'message' => $say('en'),
                'message_ar' => $say('ar'),
                'blocked_by_step' => $blocking['step'],
                'reason' => $blocking['reason'],
                'action' => $blocking['action'],
                'blocking' => $blocking,
                'setup' => OdooSetupGuide::for($connection),
            ], 422);
        }

        if (($busy = $this->busy($connection)) !== null) {
            return $busy;
        }

        $steps = $data['steps'] ?? null;

        if ($failedOnly) {
            $steps = RunOdooSyncCycle::failedSteps($connection, $steps ?? MapperRegistry::keys());

            if ($steps === []) {
                return response()->json([
                    'data' => ['queued' => false, 'steps' => []],
                    'meta' => ['note' => 'No model is in a failed or partial state. Nothing was queued.'],
                ]);
            }
        }

        $run = SyncRun::create([
            'odoo_connection_id' => $connection->id,
            'mode' => $failedOnly ? 'retry' : $mode,
            'scope' => $failedOnly ? 'failed' : ($steps === null ? 'all' : 'steps'),
            'steps' => $steps,
            'requested_by' => $request->user()?->id,
            'provider' => $connection->provider,
            'status' => 'queued',
        ]);

        $cycle = new RunOdooSyncCycle(
            connectionId: $connection->id,
            stepKeys: $steps,
            mode: $mode,
            onlyDue: $failedOnly ? false : ($data['only_due'] ?? ($mode === 'incremental')),
            failedOnly: $failedOnly,
            syncRunId: $run->id,
            largeRemovalAuthorised: $allowLargeRemoval,
            largeRemovalUpTo: isset($data['at_most']) ? (int) $data['at_most'] : null,
        );

        if (! $this->dispatched($cycle)) {
            return $this->lockHeld($connection, $run, $failedOnly ? 'retry' : $mode, $cycle->uniqueId());
        }

        if ($failedOnly) {
            $this->audit->log('admin.sync_retry_failed', $connection, context: ['steps' => $steps, 'run' => $run->id]);
        } else {
            $this->audit->log('admin.sync_triggered', $connection, context: [
                'steps' => $steps ?? 'all',
                'mode' => $mode,
                'run' => $run->id,
                // Who authorised a large removal, and when, is the record the owner's instruction
                // about historical repairs asks for. It is in the audit trail and not only in the
                // sync job, because the job says what happened and this says who asked for it.
                'large_removal_authorised' => $allowLargeRemoval,
                'at_most' => $data['at_most'] ?? null,
            ]);
        }

        return response()->json([
            'data' => ['queued' => true, 'run_id' => $run->id, 'steps' => $steps ?? []],
            'meta' => [
                'note' => match (true) {
                    $failedOnly => 'Queued a retry of the failed models only. Each one re-reads from Odoo; records already imported are kept, and a checkpoint moves only when its model succeeds.',
                    $mode === 'incremental' => 'Queued an incremental sync: records Odoo changed since the last run. This does not import older history.',
                    default => 'Queued a full read of every record. Records already imported are updated in place, never duplicated or deleted.',
                },
            ],
        ], 202);
    }

    /**
     * Re-read the field map of every model from Odoo (read-only).
     */
    public function discover(Request $request): JsonResponse
    {
        $connection = $this->connection($request);

        if (($busy = $this->busy($connection)) !== null) {
            return $busy;
        }

        $run = SyncRun::create([
            'odoo_connection_id' => $connection->id,
            'mode' => 'discovery',
            'scope' => 'all',
            'requested_by' => $request->user()?->id,
            'provider' => $connection->provider,
            'status' => 'queued',
        ]);

        CapabilityDiscovery::invalidate($connection);

        $job = new RefreshOdooCapabilities($connection->id, $run->id);

        if (! $this->dispatched($job)) {
            return $this->lockHeld($connection, $run, 'discovery', $job->uniqueId());
        }

        $this->audit->log('admin.sync_discovery_refreshed', $connection, context: ['run' => $run->id]);

        return response()->json([
            'data' => ['queued' => true, 'run_id' => $run->id],
            'meta' => ['note' => 'Queued: every model\'s field map will be re-read from Odoo. Nothing is written to Odoo.'],
        ], 202);
    }

    /**
     * Queue the read-only source-to-mirror verification.
     */
    public function verify(Request $request): JsonResponse
    {
        $connection = $this->connection($request);

        $data = $request->validate([
            'steps' => ['sometimes', 'array'],
            'steps.*' => [Rule::in(MapperRegistry::keys())],
            'confirm' => ['required', 'accepted'],
        ]);

        if (($busy = $this->busy($connection)) !== null) {
            return $busy;
        }

        $run = SyncRun::create([
            'odoo_connection_id' => $connection->id,
            'mode' => 'verify',
            'scope' => isset($data['steps']) ? 'steps' : 'all',
            'steps' => $data['steps'] ?? null,
            'requested_by' => $request->user()?->id,
            'provider' => $connection->provider,
            'status' => 'queued',
        ]);

        $job = new VerifySyncCompleteness($connection->id, $data['steps'] ?? null, $run->id);

        if (! $this->dispatched($job)) {
            return $this->lockHeld($connection, $run, 'verify', $job->uniqueId());
        }

        $this->audit->log('admin.sync_verification_requested', $connection, context: ['run' => $run->id]);

        return response()->json([
            'data' => ['queued' => true, 'run_id' => $run->id],
            'meta' => ['note' => 'Queued a read-only comparison of Odoo with the mirror. Odoo is only counted and read, never written.'],
        ], 202);
    }

    /** Whether the invoice lines are known well enough to count units, and what settles it if not. */
    public function invoiceLines(Request $request): JsonResponse
    {
        $now = InvoiceLineRefresh::of($this->connection($request));

        // The page is about the account. Its companies are for the person at the server.
        unset($now['companies']);

        return response()->json(['data' => $now]);
    }

    /**
     * The latest verification, one row per step (and per company where compared).
     */
    public function completeness(Request $request): JsonResponse
    {
        $connection = $this->connection($request);

        $batch = SyncCompletenessCheck::query()
            ->where('odoo_connection_id', $connection->id)
            ->latest('id')
            ->value('batch_id');

        $rows = $batch === null ? collect() : SyncCompletenessCheck::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('batch_id', $batch)
            ->orderBy('id')
            ->get();

        /*
         * Named within the reader's grant, not outside it. This read dropped every global
         * scope, so the completeness table printed the names of companies in accounts the
         * reader holds nothing in — no figures and no documents, but a list of who the owner
         * trades as, which is not this screen's to give away. A row whose company the reader
         * may not name keeps its row and its counts and loses only the name; the map below is
         * already consulted with a `?? null` fallback for exactly that case.
         *
         * The grant rather than the selection, for the same reason `connection()` uses it.
         */
        $companies = Company::query()
            ->whereIn('id', $rows->pluck('company_id')->filter()->unique())
            ->whereIn('id', app(CompanyContext::class)->nameableCompanyIds())
            ->pluck('name', 'id');

        return response()->json([
            'data' => $rows->map(fn (SyncCompletenessCheck $r): array => [
                'step_key' => $r->step_key,
                'model' => $r->model,
                'company_id' => $r->company_id,
                'company_name' => $r->company_id === null ? null : ($companies[$r->company_id] ?? null),
                'status' => $r->status,
                'source_count' => $r->source_count,
                'local_count' => $r->local_count,
                'demo_count' => $r->demo_count,
                'missing_count' => $r->missing_count,
                'unexpected_count' => $r->unexpected_count,
                'ids_compared' => $r->ids_compared,
                'missing_sample' => $r->missing_sample,
                'unexpected_sample' => $r->unexpected_sample,
                'note' => $r->note,
            ])->values()->all(),
            'meta' => [
                'batch_id' => $batch,
                'checked_at' => $rows->first()?->checked_at?->toIso8601String(),
                'complete' => $batch !== null && $rows->whereNull('company_id')->every(
                    fn (SyncCompletenessCheck $r): bool => in_array($r->status, ['complete', 'unavailable'], true)
                ),
                'states' => CompletenessVerifier::STATES,
            ],
        ]);
    }

    /**
     * A 409 if something is already reading this connection, so two runs never interleave.
     */
    private function busy(OdooConnection $connection): ?JsonResponse
    {
        $active = SyncRun::active($connection->id);

        $runningJob = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('status', 'running')
            ->where('progress_at', '>=', CarbonImmutable::now()->subMinutes(SyncRun::STALE_AFTER_MINUTES))
            ->latest('id')
            ->first();

        if ($active === null && $runningJob === null) {
            return null;
        }

        return response()->json([
            'error' => 'sync_in_progress',
            'message' => 'A synchronisation is already running for this connection. Wait for it to finish.',
            'message_ar' => 'توجد مزامنة قيد التنفيذ لهذا الاتصال. انتظر حتى تنتهي.',
            'meta' => [
                'run_id' => $active?->id,
                'mode' => $active?->mode,
                'current_step' => $active?->current_step ?? $runningJob?->step_key,
            ],
        ], 409);
    }

    /**
     * Dispatch a unique sync job, and report whether the queue actually took it.
     *
     * `PendingDispatch::shouldDispatch()` (vendor/.../Foundation/Bus/PendingDispatch.php:202-224)
     * drops a `ShouldBeUnique` job whose lock is already held: nothing is thrown and nothing is
     * returned, so `Job::dispatch(...)` as a bare statement cannot tell a queued job from a
     * discarded one. The framework does announce it, on `UniqueJobSkipped`, which is what this
     * listens for — the same event `RunOdooSyncCycle::watchForDroppedChainLinks()` watches on the
     * worker side, for the same drop one link further on.
     *
     * The listener is matched on the job object itself, so a listener left behind by an earlier
     * dispatch in the same request cannot answer for this one.
     */
    private function dispatched(object $job): bool
    {
        $dropped = false;

        app(EventDispatcher::class)->listen(
            UniqueJobSkipped::class,
            static function (UniqueJobSkipped $event) use ($job, &$dropped): void {
                if ($event->job === $job) {
                    $dropped = true;
                }
            },
        );

        dispatch($job);

        return ! $dropped;
    }

    /**
     * 409 for a trigger whose job was dropped, and no record that it ran.
     *
     * Answering 202 `queued: true` here was the defect: the owner was told their run was queued,
     * the audit entry said so, nothing was running, and the `SyncRun` row — which is what
     * {@see busy()} reads — then refused every later sync, discovery and verification on the
     * connection until the 45-minute stale sweep closed a run that never started. So the row goes
     * with the dispatch that did not happen, the audit entry is not written at all, and the
     * answer names the lock. The lock itself expires on its own: every one of these jobs declares
     * `uniqueFor()` (see `tests/Architecture/UniqueJobExpiryTest.php`).
     */
    private function lockHeld(OdooConnection $connection, SyncRun $run, string $mode, string $uniqueId): JsonResponse
    {
        $run->delete();

        Log::channel('odoo')->warning('sync.trigger_not_queued', [
            'odoo_connection_id' => $connection->id,
            'mode' => $mode,
            'unique_id' => $uniqueId,
            'reason' => 'The unique lock for this job was already held, so the dispatch was '
                .'dropped. No run was recorded and nothing was queued.',
        ]);

        return response()->json([
            'error' => 'sync_lock_held',
            'message' => 'A previous run of this job still holds its lock on this connection, so '
                .'nothing was queued. The lock expires on its own; try again shortly.',
            'message_ar' => 'ما زال تشغيل سابق لهذه المهمة يحجز هذا الاتصال، فلم يُضف شيء إلى قائمة الانتظار. ينتهي الحجز وحده. حاول مرة أخرى بعد قليل.',
            'meta' => [
                'mode' => $mode,
                'unique_id' => $uniqueId,
            ],
        ], 409);
    }

    public function errors(Request $request): JsonResponse
    {
        $connection = $this->connection($request);

        $errors = SyncError::query()
            ->where('odoo_connection_id', $connection->id)
            ->when(! $request->boolean('include_resolved'), fn ($q) => $q->whereNull('resolved_at'))
            ->when($request->filled('severity'), fn ($q) => $q->where('severity', $request->string('severity')->value()))
            ->when($request->filled('model'), fn ($q) => $q->where('model', $request->string('model')->value()))
            ->orderByDesc('occurred_at')
            /*
             * Clamped at both ends. `min(..., 200)` bounded only the top, and
             * `Illuminate\Database\Query\Builder::limit()` applies its argument only `if ($value
             * >= 0)` — so `per_page=-1` removed the LIMIT clause altogether and returned every
             * unresolved error for the connection in one response, with `meta.per_page: -1` and a
             * `last_page` of one row each for the client to render. `sync_errors` is pruned by
             * nothing time-based, so that table grows without bound.
             */
            ->paginate(perPage: max(1, min($request->integer('per_page', 50), 200)));

        return response()->json([
            'data' => collect($errors->items())->map(fn (SyncError $error): array => [
                'id' => $error->id,
                'sync_job_id' => $error->sync_job_id,
                'model' => $error->model,
                'odoo_id' => $error->odoo_id,
                'severity' => $error->severity,
                'error_code' => $error->error_code,
                'message' => $error->message,
                'context' => $error->context,
                'occurred_at' => $error->occurred_at?->toIso8601String(),
                'resolved_at' => $error->resolved_at?->toIso8601String(),
            ])->all(),
            'meta' => [
                'total' => $errors->total(),
                'per_page' => $errors->perPage(),
                'current_page' => $errors->currentPage(),
                'last_page' => $errors->lastPage(),
            ],
        ]);
    }

    /**
     * Acknowledge errors that have been looked at, so the count reflects what still needs
     * attention rather than everything that has ever gone wrong.
     */
    public function resolveErrors(Request $request): JsonResponse
    {
        $connection = $this->connection($request);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $count = SyncError::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('id', $data['ids'])
            ->whereNull('resolved_at')
            ->update(['resolved_at' => CarbonImmutable::now()]);

        $this->audit->log('admin.sync_errors_acknowledged', $connection, context: ['count' => $count]);

        return response()->json(['data' => ['resolved' => $count]]);
    }

    /**
     * The account this request is about, and only if the reader administers it.
     *
     * `connection_id` was always accepted here and was always resolved with a bare lookup, so
     * `admin.view_sync_health` reached every connected account's synchronisation health —
     * including accounts the reader holds no company in. That was reachable through the API
     * from the day the parameter existed; it became reachable from the screen the day the
     * account became a picker rather than a hardcoded 1, which is why it is closed now.
     *
     * The test is who ADMINISTERS the account, not what the reader currently has selected
     * and not what the owner has chosen to show: somebody administering two accounts does not
     * stop administering the second because they narrowed the dashboard to a company in the
     * first, and a brand-new account that has mirrored no company yet is precisely the one
     * whose sync health somebody needs to read. See `CompanyContext::administeredConnectionIds()`.
     *
     * 404, not 403: a reader who may not administer an account should not learn from the
     * status code that it exists.
     */
    private function connection(Request $request): OdooConnection
    {
        $context = app(CompanyContext::class);

        if (! $request->filled('connection_id')) {
            /*
             * No account named: the first one that is being read, of those this reader administers. A
             * reader holding every administrative permission and no company at all is a real
             * configuration here, and `CompanyContext::accountsKnownTo()` gives them the first of all.
             */
            return OdooConnection::query()
                ->whereIn('id', $context->administeredConnectionIds())
                ->orderByDesc('is_active')
                ->orderBy('id')
                ->firstOrFail();
        }

        $connection = OdooConnection::query()->findOrFail($request->integer('connection_id'));

        abort_unless($context->administersConnection($connection->id), 404);

        return $connection;
    }

    /**
     * The step a synchronisation of this account waits for, in the words of its setup.
     *
     * @return array{step: string, reason: string, action: ?string, step_title: array{en: string, ar: string}, reason_text: array{en: string, ar: string}}|null
     */
    private function whatHoldsItUp(OdooConnection $connection): ?array
    {
        $open = OdooSetupGuide::blockingSynchronisation($connection);

        return $open === null ? null : [
            'step' => $open['key'],
            'reason' => $open['reason'],
            'action' => $open['action'],
            ...OdooSetupGuide::inWords($open['key'], $open['reason']),
        ];
    }

    /**
     * Where the first reading of this account stands, and which alerts wait because of it.
     *
     * @return array<string, mixed>
     */
    private function firstReading(OdooConnection $connection): array
    {
        $companies = Company::query()->where('odoo_connection_id', $connection->id)->pluck('id')->all();

        return [
            ...FirstReading::of($connection),
            'waiting_alerts' => WaitingNotices::named(WaitingAlerts::now()->typesFor($companies)),
        ];
    }

    /**
     * Distinct mirrored records per step: rows the mirror holds for this connection that
     * Odoo has not been seen to remove.
     *
     * @return array<string, int>
     */
    private function uniqueCounts(OdooConnection $connection): array
    {
        $out = [];

        foreach (MapperRegistry::steps() as $step) {
            $table = app($step['mapper'])->table();

            if (! Schema::hasColumn($table, 'odoo_connection_id') || ! Schema::hasColumn($table, 'odoo_id')) {
                continue;
            }

            $out[$step['key']] = DB::table($table)
                ->where('odoo_connection_id', $connection->id)
                ->when(Schema::hasColumn($table, 'removed_at'), fn ($q) => $q->whereNull('removed_at'))
                ->count();
        }

        return $out;
    }

    /**
     * What the mirror can honestly claim about one step's history.
     *
     *  - unavailable / access_restricted: Odoo will not give us this model.
     *  - in_progress: a run is reading it now.
     *  - failed: its latest run failed.
     *  - full_import_complete: a full read of the whole model finished, from this provider.
     *  - incremental_only: it has synced, but only recent changes; no complete historical
     *    read from this provider is recorded.
     *  - never_synced.
     *
     * @param  Collection<string, OdooCapability>  $capabilities
     */
    private function coverage(SyncCheckpoint $checkpoint, OdooConnection $connection, ?SyncJob $latest, $capabilities): string
    {
        $capability = $capabilities[$checkpoint->model] ?? null;

        return match (true) {
            $capability !== null && ! $capability->available => 'unavailable',
            $capability !== null && ! $capability->readable => 'access_restricted',
            $latest?->status === 'running' && $latest->progress_at?->gt(CarbonImmutable::now()->subMinutes(SyncRun::STALE_AFTER_MINUTES)) => 'in_progress',
            $checkpoint->consecutive_failures > 0 => 'failed',
            $checkpoint->full_import_completed_at !== null && $checkpoint->full_import_provider === $connection->provider => 'full_import_complete',
            $checkpoint->last_success_at !== null => 'incremental_only',
            default => 'never_synced',
        };
    }

    /**
     * The datasets this account does without, and why. None of them is a fault.
     *
     * @return list<array{step_key: string, model: string, reason: string, checked_at: ?string}>
     */
    private function notOffered(OdooConnection $connection): array
    {
        $asked = OdooCapability::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('model', array_filter(array_column(MapperRegistry::steps(), 'model'), ModelRegistry::mayBeAbsent(...)))
            ->get()
            ->keyBy('model');

        $out = [];

        foreach (MapperRegistry::steps() as $step) {
            $reason = $asked->get($step['model'])?->obstacle();

            if (ModelRegistry::doesWithout($step['model'], $reason)) {
                $out[] = [
                    'step_key' => $step['key'],
                    'model' => $step['model'],
                    'reason' => $reason,
                    'checked_at' => $asked[$step['model']]->probed_at?->toIso8601String(),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @param  list<string>  $notOffered  steps this account does without
     * @return array<string, mixed>
     */
    private function historicalImport(array $steps, OdooConnection $connection, $capabilities, array $notOffered): array
    {
        $byKey = collect($steps)->keyBy('step_key');
        $applicable = 0;
        $complete = 0;
        $pending = [];

        foreach (MapperRegistry::steps() as $step) {
            $key = $step['key'];
            $capability = $capabilities[$step['model']] ?? null;
            // A model that is not installed has no checkpoint at all (its step is skipped
            // before one is made), and nothing to import.
            $coverage = $byKey[$key]['coverage'] ?? ($capability !== null && ! $capability->available ? 'unavailable' : 'never_synced');

            if ($coverage === 'unavailable' || in_array($key, $notOffered, true)) {
                continue;
            }

            $applicable++;

            if ($coverage === 'full_import_complete') {
                $complete++;
            } else {
                $pending[] = $key;
            }
        }

        return [
            'complete' => $applicable > 0 && $complete === $applicable,
            'steps_complete' => $complete,
            'steps_applicable' => $applicable,
            'steps_pending' => $pending,
            'completed_at' => $applicable > 0 && $complete === $applicable
                ? collect($steps)->pluck('full_import_completed_at')->filter()->max()
                : null,
            'provider' => $connection->provider,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentRun(?SyncRun $run, OdooConnection $connection): ?array
    {
        if ($run === null) {
            return null;
        }

        $current = SyncJob::query()
            ->where('sync_run_id', $run->id)
            ->latest('id')
            ->first();

        $totals = SyncJob::query()
            ->where('sync_run_id', $run->id)
            ->selectRaw('COALESCE(SUM(records_read),0) as read, COALESCE(SUM(records_inserted),0) as inserted, COALESCE(SUM(records_updated),0) as updated, COALESCE(SUM(records_skipped),0) as skipped, COALESCE(SUM(pages_processed),0) as pages')
            ->first();

        $blocked = $run->blocked_by_step !== null && $run->blocked_reason !== null
            ? OdooSetupGuide::inWords($run->blocked_by_step, $run->blocked_reason)
            : null;

        return [
            'id' => $run->id,
            'mode' => $run->mode,
            'scope' => $run->scope,
            'status' => $run->status,
            'current_step' => $run->current_step,
            'steps_total' => $run->steps_total,
            'steps_done' => $run->steps_done,
            'steps_failed' => $run->steps_failed,
            'started_at' => $run->started_at?->toIso8601String(),
            'heartbeat_at' => $run->heartbeat_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'records_read' => (int) ($totals->read ?? 0),
            'records_inserted' => (int) ($totals->inserted ?? 0),
            'records_updated' => (int) ($totals->updated ?? 0),
            'records_skipped' => (int) ($totals->skipped ?? 0),
            'pages_processed' => (int) ($totals->pages ?? 0),
            /*
             * Processed is not succeeded, and this is where the two were conflated.
             *
             * `steps_done` counts the steps that finished, failures included — which is the right
             * measure of progress through a queue and the wrong thing to draw a bar from on its
             * own. A run in which all thirty datasets failed reported thirty of thirty done, and
             * the owner read a full bar on an account that had imported nothing.
             *
             * So the run says how many of those actually succeeded, as its own figure, and says
             * whether anything at all came across. A client that draws `steps_done` now has
             * `steps_succeeded` beside it and no excuse.
             */
            'steps_succeeded' => max(0, (int) $run->steps_done - (int) $run->steps_failed),
            'anything_synchronised' => ((int) ($totals->inserted ?? 0) + (int) ($totals->updated ?? 0)) > 0,
            // Why it never began, where it never began. Null on every run that ran.
            //
            // The key and the sentence both: the key is what a client turns into the button that
            // advances the step, and the sentence is written here rather than at the client because
            // a client composing it would be a second place to keep the Arabic in step with the
            // step it describes.
            //
            // Both languages, not the reader's. This payload is read by two clients and is cached
            // and re-read; a sentence resolved against whichever locale the request carried would
            // be the wrong one as soon as either happened, and `last_failure` below already
            // travels both ways for the same reason.
            'blocked_by_step' => $run->blocked_by_step,
            'blocked_reason' => $run->blocked_reason,
            'blocked_by_step_title' => $blocked['step_title'] ?? null,
            'blocked_reason_text' => $blocked['reason_text'] ?? null,
            'current_job' => $current === null ? null : [
                'step_key' => $current->step_key,
                'model' => $current->model,
                'status' => $current->status,
                'pages_processed' => $current->pages_processed,
                'records_read' => $current->records_read,
            ],
        ];
    }

    private function stepState(SyncCheckpoint $checkpoint, ?int $age, int $interval): string
    {
        if ($checkpoint->last_success_at === null) {
            return 'never_synced';
        }

        // One failure is enough: a model whose latest run failed is not fresh, whatever an
        // earlier success says. Its data is the last good read, and is labelled as such.
        if ($checkpoint->consecutive_failures > 0) {
            return 'failing';
        }

        return $age !== null && $age > $interval * self::STALE_INTERVAL_MULTIPLIER ? 'stale' : 'fresh';
    }
}

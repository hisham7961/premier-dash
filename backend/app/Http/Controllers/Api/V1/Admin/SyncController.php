<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Sync\MapperRegistry;
use App\Http\Controllers\Controller;
use App\Jobs\RunOdooSyncCycle;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

        $checkpoints = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->orderBy('step_key')
            ->get();

        // The latest run of each step, so a model that failed is visibly failed even while an
        // older success still sits on its checkpoint.
        $latest = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('id', SyncJob::query()->selectRaw('max(id)')->where('odoo_connection_id', $connection->id)->groupBy('step_key'))
            ->get()
            ->keyBy('step_key');

        $steps = $checkpoints->map(function (SyncCheckpoint $checkpoint) use ($now, $latest): array {
            $interval = $checkpoint->intervalSeconds();
            $age = $checkpoint->last_success_at === null
                ? null
                : (int) $checkpoint->last_success_at->diffInSeconds($now);

            return [
                'step_key' => $checkpoint->step_key,
                'model' => $checkpoint->model,
                'interval_seconds' => $interval,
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
                'api_calls' => $job->api_calls,
                'error_summary' => $job->error_summary,
                'stage' => $job->stage,
                'provider' => $job->provider,
            ])->all();

        $stale = array_values(array_filter($steps, static fn (array $s): bool => $s['state'] !== 'fresh'));

        return response()->json([
            'data' => [
                'connection' => [
                    'id' => $connection->id,
                    'name' => $connection->name,
                    'provider' => $connection->provider,
                    'is_demo' => $connection->isMock(),
                    'health_state' => $connection->health_state,
                    'circuit_state' => $connection->circuit_state,
                    'read_only_verified' => $connection->isVerified(),
                    'api_key_days_remaining' => $connection->keyDaysRemaining(),
                ],
                'steps' => $steps,
                'recent_jobs' => $recent,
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
    public function run(Request $request): JsonResponse
    {
        $connection = $this->connection($request);

        $data = $request->validate([
            'steps' => ['sometimes', 'array'],
            'steps.*' => [Rule::in(MapperRegistry::keys())],
            'mode' => ['sometimes', Rule::in(['incremental', 'initial'])],
            'only_due' => ['sometimes', 'boolean'],
            // Re-run only the models whose last run failed or stopped part-way, each in the
            // mode it needs. Nothing that succeeded is re-read.
            'failed_only' => ['sometimes', 'boolean'],
        ]);

        $mode = $data['mode'] ?? 'incremental';
        $failedOnly = (bool) ($data['failed_only'] ?? false);

        if ($failedOnly) {
            $retry = RunOdooSyncCycle::failedSteps($connection, $data['steps'] ?? MapperRegistry::keys());

            if ($retry === []) {
                return response()->json([
                    'data' => ['queued' => false, 'steps' => []],
                    'meta' => ['note' => 'No model is in a failed or partial state. Nothing was queued.'],
                ]);
            }

            RunOdooSyncCycle::dispatch(
                connectionId: $connection->id,
                stepKeys: $retry,
                mode: $mode,
                onlyDue: false,
                failedOnly: true,
            );

            $this->audit->log('admin.sync_retry_failed', $connection, context: ['steps' => $retry]);

            return response()->json([
                'data' => ['queued' => true, 'steps' => $retry],
                'meta' => [
                    'note' => 'Queued a retry of the failed models only. Each one re-reads from Odoo; records already imported are kept, and a checkpoint moves only when its model succeeds.',
                ],
            ], 202);
        }

        // An initial run re-reads history from the beginning. It is safe — every write is an
        // upsert keyed on the Odoo id — but it is heavy, so it is never the default.
        RunOdooSyncCycle::dispatch(
            connectionId: $connection->id,
            stepKeys: $data['steps'] ?? null,
            mode: $mode,
            onlyDue: $data['only_due'] ?? ($mode === 'incremental'),
        );

        $this->audit->log('admin.sync_triggered', $connection, context: [
            'steps' => $data['steps'] ?? 'all',
            'mode' => $mode,
        ]);

        return response()->json([
            'data' => ['queued' => true],
            'meta' => [
                'note' => 'Queued on the sync queue. Only one cycle for this connection runs at a time, so a second request while one is running is ignored rather than doubled.',
            ],
        ], 202);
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
            ->paginate(perPage: min($request->integer('per_page', 50), 200));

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

    private function connection(Request $request): OdooConnection
    {
        return $request->filled('connection_id')
            ? OdooConnection::query()->findOrFail($request->integer('connection_id'))
            : OdooConnection::query()->where('is_active', true)->orderBy('id')->firstOrFail();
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

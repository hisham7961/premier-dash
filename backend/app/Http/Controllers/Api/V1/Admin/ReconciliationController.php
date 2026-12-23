<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Reconciliation\ComparisonNote;
use App\Domain\Reconciliation\DiscrepancyReport;
use App\Domain\Reconciliation\FinancialMeasure;
use App\Domain\Reconciliation\FinancialReconciler;
use App\Http\Controllers\Controller;
use App\Jobs\ReconcileOdooFinancials;
use App\Models\OdooConnection;
use App\Models\ReconciliationCheck;
use App\Models\ReconciliationRun;
use App\Models\SyncRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * V3 §31's financial reconciliation: start one, read the last one, export its discrepancies.
 *
 * The structural half of §31 lives on the sync endpoints (`sync/verify`, `sync/completeness`) and
 * compares records and ids. This is the financial half, and the separation is deliberate: §31 warns
 * against claiming financial reconciliation because row counts matched, and two endpoints that
 * cannot be confused for one another is the clearest way to keep that straight.
 *
 * Starting a run is a write-shaped action behind `admin.run_sync` even though it writes nothing to
 * Odoo, because it spends the owner's Odoo capacity. Reading one is behind `admin.view_sync_health`.
 * The export is scoped to the reader's own companies, so it cannot become the way round the company
 * boundary. The tax charged is one of the figures compared: whether it agrees is the administrator's
 * business, and how much it is takes the permissions on amounts of tax.
 */
final class ReconciliationController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyContext $companies,
    ) {}

    /**
     * Queue a bounded, resumable comparison. Odoo is aggregated, never written.
     */
    public function run(Request $request): JsonResponse
    {
        $connection = $this->connection($request);

        $data = $request->validate([
            'measures' => ['sometimes', 'array'],
            'measures.*' => [Rule::in(FinancialMeasure::keys())],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'confirm' => ['required', 'accepted'],
        ]);

        $open = ReconciliationRun::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('state', ReconciliationRun::RUNNING)
            ->latest('id')
            ->first();

        if ($open !== null) {
            return response()->json([
                'error' => 'reconciliation_in_progress',
                'message' => 'A reconciliation is already running for this connection. Wait for it '
                    .'to finish: it resumes where it stopped rather than starting again.',
                'message_ar' => 'توجد مطابقة قيد التنفيذ لهذا الاتصال. انتظر حتى تنتهي، فهي تكمل من حيث توقفت ولا تبدأ من جديد.',
                'meta' => [
                    'run_id' => $open->id,
                    'units_done' => $open->units_done,
                    'units_total' => $open->units_total,
                ],
            ], 409);
        }

        if (SyncRun::active($connection->id) !== null) {
            return response()->json([
                'error' => 'sync_in_progress',
                'message' => 'A synchronisation is running for this connection. A reconciliation '
                    .'started now would compare a mirror that is being written to.',
                'message_ar' => 'توجد مزامنة قيد التنفيذ لهذا الاتصال. والمطابقة التي تبدأ الآن تقارن بيانات ما زالت تُكتب.',
            ], 409);
        }

        // Planning is arithmetic over dates: no Odoo client is built here, and none is needed
        // until the job runs on the connection's own lane.
        $run = FinancialReconciler::plan(
            $connection,
            $data['measures'] ?? null,
            $data['from'] ?? null,
            $data['to'] ?? null,
            $request->user()?->id,
        );

        ReconcileOdooFinancials::dispatch($connection->id, $run->id);
        $this->audit->log('admin.reconciliation_requested', $connection, context: [
            'run' => $run->id,
            'units' => $run->units_total,
        ]);

        return response()->json([
            'data' => [
                'queued' => true,
                'run_id' => $run->id,
                'batch_id' => $run->batch_id,
                'units_total' => $run->units_total,
                'from' => $run->from_date,
                'to' => $run->to_date,
            ],
            'meta' => [
                'note' => 'Queued a read-only financial comparison. Each pass makes at most '
                    .FinancialReconciler::BUDGET.' aggregate reads against Odoo and then saves its '
                    .'place, so an interrupted run resumes rather than restarting. Nothing is '
                    .'written to Odoo.',
            ],
        ], 202);
    }

    /**
     * The latest comparison, one row per measure, company, currency and period.
     */
    public function show(Request $request): JsonResponse
    {
        $connection = $this->connection($request);
        // The middleware's scope, read rather than resolved again. A second resolve() here would
        // intersect with the reader's grants but skip ScopeSelection, and so skip §8's permission
        // to combine companies — a reader holding `admin.view_sync_health` and nothing else could
        // name two companies in the payload and be shown both. `?companies=` is the one spelling.
        $companyIds = $this->companies->ids();

        $run = ReconciliationRun::query()
            ->where('odoo_connection_id', $connection->id)
            ->latest('id')
            ->first();

        if ($run === null) {
            return response()->json([
                'data' => ['run' => null, 'rows' => [], 'summary' => $this->summary([])],
                'meta' => [
                    'note' => 'No financial reconciliation has been run against this connection. '
                        .'Nothing has been compared, which is not the same as agreement.',
                    'note_ar' => 'لم تُجرَ أي مقارنة مالية لهذا الحساب بعد. ولا يعني ذلك أن الأرقام متطابقة.',
                ],
            ]);
        }

        $rows = $companyIds === [] ? collect() : ReconciliationCheck::query()
            ->where('batch_id', $run->batch_id)
            ->whereIn('company_id', $companyIds)
            ->orderBy('measure')
            ->orderBy('company_id')
            ->orderBy('period_start')
            ->get();
        $lacks = self::lacksForTax($request);
        $amount = static fn (ReconciliationCheck $row, mixed $value): mixed => $lacks !== null && $row->measure === FinancialMeasure::TAXES ? null : $value;

        return response()->json([
            'data' => [
                'run' => [
                    'id' => $run->id,
                    'batch_id' => $run->batch_id,
                    'state' => $run->state,
                    'units_done' => $run->units_done,
                    'units_total' => $run->units_total,
                    'passes' => $run->passes,
                    'source_reads' => $run->source_reads,
                    'from' => $run->from_date,
                    'to' => $run->to_date,
                    'started_at' => $run->started_at?->toIso8601String(),
                    'finished_at' => $run->finished_at?->toIso8601String(),
                    'note' => $run->note,
                    'note_said' => $run->state === ReconciliationRun::STOPPED ? ComparisonNote::said([ComparisonNote::SWITCHED_OFF]) : null,
                ],
                'summary' => $this->summary($rows->all()),
                'measures' => array_map(
                    static fn (array $measure): array => [
                        'key' => $measure['key'],
                        'label' => $measure['label'],
                        'label_ar' => $measure['label_ar'],
                        'model' => $measure['model'],
                        'kind' => $measure['kind'],
                        'unit' => $measure['unit'],
                    ],
                    array_values(FinancialMeasure::all()),
                ),
                'rows' => $rows->map(static fn (ReconciliationCheck $row): array => [
                    'measure' => $row->measure,
                    'company_id' => $row->company_id,
                    'currency' => $row->currency_code,
                    'period_start' => $row->period_start,
                    'period_end' => $row->period_end,
                    'status' => $row->status,
                    'odoo_value' => $amount($row, $row->source_value),
                    'mirror_value' => $amount($row, $row->local_value),
                    'difference' => $amount($row, $row->difference),
                    'withheld_because' => $row->measure === FinancialMeasure::TAXES ? MissingPermission::field($lacks, $request->user()) : null,
                    'tolerance' => $row->tolerance,
                    'odoo_records' => $row->source_records,
                    'mirror_records' => $row->local_records,
                    // `note` is the English prose, which the CSV export carries unchanged for an
                    // auditor reading it outside this application. `note_said` is the same reason
                    // in both languages, so an Arabic screen does not print an English paragraph
                    // on the one row a reader needed to understand.
                    'note' => $row->note,
                    'note_said' => ComparisonNote::said((array) ($row->note_keys ?? [])),
                ])->all(),
            ],
            'meta' => [
                'note' => 'Both figures are recorded as each side reported them. Neither is '
                    .'adjusted to meet the other, and nothing in Odoo is changed to make a '
                    .'comparison pass. A status of "agrees" means the two aggregates matched to '
                    .'within the currency\'s smallest unit over the window asked, and no more.',
                'note_ar' => 'الرقمان مسجّلان كما أبلغ بهما كل طرف. لا يُعدَّل أحدهما ليوافق '
                    .'الآخر، ولا يُغيَّر شيء في أودو لتنجح مقارنة. وحالة «يتطابقان» تعني أن '
                    .'المجموعَين تطابقا في حدود أصغر وحدة من وحدات العملة خلال المدة المطلوبة، '
                    .'لا أكثر.',
            ],
        ]);
    }

    /**
     * §31's exportable discrepancy report, as CSV, scoped to the reader's own companies.
     */
    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $connection = $this->connection($request);
        // Same scope as `show`, from the same place and for the same reason: an export is the
        // surface §27 names first, so it reads the resolved scope and never a second spelling of
        // it.
        $companyIds = $this->companies->ids();

        $run = ReconciliationRun::query()
            ->where('odoo_connection_id', $connection->id)
            ->when($request->filled('run_id'), fn ($q) => $q->where('id', $request->integer('run_id')))
            ->latest('id')
            ->first();

        if ($run === null) {
            return response()->json([
                'error' => 'no_reconciliation',
                'message' => 'No financial reconciliation has been run against this connection yet.',
                'message_ar' => 'لم تُجرَ لهذا الاتصال أي مطابقة مالية بعد.',
            ], 404);
        }

        $this->audit->log('admin.reconciliation_exported', $connection, context: [
            'run' => $run->id,
            'companies' => count($companyIds),
        ]);

        $filename = 'reconciliation-'.$connection->id.'-'.$run->id.'.csv';
        $lacks = self::lacksForTax($request);
        $withheld = $lacks === null ? null : MissingPermission::leftOut($lacks)[0];

        return response()->streamDownload(function () use ($run, $companyIds, $withheld): void {
            $handle = fopen('php://output', 'w');

            foreach (DiscrepancyReport::rows($run, $companyIds, $withheld) as $row) {
                fputcsv($handle, $row, escape: '');
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * How many comparisons landed in each status, which is the only aggregate this endpoint gives.
     *
     * @param  list<ReconciliationCheck>  $rows
     * @return array<string, int>
     */
    private function summary(array $rows): array
    {
        $summary = array_fill_keys(FinancialReconciler::STATUSES, 0);

        foreach ($rows as $row) {
            if (array_key_exists($row->status, $summary)) {
                $summary[$row->status]++;
            }
        }

        return $summary;
    }

    /** The first permission this reader lacks for amounts of tax, and in the file for taking them away as well. */
    private static function lacksForTax(Request $request): ?string
    {
        return $request->user()?->missingForFiguresOf(Permissions::FINANCE_VIEW_TAX);
    }

    private function connection(Request $request): OdooConnection
    {
        return $request->filled('connection_id')
            ? OdooConnection::query()->findOrFail($request->integer('connection_id'))
            : OdooConnection::query()->where('is_active', true)->orderBy('id')->firstOrFail();
    }
}

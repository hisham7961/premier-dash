<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Reporting\Definition\ReportAvailability;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Controller;
use App\Http\Support\RequestedRange;
use App\Models\Company;
use App\Models\Currency;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportController extends Controller
{
    public function __construct(
        private readonly CompanyContext $companies,
        private readonly AuditLogger $audit,
    ) {}

    /** What this caller may export. */
    public function index(Request $request): JsonResponse
    {
        $reports = [];
        $availability = app(ReportAvailability::class);
        $user = $request->user();

        // One catalogue for the screen and the file. An export offered here that the Reports
        // Centre does not list, or the other way round, is how the two drift apart.
        foreach (ReportCatalogue::permitted($user) as $report) {
            $check = $availability->check($report->requires);

            $reports[] = [
                'key' => $report->id,
                'name' => $report->label,
                'name_ar' => $report->labelAr,
                'description' => $report->description,
                'description_ar' => $report->descriptionAr,
                'category' => $report->category,
                'formats' => $report->formats,
                'available' => $check['available'],
                'unavailable_reason' => $check['reason'],
                'unavailable_reason_ar' => $check['reason_ar'],
                'includes_sensitive_columns' => $report->sensitivePermission === null
                    ? null
                    : $user->hasPermission($report->sensitivePermission),
            ];
        }

        $recent = ReportExport::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (ReportExport $export): array => $this->present($export, $user))
            ->all();

        return response()->json([
            'data' => ['reports' => $reports, 'recent' => $recent],
            'meta' => [
                'retention_hours' => (int) config('premier.exports.retention_hours', 48),
                'max_rows' => (int) config('premier.exports.max_rows', 100000),
                'note' => 'A download link expires after the retention period. The record of the export is kept after the file is gone.',
            ],
        ]);
    }

    public function store(Request $request, ReportRunner $runner): JsonResponse
    {
        // An export has to cover the same days as the figure it was run from, so it takes a
        // preset by name and resolves it here rather than trusting a client's arithmetic
        // (ARC-05). Explicit dates still work, and win nothing: `range` is resolved onto them.
        RequestedRange::resolve($request);

        $data = $request->validate([
            'report' => ['required', Rule::in(ReportCatalogue::ids())],
            'format' => ['required', Rule::in(ReportDefinition::FORMATS)],
            ...RequestedRange::rules(),
            'currency' => ['sometimes', ...Currency::codeRules()],
            // How the reader wants it built. `auto` is the answer in almost every case; the
            // other two exist so a client can insist, and so the queued path is reachable in
            // a test without a five-year range.
            'mode' => ['sometimes', Rule::in(['auto', 'sync', 'async'])],
        ]);

        $report = ReportCatalogue::get($data['report']);

        // The route requires reports.export; this checks the caller may see the subject matter
        // as well. Permission to export is not permission to export everything.
        if (! $report->permits($request->user())) {
            return response()->json([
                'error' => 'not_permitted',
                'message' => 'Your role does not include the figures in this report.',
            ], 403);
        }

        if ($this->companies->isEmpty()) {
            return response()->json([
                'error' => 'no_companies',
                'message' => 'You have not been granted access to any company.',
            ], 403);
        }

        $filters = array_filter([
            'from' => isset($data['from']) ? CarbonImmutable::parse($data['from'])->toDateString() : null,
            'to' => isset($data['to']) ? CarbonImmutable::parse($data['to'])->toDateString() : null,
            'currency' => isset($data['currency']) ? mb_strtoupper($data['currency']) : null,
            // Recorded so the audit row says which companies the file actually covered, not
            // just which report was run.
            'companies' => $this->companies->ids(),
        ], static fn ($value): bool => $value !== null);

        if ($data['format'] === 'pdf' && ReportWriter::browser() === null) {
            // A capability this server has not got, not a report that went wrong. Saying so
            // by name lets the app offer the formats that do work instead of asking the
            // owner to try again at something that will never succeed.
            return response()->json([
                'error' => 'pdf_unavailable',
                // @redaction-exempt — a fixed sentence this application writes about its
                // own missing capability. It carries no external input.
                'message' => (new MissingPdfBrowser)->getMessage(),
                'formats' => array_values(array_diff($report->formats, ['pdf'])),
            ], 503);
        }

        if ($this->shouldQueue((string) ($data['mode'] ?? 'auto'), $filters)) {
            // Handed to a worker, then given a few seconds to finish anyway: an idle worker
            // picks the job up at once, and a report that takes half a second should not
            // make the reader poll for it. If it is still going, 202 and the row to watch.
            $export = $this->awaitBriefly($runner->queue($request->user(), $data['report'], $data['format'], $filters));

            return response()->json(
                ['data' => $this->present($export, $request->user())],
                $export->status === ReportExport::COMPLETED ? 201 : 202,
            );
        }

        $export = $runner->run(
            $request->user(),
            $data['report'],
            $data['format'],
            $filters,
            ReportMeta::build($filters, app()->getLocale()),
        );

        return response()->json(['data' => $this->present($export, $request->user())], 201);
    }

    /** One queued report, for a client watching its progress. */
    public function show(Request $request, int $export): JsonResponse
    {
        $row = ReportExport::query()->find($export);

        if ($row === null || $row->user_id !== $request->user()->id) {
            return response()->json(['error' => 'not_found'], 404);
        }

        return response()->json(['data' => $this->present($row, $request->user())]);
    }

    /**
     * Ask a report that is still being built to stop.
     *
     * Recorded, not performed: the worker reads the request between two chunks of rows, which
     * is the only place a streaming aggregate can be interrupted without leaving a partial
     * file behind. So the answer says the request was accepted, never that the work has
     * already ended — the client watches the row for that.
     */
    public function cancel(Request $request, int $export): JsonResponse
    {
        $row = ReportExport::query()->find($export);

        if ($row === null || $row->user_id !== $request->user()->id) {
            return response()->json(['error' => 'not_found'], 404);
        }

        if (! in_array($row->status, ReportExport::IN_FLIGHT, true)) {
            return response()->json([
                'error' => 'not_running',
                'status' => $row->status,
                'message' => 'This report has already finished.',
            ], 409);
        }

        if ($row->cancel_requested_at === null) {
            $row->forceFill(['cancel_requested_at' => CarbonImmutable::now()])->save();

            $this->audit->log('export.cancel_requested', $row, context: ['report' => $row->report_key]);
        }

        return response()->json(['data' => $this->present($row->fresh(), $request->user())], 202);
    }

    /**
     * Whether this export belongs on the queue rather than inside the request.
     *
     * `sync` and `async` are the reader insisting. `auto` asks two questions: is there a
     * worker to hand it to at all — with the sync queue driver there is not, and a job
     * dispatched on it runs in this very request — and is the range long enough that waiting
     * for it is a gateway timeout waiting to happen. A quarter finishes inside the request;
     * five years of invoice lines does not.
     *
     * @param  array<string, mixed>  $filters
     */
    private function shouldQueue(string $mode, array $filters): bool
    {
        if ($mode !== 'auto') {
            return $mode === 'async';
        }

        if (config('queue.default') === 'sync') {
            return false;
        }

        if (! isset($filters['from'], $filters['to'])) {
            // No range at all means everything there is, which is the longest range of all.
            return true;
        }

        $days = CarbonImmutable::parse((string) $filters['from'])
            ->diffInDays(CarbonImmutable::parse((string) $filters['to']), absolute: true);

        return $days > (int) config('premier.exports.inline_days', 93);
    }

    /**
     * Wait a little for a queued export, then answer whatever is true at that moment.
     *
     * Polling the row rather than the queue: the worker is the only thing that knows, and it
     * says so by writing the row. The wait is capped well below any proxy's patience.
     */
    private function awaitBriefly(ReportExport $export): ReportExport
    {
        $deadline = microtime(true) + max(0, (int) config('premier.exports.inline_wait_seconds', 3));

        while (microtime(true) < $deadline) {
            usleep(200_000);

            $fresh = $export->fresh();

            if ($fresh === null || ! in_array($fresh->status, ReportExport::IN_FLIGHT, true)) {
                return $fresh ?? $export;
            }
        }

        return $export->fresh() ?? $export;
    }

    /**
     * Download by token.
     *
     * The token is the authorisation: it is unguessable, single-purpose and expires. The owning
     * user is checked as well, so a leaked token alone is not enough.
     */
    public function download(Request $request, string $token): StreamedResponse|JsonResponse
    {
        $export = ReportExport::query()->where('download_token', $token)->first();

        if ($export === null || $export->user_id !== $request->user()->id) {
            return response()->json(['error' => 'not_found'], 404);
        }

        // A file is not a licence. The row records the companies the export actually covered
        // and the report it came from; both are re-checked here against the access the reader
        // holds *now*, not the access they held when the file was written. Without this the
        // 48-hour retention window doubles as a window in which revoked access still pays out:
        // *"if company access is revoked, prevent the user from recovering restricted data
        // through old conversations, summaries, attachments, embeddings, cached responses, or
        // reports."* The conversation path has always done this; this one did not.
        if (($reason = $this->noLongerPermitted($export, $request->user())) !== null) {
            return response()->json([
                'error' => $reason,
                'message' => $reason === 'company_revoked'
                    ? 'This file covers a company you no longer have access to.'
                    : 'Your role no longer includes the figures in this report.',
            ], 403);
        }

        if ($export->status !== ReportExport::COMPLETED || $export->file_path === null) {
            return response()->json([
                'error' => 'not_ready',
                'status' => $export->status,
                'message' => $export->error ?? 'The file is not ready.',
            ], 409);
        }

        if ($export->expires_at !== null && $export->expires_at->isPast()) {
            return response()->json([
                'error' => 'expired',
                'message' => 'This download has expired. Run the report again.',
            ], 410);
        }

        $disk = Storage::disk((string) config('premier.exports.disk', 'local'));

        if (! $disk->exists($export->file_path)) {
            return response()->json([
                'error' => 'file_missing',
                'message' => 'The file is no longer in storage. Run the report again.',
            ], 410);
        }

        $this->audit->log('export.downloaded', $export, context: [
            'report' => $export->report_key,
            'format' => $export->format,
        ]);

        $filename = $export->report_key.'-'.$export->created_at?->format('Y-m-d').'.'.$export->format;

        return $disk->download($export->file_path, $filename, [
            'Content-Type' => match ($export->format) {
                'csv' => 'text/csv; charset=utf-8',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'pdf' => 'application/pdf',
                default => 'application/octet-stream',
            },
        ]);
    }

    /**
     * Why this reader may no longer have this file, or null if they still may.
     *
     * Two questions, because access can be withdrawn in two ways. The companies: the file
     * covers a fixed set, recorded when it was written, and every one of them must still be in
     * the reader's scope — the same all-or-nothing rule `AiMessage::stillReadableBy()` applies
     * to a stored turn, for the same reason, since a file cannot be partially handed over.
     * And the report: a role that no longer includes the subject matter no longer includes a
     * file made of it. A report key the catalogue has since dropped is treated as withdrawn
     * rather than permitted, because nothing left can say who may read it.
     *
     * A view the reader assembled themselves is not in the catalogue and never will be, so it
     * is judged on what it actually asked for: the metrics recorded on its own audit row, each
     * re-checked through the registry that refused or allowed them when the file was written.
     */
    private function noLongerPermitted(ReportExport $export, User $user): ?string
    {
        $covered = array_map(intval(...), (array) ($export->filters['companies'] ?? []));

        if (array_diff($covered, $this->companies->ids()) !== []) {
            return 'company_revoked';
        }

        if ($export->report_key === ReportRunner::AD_HOC) {
            return $this->stillReadsItsOwnFigures($export, $user) ? null : 'not_permitted';
        }

        if (! ReportCatalogue::has($export->report_key)) {
            return 'not_permitted';
        }

        return ReportCatalogue::get($export->report_key)->permits($user) ? null : 'not_permitted';
    }

    /**
     * Whether a self-assembled view's reader may still see every figure in it.
     *
     * The question the screen asked is on the row — *"which figures left the building"* — so
     * this asks the registry the same question again, including the components of any ratio,
     * which is what `readableBy()` is for. A catalogue report leaves out a column the reader
     * may no longer see, because the catalogue chose that column and not them; a view they
     * built themselves is theirs entirely, so a figure they have lost withdraws the file.
     *
     * A row whose query has gone, or that names no metric at all, is treated as withdrawn: a
     * file whose contents cannot be described cannot be authorised either. The sort needs no
     * separate check — `AnalyticsQuery` refuses a sort that is not among the metrics asked
     * for, and the recorded sort may be `change:revenue` or `label`, neither of which is a
     * registry id.
     */
    private function stillReadsItsOwnFigures(ReportExport $export, User $user): bool
    {
        if (! $user->hasPermission(Permissions::REPORTS_EXPORT)) {
            return false;
        }

        $query = $export->filters['query'] ?? null;

        if (! is_array($query)) {
            return false;
        }

        $asked = array_values(array_filter(
            (array) ($query['metrics'] ?? []),
            static fn (mixed $id): bool => is_string($id) && $id !== '',
        ));

        return $asked !== [] && MetricRegistry::readableBy($user, $asked) === $asked;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ReportExport $export, User $user): array
    {
        $revoked = $this->noLongerPermitted($export, $user);

        return [
            'id' => $export->id,
            'report' => $export->report_key,
            'format' => $export->format,
            'status' => $export->status,
            'row_count' => $export->row_count,
            // What a client watching a queued report draws: how far it has got, whether a
            // stop has been asked for, and how long it has been waiting as against running.
            'progress_rows' => $export->progress_rows,
            'cancel_requested' => $export->cancel_requested_at !== null,
            'queued_at' => $export->queued_at?->toIso8601String(),
            'started_at' => $export->started_at?->toIso8601String(),
            'completed_at' => $export->completed_at?->toIso8601String(),
            'attempts' => $export->attempts,
            'file_size' => $export->file_size,
            'filters' => $export->filters,
            'error' => $export->error,
            'expires_at' => $export->expires_at?->toIso8601String(),
            'created_at' => $export->created_at?->toIso8601String(),
            // No link for a file this reader may no longer have: the list is what the client
            // draws its download buttons from, and a button that answers 403 teaches the
            // reader that the application is broken rather than that their access changed.
            // `download()` enforces it regardless — this only stops the offer being made.
            'download_url' => $export->status === ReportExport::COMPLETED && $revoked === null
                ? url('/api/v1/exports/download/'.$export->download_token)
                : null,
            'revoked' => $revoked,
        ];
    }
}

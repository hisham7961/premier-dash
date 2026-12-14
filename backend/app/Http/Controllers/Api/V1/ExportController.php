<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Reporting\Definition\ReportAvailability;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Controller;
use App\Http\Support\RequestedRange;
use App\Models\Company;
use App\Models\ReportExport;
use App\Models\SyncCheckpoint;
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
            ->map(fn (ReportExport $export): array => $this->present($export))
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
            'currency' => ['sometimes', 'string', 'size:3'],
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

        $export = $runner->run($request->user(), $data['report'], $data['format'], $filters, [
            'locale' => app()->getLocale(),
            'period' => isset($filters['from']) || isset($filters['to'])
                ? ($filters['from'] ?? '…').' → '.($filters['to'] ?? '…')
                : null,
            'companies' => Company::query()
                ->whereIn('id', $this->companies->ids())
                ->get()
                ->map(fn (Company $c): string => $c->displayName())
                ->implode(', '),
            'currency' => $filters['currency'] ?? null,
            'generated' => CarbonImmutable::now()
                ->timezone((string) config('premier.business_timezone', 'Asia/Kuwait'))
                ->format('Y-m-d H:i'),
            // When the mirrored data behind the file was last refreshed from Odoo. Without
            // it, a file made ten minutes after a failed sync looks exactly like one made
            // ten minutes after a good one.
            'synced' => $this->syncedAt(),
        ]);

        return response()->json(['data' => $this->present($export)], 201);
    }

    /**
     * When the data behind an export was last pulled from Odoo, in business time.
     *
     * Null when nothing has synced yet, which the provenance block then simply omits rather
     * than printing a date that would be a guess.
     */
    private function syncedAt(): ?string
    {
        $last = SyncCheckpoint::query()->max('last_success_at');

        return $last === null
            ? null
            : CarbonImmutable::parse($last)
                ->timezone((string) config('premier.business_timezone', 'Asia/Kuwait'))
                ->format('Y-m-d H:i');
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

        if ($export->status !== 'completed' || $export->file_path === null) {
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
     * @return array<string, mixed>
     */
    private function present(ReportExport $export): array
    {
        return [
            'id' => $export->id,
            'report' => $export->report_key,
            'format' => $export->format,
            'status' => $export->status,
            'row_count' => $export->row_count,
            'file_size' => $export->file_size,
            'filters' => $export->filters,
            'error' => $export->error,
            'expires_at' => $export->expires_at?->toIso8601String(),
            'created_at' => $export->created_at?->toIso8601String(),
            'download_url' => $export->status === 'completed'
                ? url('/api/v1/exports/download/'.$export->download_token)
                : null,
        ];
    }
}

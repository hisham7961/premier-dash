<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Reporting\Definition\ReportAvailability;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\ExportNames;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Reporting\StoppedExport;
use App\Domain\Support\ArtifactClass;
use App\Http\Controllers\Concerns\SendsExportedFiles;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRunRequest;
use App\Http\Support\RequestedRange;
use App\Models\Company;
use App\Models\Currency;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportController extends Controller
{
    use SendsExportedFiles;

    /**
     * The ad-hoc views that are not engine questions, and what their own route demands.
     *
     * Keyed by the `view` each surface records on the export row. The values are the figure
     * permissions on that surface's export route — `reports.export` is on all four and is
     * checked separately in {@see self::stillReadsItsOwnFigures()}.
     *
     * @var array<string, list<string>>
     */
    private const AD_HOC_VIEW_PERMISSIONS = [
        'transfer_pricing_workpaper' => [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW],
        'what_if_scenarios' => [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_SIMULATIONS],
        'budget_variance' => [Permissions::TARGETS_VIEW],
        'reorder' => [Permissions::INVENTORY_VIEW],
        'audit_findings' => [Permissions::LEGAL_VIEW],
        'compliance_report' => [Permissions::LEGAL_VIEW],
    ];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly LegalEntityContext $entities,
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
                'needs_period' => $report->needsPeriod,
                'available' => $check['available'],
                'unavailable_reason' => $check['reason'],
                'unavailable_reason_ar' => $check['reason_ar'],
                // A hint for the screen, not a gate: see ReportDefinition::$sensitiveHint.
                // The columns and the figures are each filtered by their own permission.
                'includes_sensitive_columns' => $report->sensitiveHint === null
                    ? null
                    : $user->hasPermission($report->sensitiveHint),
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
            /*
             * How the report is to be run, borrowed whole from the run endpoint so the two
             * cannot drift. An export validated only its five own keys and silently dropped
             * everything else the client sent, so the file answered the report's declared
             * default question while the screen it was exported from answered the reader's:
             * a different tax basis, a different grouping, a different bucket size, a
             * different sort, and no warehouse or movement-kind filter at all.
             */
            ...ReportRunRequest::optionRules(),
        ]);

        $report = ReportCatalogue::get($data['report']);

        // The route requires reports.export; this checks the caller may see the subject matter
        // as well. Permission to export is not permission to export everything.
        if (! $report->permits($request->user())) {
            return response()->json([
                'error' => 'not_permitted',
                'message' => 'Your role does not include the figures in this report.',
                'message_ar' => 'صلاحياتك لا تشمل أرقام هذا التقرير.',
            ], 403);
        }

        // Not every report has a shape a program can rely on, so not every one offers them all.
        if (! in_array($data['format'], $report->formats, true)) {
            return response()->json([
                'error' => 'format_not_offered',
                'message' => 'This report is not available in that format.',
                'message_ar' => 'هذا التقرير غير متاح بهذه الصيغة.',
                'formats' => $report->formats,
            ], 422);
        }

        if ($report->needsPeriod && ! isset($data['from'], $data['to'])) {
            return response()->json([
                'error' => 'period_required',
                'message' => 'This report covers a period. Choose its first and last day.',
                'message_ar' => 'هذا التقرير عن فترة محدَّدة. اختر أول يوم فيها وآخر يوم.',
            ], 422);
        }

        if ($this->companies->isEmpty()) {
            return response()->json([
                'error' => 'no_companies',
                'message' => 'You have not been granted access to any company.',
                'message_ar' => 'لم تُمنح صلاحية على أي شركة.',
            ], 403);
        }

        $filters = array_filter([
            'from' => isset($data['from']) ? CarbonImmutable::parse($data['from'])->toDateString() : null,
            'to' => isset($data['to']) ? CarbonImmutable::parse($data['to'])->toDateString() : null,
            'currency' => isset($data['currency']) ? mb_strtoupper($data['currency']) : null,
            // Recorded so the audit row says which companies the file actually covered, not
            // just which report was run.
            'companies' => $this->companies->ids(),
            // The run options, carried into the audit row as well as into the runner, so the
            // record says which question the file answered and not only which report it was.
            ...array_intersect_key($data, array_flip(ReportRunRequest::optionNames())),
        ], static fn ($value): bool => $value !== null && $value !== '' && $value !== []);

        if ($data['format'] === 'pdf' && ReportWriter::browser() === null) {
            // A capability this server has not got, not a report that went wrong. Saying so
            // by name lets the app offer the formats that do work instead of asking the
            // owner to try again at something that will never succeed.
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => array_values(array_diff($report->formats, ['pdf']))], 503);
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
                'message_ar' => 'اكتمل هذا التقرير من قبل.',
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
            // A sentence for each reason. The combined case used to be told the first one, that a
            // company had been taken away from them, when every company was still theirs and only
            // the permission to see them in one figure had gone.
            [$said, $saidAr] = match ($reason) {
                'company_revoked' => ['This file covers a company you no longer have access to.', 'يشمل هذا الملف شركة لم تعد لك صلاحية عليها.'],
                'entity_revoked' => ['This file is about a legal entity you no longer have access to.', 'هذا الملف عن كيان قانوني لم تعد لك صلاحية عليه.'],
                'combined_not_permitted' => [
                    'This file covers several companies or legal entities at once, and your role no longer includes combined reporting.',
                    'يشمل هذا الملف عدة شركات أو كيانات قانونية معاً، ولم تعد صلاحياتك تتيح التقارير المجمّعة.',
                ],
                default => ['Your role no longer includes the figures in this report.', 'لم تعد صلاحياتك تشمل أرقام هذا التقرير.'],
            };

            return response()->json(['error' => $reason, 'message' => $said, 'message_ar' => $saidAr], 403);
        }

        if ($export->status !== ReportExport::COMPLETED || $export->file_path === null) {
            $why = StoppedExport::why($export->error);

            return response()->json([
                'error' => 'not_ready',
                'status' => $export->status,
                'message' => $why['en'] ?? 'The file is not ready.',
                'message_ar' => $why['ar'] ?? 'الملف ليس جاهزاً.',
            ], 409);
        }

        if ($export->expires_at !== null && $export->expires_at->isPast()) {
            return response()->json([
                'error' => 'expired',
                'message' => 'This download has expired. Run the report again.',
                'message_ar' => 'انتهت مدة هذا الملف. شغّل التقرير من جديد.',
            ], 410);
        }

        $filename = $export->report_key.'-'.$export->created_at?->format('Y-m-d').'.'.self::extensionOf($export);
        $companies = array_values((array) ($export->filters['companies'] ?? []));

        return $this->sendExportedFile($export, $filename, fn () => $this->audit->log(
            'export.downloaded',
            $export,
            context: ['report' => $export->report_key, 'format' => $export->format],
            // Named on the entry when the file is about one company, so its own trail shows it.
            companyId: count($companies) === 1 ? (int) $companies[0] : null,
        ));
    }

    /**
     * Why this reader may no longer have this file, or null if they still may.
     *
     * Three questions, because access can be withdrawn in three ways. The companies: the file
     * covers a fixed set, recorded when it was written, and every one of them must still be in
     * the reader's scope — the same all-or-nothing rule `AiMessage::stillReadableBy()` applies
     * to a stored turn, for the same reason, since a file cannot be partially handed over.
     * The legal entities it is about, by the same rule. And the report: a role that no longer
     * includes the subject matter no longer includes a file made of it. A report key the catalogue
     * has since dropped is treated as withdrawn rather than permitted, because nothing left can say
     * who may read it.
     *
     * A view the reader assembled themselves is not in the catalogue and never will be, so it
     * is judged on what it actually asked for: the metrics recorded on its own audit row, each
     * re-checked through the registry that refused or allowed them when the file was written.
     */
    private function noLongerPermitted(ReportExport $export, User $user): ?string
    {
        $covered = array_map(intval(...), (array) ($export->filters['companies'] ?? []));

        /*
         * Against the GRANT, not against the scope of the request that happens to be asking.
         *
         * This compared `$covered` with `$this->companies->ids()`, which is the resolved scope
         * of the current request: since V3 §7 a request that names no company is answered for
         * ONE of them. No download URL carries a `companies` parameter — neither client sends
         * one, and the token is the authorisation — so every export covering more than one
         * company reported `company_revoked` the moment it was downloaded, and said so in
         * those words: "This file covers a company you no longer have access to", when nothing
         * had been revoked at all. Worse than a broken download: it teaches the owner to
         * disbelieve a revocation message that one day will be true.
         *
         * The question a file asks is an entitlement question — may this reader still see
         * these companies — and `grantedIds()` is the only thing that answers it. The
         * narrowing the request does is about what a *figure* covers and has no bearing on a
         * file that was written with its own scope recorded on it.
         */
        if (array_diff($covered, $this->companies->grantedIds()) !== []) {
            return 'company_revoked';
        }

        // A file about a legal entity is that entity's, whatever report it came from. Holding its
        // company is not holding it, and access to it may have been personal and may have ended.
        $about = $export->legalEntityIds();

        if (array_diff($about, $this->entities->grantedIds()) !== []) {
            return 'entity_revoked';
        }

        /*
         * The grant alone is not the whole question for a file spanning several companies:
         * combining them is §8's own permission, and a reader who has lost it must not keep
         * downloading a combined file they could no longer ask for. Its own reason, so a
         * genuine revocation and a permission that has gone are not one message — the first
         * says a company left their access, the second says the companies are still theirs and
         * putting them in one figure is not.
         */
        if (max(count($covered), count($about)) > 1 && ! $user->hasPermission(Permissions::REPORTS_VIEW_COMBINED)) {
            return 'combined_not_permitted';
        }

        if ($export->report_key === ReportRunner::AD_HOC) {
            return $this->stillReadsItsOwnFigures($export, $user) ? null : 'not_permitted';
        }

        if (ReportPackages::has($export->report_key)) {
            $carries = array_values(array_filter((array) ($export->filters['carries'] ?? []), is_string(...)));

            return ReportPackages::permits($export->report_key, $user, $carries) ? null : 'not_permitted';
        }

        if (! ReportCatalogue::has($export->report_key)) {
            return 'not_permitted';
        }

        return ReportCatalogue::get($export->report_key)->permits($user) && self::stillHoldsWhatItReliesOn($export, $user)
            ? null : 'not_permitted';
    }

    /** What some of a file's cells needed beyond its own report or route, as it was recorded when the file was written. */
    private static function stillHoldsWhatItReliesOn(ReportExport $export, User $user): bool
    {
        foreach (array_filter((array) ($export->filters['relies_on'] ?? []), is_string(...)) as $permission) {
            if (! $user->hasPermission($permission)) {
                return false;
            }
        }

        return true;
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
            /*
             * Not every self-assembled view is an engine question.
             *
             * `/analytics/query/export` records the query on the row, so its figures can be
             * re-checked one metric at a time. The other three callers of
             * `ReportRunner::runView()` — the what-if comparison, the budget variance and the
             * reorder list — record what they are (`view`) and the companies they covered, and
             * no `query`, because the figures they publish are not registry metrics. Falling
             * through to `false` therefore refused those three files permanently, to the
             * reader who had just made them, holding every permission there is: the response
             * handed over a download URL and the download route answered 403 for the whole 48
             * hours of the row's life.
             *
             * So a view with no query is judged on the permissions its own route checked at
             * the door — which is the same question, asked the way that surface asks it. An
             * unknown view still fails closed: a file whose contents cannot be described
             * cannot be authorised.
             */
            return $this->stillReadsItsOwnView($export, $user);
        }

        $asked = array_values(array_filter(
            (array) ($query['metrics'] ?? []),
            static fn (mixed $id): bool => is_string($id) && $id !== '',
        ));

        return $asked !== [] && MetricRegistry::readableBy($user, $asked) === $asked;
    }

    /**
     * Whether this reader still holds what the originating surface asked for at the door.
     *
     * The table is the permissions on each surface's own export route in `routes/api.php`,
     * written here because the row records the surface and not the gate. `RouteExportGateTest`
     * checks the two against each other, so a route whose middleware changes cannot leave this
     * table saying something the application no longer believes.
     */
    private function stillReadsItsOwnView(ReportExport $export, User $user): bool
    {
        $view = $export->filters['view'] ?? null;

        if (! is_string($view) || ! array_key_exists($view, self::AD_HOC_VIEW_PERMISSIONS)) {
            return false;
        }

        foreach (self::AD_HOC_VIEW_PERMISSIONS[$view] as $permission) {
            if (! $user->hasPermission($permission)) {
                return false;
            }
        }

        return self::stillHoldsWhatItReliesOn($export, $user);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ReportExport $export, User $user): array
    {
        $revoked = $this->noLongerPermitted($export, $user);
        $name = ExportNames::of($export);
        $class = ArtifactClass::label((string) $export->artifact_class);
        $stopped = StoppedExport::why($export->error);

        return [
            'id' => $export->id,
            'report' => $export->report_key,
            'name' => $name['en'],
            'name_ar' => $name['ar'],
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
            'error' => $stopped['en'],
            'error_ar' => $stopped['ar'],
            'expires_at' => $export->expires_at?->toIso8601String(),
            // Kept past the retention window because something rests on it.
            'held' => $export->held_for !== null,
            'artifact_class' => $export->artifact_class,
            'artifact_class_label' => $class['en'] ?? null,
            'artifact_class_label_ar' => $class['ar'] ?? null,
            'sha256' => $export->content_sha256,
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

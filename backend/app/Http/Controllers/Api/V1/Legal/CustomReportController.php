<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Reporting\AdHocView;
use App\Domain\Reporting\CustomReport;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Support\ArtifactClass;
use App\Http\Controllers\Controller;
use App\Models\ReportExport;
use App\Models\SavedAnalysis;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The reports somebody put together for an authority with no form of its own here.
 *
 * One is a question. Whoever opens it is answered for their own companies and figures, and one that
 * cannot be answered says why instead of answering without the part it cannot find.
 */
class CustomReportController extends Controller
{
    private const ROWS_ON_SCREEN = 200;

    public function __construct(
        private readonly AdHocView $view,
        private readonly CompanyContext $companies,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json(['data' => SavedAnalysis::query()
            ->where('kind', SavedAnalysis::KIND_CUSTOM)
            ->where(static fn ($q) => $q->where('user_id', $user->id)->orWhere('shared', true))
            ->with('user')
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get()
            ->map(fn (SavedAnalysis $row): array => $this->present($row, $user))
            ->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);
        [$attributes, $refused] = $this->read($request, $user);

        if ($refused !== null) {
            return $refused;
        }

        $row = SavedAnalysis::query()->updateOrCreate(
            ['user_id' => $user->id, 'kind' => SavedAnalysis::KIND_CUSTOM, 'name' => $attributes['name']],
            $attributes,
        );
        $this->audit->log($row->wasRecentlyCreated ? 'legal.custom_report.saved' : 'legal.custom_report.changed', $row, context: ['shared' => (bool) $row->shared]);

        return response()->json(['data' => $this->present($row->load('user'), $user)], 201);
    }

    public function update(Request $request, SavedAnalysis $report): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($this->isOne($report) && $report->isOwnedBy($user), 404);
        [$attributes, $refused] = $this->read($request, $user, $report);

        if ($refused !== null) {
            return $refused;
        }

        $report->update($attributes);
        $this->audit->log('legal.custom_report.changed', $report, context: ['shared' => (bool) $report->shared]);

        return response()->json(['data' => $this->present($report->load('user'), $user)]);
    }

    public function destroy(Request $request, SavedAnalysis $report): JsonResponse
    {
        abort_unless($this->isOne($report) && $report->isOwnedBy($this->user($request)), 404);
        $report->delete();
        $this->audit->log('legal.custom_report.deleted', $report);

        return response()->json(null, 204);
    }

    /** The first rows of what the file would hold, from the same place the file gets them. */
    public function run(Request $request, SavedAnalysis $report): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($this->isOne($report) && $report->isVisibleTo($user), 404);

        $asked = CustomReport::fromStored($report);
        $presented = $this->present($report, $user);

        if (! $presented['may_be_run']) {
            return response()->json([
                'data' => ['columns' => [], 'rows' => [], 'figures' => []],
                'meta' => ['report' => $presented],
            ]);
        }

        $built = $this->view->firstRows($asked->question($user), $this->context($asked), app()->getLocale(), self::ROWS_ON_SCREEN);

        $report->forceFill(['last_run_at' => now()])->saveQuietly();

        return response()->json([
            'data' => [
                'columns' => array_map(
                    static fn (string $key, string $label, string $type): array => ['key' => $key, 'label' => $label, 'type' => $type],
                    $built['columns'], $built['headers'], $built['types'],
                ),
                'rows' => $built['rows'],
                // The figures of those rows, a cell to a cell, with what makes one an estimate.
                'figures' => $built['figures'],
            ],
            'meta' => [
                'report' => $presented,
                'total' => $built['total_groups'],
                'notes' => $built['notes'],
                // Why there is no row, where that is not because nothing was recorded.
                'unanswered' => $built['unanswered'],
                'period' => ['from' => $asked->dateRange()->start->toDateString(), 'to' => $asked->dateRange()->end->toDateString()],
                'currency' => $this->context($asked)->reportingCurrency,
                'artifact_class' => ArtifactClass::DRAFT,
            ],
        ]);
    }

    /** The whole of it, in the kind of file it was set up for, in the ordinary list of exports. */
    public function export(Request $request, SavedAnalysis $report, ReportRunner $runner): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($this->isOne($report) && $report->isVisibleTo($user), 404);

        $asked = CustomReport::fromStored($report);
        $problems = $asked->problemsFor($user);

        if ($problems !== []) {
            return self::refused('unrunnable', $problems);
        }

        if ($asked->format === 'pdf' && ReportWriter::browser() === null) {
            // @redaction-exempt — a fixed sentence about this server, carrying no input.
            return response()->json(MissingPdfBrowser::answer(), 503);
        }

        $context = $this->context($asked);
        $filters = [
            'from' => $context->range->start->toDateString(),
            'to' => $context->range->end->toDateString(),
            'currency' => $context->reportingCurrency,
            'companies' => $this->companies->ids(),
            'query' => $asked->question($user)->jsonSerialize(),
            'custom_report' => (int) $report->id,
            // What the list of exports calls the file, which outlives the report.
            'report_name' => (string) $report->name,
        ];

        $export = $runner->runView(
            $user,
            $asked->format,
            $filters,
            ReportMeta::build($filters, app()->getLocale()),
            fn (string $locale): array => [
                ...($asked->isForAProgram()
                    ? $this->view->records($asked->question($user), $this->context($asked), self::shapeName($report), $locale)
                    : $this->view->build($asked->question($user), $this->context($asked), $user, $locale, wholeSet: true)),
                'title' => (string) $report->name,
                'class' => ArtifactClass::DRAFT,
            ],
        );

        return response()->json(['data' => [
            'id' => (int) $export->id,
            'format' => (string) $export->format,
            'status' => (string) $export->status,
            'row_count' => $export->row_count,
            'download_url' => $export->status === ReportExport::COMPLETED
                ? url('/api/v1/exports/download/'.$export->download_token)
                : null,
        ]], 201);
    }

    /**
     * What this report looks like as XML or JSON, for whoever writes the program that reads it. The
     * file is checked against the same document before anybody is given it.
     */
    public function shape(Request $request, SavedAnalysis $report, string $format): Response|JsonResponse
    {
        $user = $this->user($request);
        abort_unless($this->isOne($report) && $report->isVisibleTo($user) && in_array($format, ReportDefinition::PROGRAM_FORMATS, true), 404);

        $asked = CustomReport::fromStored($report);
        $problems = $asked->problemsFor($user);

        if ($problems !== []) {
            return self::refused('unrunnable', $problems);
        }

        $shape = AdHocView::shapeOf($asked->question($user), self::shapeName($report), app()->getLocale());

        return $format === 'xml'
            ? response($shape->xmlSchema(), 200, ['Content-Type' => 'application/xml; charset=utf-8'])
            : response()->json($shape->jsonSchema(), options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function shapeName(SavedAnalysis $report): string
    {
        return 'custom-report-'.$report->id;
    }

    private function context(CustomReport $asked): MetricContext
    {
        return MetricContext::from($this->companies, $asked->dateRange());
    }

    /**
     * @return array{0: array<string, mixed>, 1: ?JsonResponse}
     */
    private function read(Request $request, User $user, ?SavedAnalysis $existing = null): array
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'shared' => ['sometimes', 'boolean'],
            'figures' => ['required', 'array'],
            'figures.*' => ['string', 'max:64'],
            'grouping' => ['sometimes', 'array'],
            'grouping.*' => ['string', 'max:64'],
            'grain' => ['sometimes', 'nullable', 'string', 'max:32'],
            'range' => ['sometimes', 'nullable', 'string', 'max:32'],
            'start' => ['sometimes', 'nullable', 'string', 'max:10'],
            'end' => ['sometimes', 'nullable', 'string', 'max:10'],
            'format' => ['sometimes', 'nullable', 'string', 'max:8'],
        ]);

        // What a figure used to be called is known here and is never taken from the caller.
        $asked = CustomReport::read([
            ...$input,
            'names' => $existing === null ? [] : ($existing->definition['names'] ?? []),
        ]);
        $problems = $asked->problemsFor($user);

        if ($problems === [] && $existing !== null && SavedAnalysis::query()
            ->where(['user_id' => $user->id, 'kind' => SavedAnalysis::KIND_CUSTOM, 'name' => $input['name']])
            ->whereKeyNot($existing->id)
            ->exists()) {
            $problems[] = [
                'code' => 'name_taken',
                'message' => 'You already have a report with this name.',
                'message_ar' => 'لديك تقرير بهذا الاسم.',
            ];
        }

        return [
            [
                'name' => $input['name'],
                'description' => $input['description'] ?? null,
                'shared' => (bool) ($input['shared'] ?? false),
                'definition' => $asked->toArray(),
                'definition_version' => CustomReport::VERSION,
            ],
            $problems === [] ? null : self::refused('unprocessable', $problems),
        ];
    }

    /** @param  list<array{code: string, message: string, message_ar: string}>  $problems */
    private static function refused(string $error, array $problems): JsonResponse
    {
        return response()->json([
            'error' => $error,
            'problems' => array_column($problems, 'code'),
            'details' => array_map(static fn (array $one): array => ['code' => $one['code'], 'en' => $one['message'], 'ar' => $one['message_ar']], $problems),
        ], 422);
    }

    /** @return array<string, mixed> */
    private function present(SavedAnalysis $row, User $reader): array
    {
        $asked = CustomReport::fromStored($row);
        $problems = $asked->problemsFor($reader);

        return [
            'id' => (int) $row->id,
            'name' => (string) $row->name,
            'description' => $row->description,
            'shared' => (bool) $row->shared,
            'mine' => $row->isOwnedBy($reader),
            'author' => $row->user?->name,
            ...$asked->describedTo($reader),
            'may_be_run' => $problems === [],
            // Read here and not taken away, and by which permission that is.
            'file_needs' => $problems === [] ? MissingPermission::field($asked->whatAFileLacks($reader), $reader) : null,
            'problems' => $problems,
            'last_run_at' => $row->last_run_at?->toIso8601String(),
            'updated_at' => $row->updated_at?->toIso8601String(),
        ];
    }

    private function isOne(SavedAnalysis $row): bool
    {
        return $row->kind === SavedAnalysis::KIND_CUSTOM;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

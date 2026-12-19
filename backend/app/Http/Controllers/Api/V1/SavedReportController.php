<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\ReportExecutor;
use App\Domain\Reporting\SavedReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRunRequest;
use App\Http\Requests\SavedReportRequest;
use App\Models\SavedAnalysis;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reports somebody set up the way they want them.
 *
 * A saved report is a stored choice of declared report plus the overrides that report
 * offers. It is not a copy of an answer and not a grant: the report's permission, the
 * reader's companies and every sensitive column are resolved again on each execution,
 * against whoever is running it. Sharing therefore shares the setup, never the figures —
 * which is why a shared report can be listed to a colleague without checking first what
 * that colleague is allowed to see.
 *
 * A reader whose role does not include a report gets 404 from their own saved copy of it,
 * the same answer the catalogue gives, because "you may not see this" and "this does not
 * exist for you" should not be distinguishable from outside.
 */
class SavedReportController extends Controller
{
    public function __construct(private readonly ReportExecutor $executor) {}

    /** The reader's own saved reports, plus any somebody shared. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $rows = SavedAnalysis::query()
            ->where('kind', SavedAnalysis::KIND_REPORT)
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('shared', true))
            ->with('user:id,name')
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get()
            // A saved report for something this reader may not run is not shown to them at
            // all: listing it by name would disclose both the report and a colleague's
            // interest in it.
            ->filter(fn (SavedAnalysis $row): bool => $this->runnableBy($row, $user) !== null);

        return response()->json([
            'data' => $rows->values()->map(fn (SavedAnalysis $row): array => $this->present($row, $user->id))->all(),
            'meta' => ['total' => $rows->count()],
        ]);
    }

    /** Save a setup, or replace the reader's own setup of the same name. */
    public function store(SavedReportRequest $request): JsonResponse
    {
        $user = $request->user();
        $definition = SavedReport::fromInput($request->definitionInput());

        $this->assertRunnable($definition, $request);

        $saved = SavedAnalysis::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'kind' => SavedAnalysis::KIND_REPORT,
                'name' => $request->validated('name'),
            ],
            [
                'description' => $request->validated('description'),
                'definition' => $definition->toArray(),
                'definition_version' => SavedReport::VERSION,
                'shared' => $request->boolean('shared'),
            ],
        );

        return response()->json(
            ['data' => $this->present($saved->fresh(['user:id,name']), $user->id)],
            201,
        );
    }

    public function show(Request $request, SavedAnalysis $savedReport): JsonResponse
    {
        $this->assertVisible($savedReport, $request);

        return response()->json([
            'data' => $this->present($savedReport->load('user:id,name'), $request->user()->id),
        ]);
    }

    /** Only the person who saved it may change it. */
    public function update(SavedReportRequest $request, SavedAnalysis $savedReport): JsonResponse
    {
        $this->assertVisible($savedReport, $request);
        abort_unless($savedReport->isOwnedBy($request->user()), 403, 'Only the person who saved this can change it.');

        $definition = SavedReport::fromInput($request->definitionInput());
        $this->assertRunnable($definition, $request);

        $savedReport->update([
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'definition' => $definition->toArray(),
            'definition_version' => SavedReport::VERSION,
            'shared' => $request->boolean('shared'),
        ]);

        return response()->json([
            'data' => $this->present($savedReport->fresh(['user:id,name']), $request->user()->id),
        ]);
    }

    public function destroy(Request $request, SavedAnalysis $savedReport): JsonResponse
    {
        $this->assertVisible($savedReport, $request);
        abort_unless($savedReport->isOwnedBy($request->user()), 403, 'Only the person who saved this can delete it.');

        $savedReport->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * Run a saved setup against this reader.
     *
     * The stored overrides are the starting point and anything sent with the request wins,
     * so a saved report can be opened on a different page or period without being re-saved.
     * The period is the one case where the stored value is a preference rather than a rule:
     * a report saved over last month answers for last month until the reader asks otherwise.
     */
    public function run(ReportRunRequest $request, SavedAnalysis $savedReport): JsonResponse
    {
        $user = $request->user();
        $this->assertVisible($savedReport, $request);

        $definition = SavedReport::fromStored($savedReport);
        $report = $this->runnableBy($savedReport, $user);

        if ($report === null) {
            throw new NotFoundHttpException('Unknown saved report.');
        }

        /*
         * The stored period is a preference, not a rule: it applies when the reader has not
         * asked for another one, so opening a saved report answers over the period it was
         * saved for, and changing the date filter still works without re-saving it.
         */
        if ($definition->range !== null && ! $request->filled('range')) {
            $request->merge(array_filter([
                'range' => $definition->range,
                'start' => $definition->start,
                'end' => $definition->end,
            ]));
        }

        $savedReport->forceFill(['last_run_at' => now()])->saveQuietly();

        $answer = $this->executor->run(
            $report,
            $user,
            $request->metricContext(),
            $definition->options($request->options()),
        );

        $answer['meta']['saved_report'] = $this->present($savedReport, $user->id);

        return response()->json($answer);
    }

    /**
     * The report behind a saved row, if this reader may run it at all.
     *
     * Null covers both "the catalogue no longer has it" and "their role does not include
     * it", because the caller treats the two the same.
     */
    private function runnableBy(SavedAnalysis $row, User $user): ?ReportDefinition
    {
        $id = is_array($row->definition) ? ($row->definition['report'] ?? null) : null;

        if (! is_string($id) || ! ReportCatalogue::has($id)) {
            return null;
        }

        $report = ReportCatalogue::get($id);

        return $report->permits($user) ? $report : null;
    }

    private function assertVisible(SavedAnalysis $row, Request $request): void
    {
        abort_unless($row->kind === SavedAnalysis::KIND_REPORT, 404);
        abort_unless($row->isVisibleTo($request->user()), 404);
    }

    /**
     * Refuse to store a setup that cannot be run, so a saved report is never a dead end.
     */
    private function assertRunnable(SavedReport $definition, Request $request): void
    {
        $report = ReportCatalogue::get($definition->report);

        if (! $report->permits($request->user())) {
            throw new NotFoundHttpException("Unknown report '{$definition->report}'.");
        }
    }

    /**
     * What the interface gets back.
     *
     * `mine` decides whether rename, share and delete are offered; the server checks it
     * again on every write regardless.
     *
     * @return array<string, mixed>
     */
    private function present(SavedAnalysis $row, int $readerId): array
    {
        return [
            'id' => $row->id,
            'name' => $row->name,
            'description' => $row->description,
            'kind' => $row->kind,
            'definition' => $row->definition,
            'definition_version' => $row->definition_version,
            'shared' => $row->shared,
            'mine' => $row->user_id === $readerId,
            'author' => $row->relationLoaded('user') ? $row->user?->name : null,
            'last_run_at' => $row->last_run_at?->toIso8601String(),
            'updated_at' => $row->updated_at?->toIso8601String(),
        ];
    }
}

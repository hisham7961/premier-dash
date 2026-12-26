<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\MissingPermission;
use App\Domain\Enterprise\Views\Files\PlannedView;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\SavedReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportScheduleRequest;
use App\Models\ReportSchedule;
use App\Models\SavedAnalysis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reports produced without anybody asking on the day.
 *
 * A schedule belongs to one person and is never shared: it writes a file as its owner, so
 * sharing one would be sharing their access. Each delivery revalidates that access anyway
 * — see `DeliverScheduledReports` — and what this endpoint guarantees is only that a
 * schedule cannot be created for a report its owner could not run right now.
 */
class ReportScheduleController extends Controller
{
    /** This reader's own schedules, newest change first. */
    public function index(Request $request): JsonResponse
    {
        $rows = ReportSchedule::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get();

        return response()->json([
            'data' => $rows->map(fn (ReportSchedule $row): array => $this->present($row))->all(),
            'meta' => [
                'total' => $rows->count(),
                'cadences' => ReportSchedule::CADENCES,
                'last_safe_day' => ReportSchedule::LAST_SAFE_DAY,
            ],
        ]);
    }

    public function store(ReportScheduleRequest $request): JsonResponse
    {
        $user = $request->user();
        $definition = $this->definitionOf($request);

        $schedule = ReportSchedule::query()->updateOrCreate(
            ['user_id' => $user->id, 'name' => $request->validated('name')],
            [
                'definition' => $definition,
                'definition_version' => PlannedView::isOne($definition) ? PlannedView::VERSION : SavedReport::VERSION,
                'format' => $request->validated('format'),
                'cadence' => $request->validated('cadence'),
                'hour' => (int) $request->validated('hour'),
                'weekday' => $request->input('weekday') === null ? null : (int) $request->input('weekday'),
                'day_of_month' => $request->input('day_of_month') === null ? null : (int) $request->input('day_of_month'),
                'enabled' => $request->boolean('enabled', true),
                'saved_report_id' => $this->provenance($request),
            ],
        );

        return response()->json(['data' => $this->present($schedule->fresh())], 201);
    }

    public function update(ReportScheduleRequest $request, ReportSchedule $reportSchedule): JsonResponse
    {
        $this->assertOwned($reportSchedule, $request);

        $definition = $this->definitionOf($request);

        $reportSchedule->update([
            'name' => $request->validated('name'),
            'definition' => $definition,
            'definition_version' => PlannedView::isOne($definition) ? PlannedView::VERSION : SavedReport::VERSION,
            'format' => $request->validated('format'),
            'cadence' => $request->validated('cadence'),
            'hour' => (int) $request->validated('hour'),
            'weekday' => $request->input('weekday') === null ? null : (int) $request->input('weekday'),
            'day_of_month' => $request->input('day_of_month') === null ? null : (int) $request->input('day_of_month'),
            'enabled' => $request->boolean('enabled', true),
            'saved_report_id' => $this->provenance($request),
        ]);

        return response()->json(['data' => $this->present($reportSchedule->fresh())]);
    }

    public function destroy(Request $request, ReportSchedule $reportSchedule): JsonResponse
    {
        $this->assertOwned($reportSchedule, $request);
        $reportSchedule->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * Somebody else's schedule does not exist as far as this reader is concerned.
     */
    private function assertOwned(ReportSchedule $schedule, Request $request): void
    {
        abort_unless($schedule->user_id === $request->user()->id, 404);
    }

    /**
     * What is to be made: one of the reports, or a page of the connectivity center with the question it was asked.
     *
     * @return array<string, mixed>
     */
    private function definitionOf(ReportScheduleRequest $request): array
    {
        if ($request->validated('report') === PlannedView::REPORT) {
            return app(PlannedView::class)->plan(
                $request->user(), (string) $request->validated('view'), array_map(intval(...), $request->validated('companies') ?? []), $request->validated('question') ?? [],
            );
        }

        $definition = SavedReport::fromInput($request->definitionInput());
        $this->assertRunnable($definition, $request);

        return $definition->toArray();
    }

    private function assertRunnable(SavedReport $definition, Request $request): void
    {
        $report = ReportCatalogue::get($definition->report);

        if (! $report->permits($request->user())) {
            throw new NotFoundHttpException("Unknown report '{$definition->report}'.");
        }

        // What arrives is a file, and a file takes more than reading the report here.
        if (($lacks = $report->whatAFileLacks($request->user())) !== null) {
            throw MissingPermission::of($lacks, $request->user());
        }
    }

    /**
     * The saved report this schedule was made from, when it was made from one.
     *
     * Recorded for the interface to show, never read when delivering: the schedule's own
     * definition is what gets produced, so editing the saved report later cannot change
     * what arrives in somebody's inbox without them asking.
     */
    private function provenance(ReportScheduleRequest $request): ?int
    {
        $id = $request->input('saved_report_id');

        if ($id === null) {
            return null;
        }

        $saved = SavedAnalysis::query()
            ->where('kind', SavedAnalysis::KIND_REPORT)
            ->whereKey((int) $id)
            ->first();

        return $saved !== null && $saved->isVisibleTo($request->user()) ? $saved->id : null;
    }

    /** @return array<string, mixed> */
    private function present(ReportSchedule $row): array
    {
        $cutOff = $row->neverEnded();

        return [
            'id' => $row->id,
            'name' => $row->name,
            'definition' => $row->definition,
            'definition_version' => $row->definition_version,
            'format' => $row->format,
            'cadence' => $row->cadence,
            'hour' => $row->hour,
            'weekday' => $row->weekday,
            'day_of_month' => $row->day_of_month,
            'enabled' => $row->enabled,
            'saved_report_id' => $row->saved_report_id,
            // Begun long ago and never finished: whoever reads it is told so, and not that it is being made.
            'last_status' => $cutOff ? 'failed' : $row->last_status,
            'last_reason' => $cutOff ? ReportSchedule::CUT_OFF['en'] : $row->last_reason,
            'last_reason_ar' => $cutOff ? ReportSchedule::CUT_OFF['ar'] : $row->last_reason_ar,
            // The day it was due, where it was made on a later one.
            'last_late_since' => $row->lateSince(),
            'last_run_at' => $row->last_run_at?->toIso8601String(),
            'last_export_id' => $row->last_export_id,
            'updated_at' => $row->updated_at?->toIso8601String(),
        ];
    }
}

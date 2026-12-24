<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\MissingPermission;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Reporting\Definition\ReportAvailability;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Definition\ReportSubjects;
use App\Domain\Reporting\Files\ReportShape;
use App\Domain\Reporting\ReportExecutor;
use App\Domain\Tax\TaxReportVisibility;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Requests\ReportRunRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The Reports Centre.
 *
 * Two endpoints, deliberately: what can be produced, and one report's answer. The catalogue
 * carries everything the interface needs to redraw itself for a different report — the
 * filters it offers, the columns it has, how it is sorted and drawn — so changing report
 * changes the page without reloading it and without a second round trip to find out what
 * the new report looks like.
 *
 * Reports the reader may not run are not in the catalogue at all. Reports whose source data
 * was never imported *are*, marked unavailable with the reason, because a report that
 * silently vanishes leaves the owner wondering where it went.
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly ReportExecutor $executor,
        private readonly ReportAvailability $availability,
        private readonly ReportSubjects $subjects,
    ) {}

    /** The catalogue: every report this reader may run, by category, with its availability. */
    public function index(AnalyticsRequest $request): JsonResponse
    {
        $reports = ReportCatalogue::permitted($request->user());
        $categories = [];
        $closed = self::closed($request->user());
        $kept = TaxReportVisibility::keptBecauseTaxIsOnRecord();

        foreach (ReportCatalogue::categories() as $id => $category) {
            $inCategory = [];

            foreach ($reports as $report) {
                if ($report->category !== $id) {
                    continue;
                }

                // toArray(), not jsonSerialize(): the catalogue must name the same columns
                // and figures the run endpoint will actually return for this reader. The raw
                // arrays told a reader without stock-valuation permission that a valuation
                // column exists and what it is called.
                $inCategory[] = [
                    ...$report->toArray($request->user()),
                    ...$this->availability->of($report),
                    // The only ones that can be about a legal entity that is not on Odoo.
                    'about_legal_entities' => $this->subjects->isOfTheLegalRecord($report->id),
                ];
            }

            $closedHere = self::byWhatTheyNeed(array_filter($closed, static fn (array $one): bool => $one['category'] === $id));

            // A category with nothing in it for this reader is not shown as an empty shelf.
            if ($inCategory !== [] || $closedHere !== []) {
                $categories[] = [
                    'id' => $id, ...$category,
                    // Said on the shelf itself, or it looks as if turning it off had done nothing.
                    'note' => $kept && in_array($id, TaxReportVisibility::CATEGORIES, true) ? (string) __('company_tax.reports_stay', locale: 'en') : null,
                    'note_ar' => $kept && in_array($id, TaxReportVisibility::CATEGORIES, true) ? (string) __('company_tax.reports_stay', locale: 'ar') : null,
                    'reports' => $inCategory,
                    // Those they would find here if they were given what is missing, where they look for them.
                    'closed' => $closedHere,
                ];
            }
        }

        return response()->json([
            'data' => $categories,
            'meta' => [
                // What this reader would have if they were given permissions on journals, with their names.
                'closed' => $closed,
                'total_reports' => count($reports),
                'of' => count(ReportCatalogue::all()),
                'ranges' => DateRange::presets(),
                'grains' => array_map(
                    static fn (string $g): array => ['id' => $g, ...Grain::labels()[$g]],
                    Grain::all(),
                ),
                'tax_presentations' => array_map(
                    static fn (string $t): array => ['id' => $t, ...TaxPresentation::labels()[$t]],
                    TaxPresentation::all(),
                ),
                'formats' => ReportDefinition::TABLE_FORMATS,
                'visualisations' => ReportDefinition::VISUALISATIONS,
                'per_page' => ReportExecutor::DEFAULT_PER_PAGE,
                'max_per_page' => ReportExecutor::MAX_PER_PAGE,
            ],
        ]);
    }

    /**
     * Run one report.
     *
     * Permission is checked here and again inside the engine for every metric: a report is a
     * named question, not a grant. A reader who may not run this report gets 404 rather than
     * 403, because the list of reports that exist is itself information.
     */
    public function run(ReportRunRequest $request, string $report): JsonResponse
    {
        if (! ReportCatalogue::has($report)) {
            throw new NotFoundHttpException("Unknown report '{$report}'.");
        }

        $definition = ReportCatalogue::get($report);

        if (($lacks = $definition->closedByJournals($request->user())) !== []) {
            throw MissingPermission::several($lacks, $request->user());
        }

        if (! $definition->permits($request->user())) {
            throw new NotFoundHttpException("Unknown report '{$report}'.");
        }

        $answer = $this->executor->run(
            $definition,
            $request->user(),
            $request->metricContext(),
            $request->options(),
        );

        return response()->json($answer);
    }

    /** @return list<array{id: string, category: string, label: string, label_ar: string, needs: array{en: string, ar: string}}> */
    private static function closed(User $reader): array
    {
        $closed = [];

        foreach (ReportCatalogue::all() as $report) {
            if (($lacks = $report->closedByJournals($reader)) !== []) {
                $closed[] = [
                    'id' => $report->id, 'category' => $report->category,
                    'label' => $report->label, 'label_ar' => $report->labelAr,
                    'needs' => MissingPermission::several($lacks, $reader)->inBoth(),
                ];
            }
        }

        return $closed;
    }

    /**
     * Closed reports under what opens them, so that what several of them lack is said once.
     *
     * @param  array<array{id: string, category: string, label: string, label_ar: string, needs: array{en: string, ar: string}}>  $closed
     * @return list<array{needs: array{en: string, ar: string}, reports: list<array{id: string, label: string, label_ar: string}>}>
     */
    private static function byWhatTheyNeed(array $closed): array
    {
        $groups = [];

        foreach ($closed as $one) {
            $groups[$one['needs']['en']]['needs'] = $one['needs'];
            $groups[$one['needs']['en']]['reports'][] = ['id' => $one['id'], 'label' => $one['label'], 'label_ar' => $one['label_ar']];
        }

        return array_values($groups);
    }

    /**
     * The shape of a report's XML or JSON file, for whoever writes the program that reads it.
     *
     * The same document the file is checked against before it counts as made.
     */
    public function shape(Request $request, string $report, string $format): Response
    {
        $definition = ReportCatalogue::has($report) ? ReportCatalogue::get($report) : null;

        if ($definition === null || ! $definition->permits($request->user()) || ! in_array($format, $definition->formats, true)) {
            throw new NotFoundHttpException("Unknown report '{$report}'.");
        }

        $shape = ReportShape::of($definition);

        return $format === 'xml'
            ? response($shape->xmlSchema(), 200, ['Content-Type' => 'application/xml; charset=utf-8'])
            : response()->json($shape->jsonSchema(), options: JSON_UNESCAPED_SLASHES);
    }
}

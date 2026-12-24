<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Domain\Access\MissingPermission;
use App\Domain\Consolidation\RunDesk;
use App\Domain\Consolidation\Working\Sections;
use App\Domain\Money\Money;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Reporting\Statements\AccountEntries;
use App\Http\Support\Consolidation\CompaniesNamed;
use App\Http\Support\Consolidation\Figures;
use App\Http\Support\Consolidation\GroupAccess;
use App\Http\Support\Consolidation\GroupReportView;
use App\Http\Support\Consolidation\ReasonsInWords;
use App\Http\Support\Consolidation\RunFile;
use App\Jobs\RunConsolidation;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunCompany;
use App\Models\ConsolidationRunLine;
use App\Models\ConsolidationRunPart;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Reports of a group: asking for one, and reading it down to the entries it was added up from.
 *
 * A combined view and a formal consolidation are asked for by name and never turn into each other.
 */
final class ReportController extends ConsolidationController
{
    private const PER_PAGE = 25;

    private const PARTS_PER_PAGE = 25;

    public function __construct(private readonly GroupReportView $view) {}

    public function index(Request $request, ConsolidationGroup $group): JsonResponse
    {
        $asked = $request->validate(['kind' => ['sometimes', 'string', Rule::in(ConsolidationRun::KINDS)]]);

        $page = ConsolidationRun::query()->where('consolidation_group_id', $group->id)
            ->when(isset($asked['kind']), static fn ($of) => $of->where('kind', $asked['kind']))
            ->with(GroupReportView::WITH)->latest('id')->paginate(self::PER_PAGE);

        return response()->json(['data' => array_map(GroupReportView::short(...), $page->items()), 'meta' => self::pages($page)]);
    }

    /** Asking is reading: it takes no more than the report itself does. */
    public function store(Request $request, ConsolidationGroup $group, RunDesk $desk): JsonResponse
    {
        $asked = $request->validate([
            'kind' => ['required', 'string', Rule::in(ConsolidationRun::KINDS)],
            'reach' => ['required', 'string', Rule::in(ConsolidationRun::REACHES)],
            'ids' => ['sometimes', 'array', 'max:200'],
            'ids.*' => ['integer', 'min:1'],
            'from' => ['required', ...self::DAY],
            'to' => ['required', ...self::DAY],
        ]);

        if ($asked['from'] > $asked['to']) {
            return self::refused(['ends_before_it_begins']);
        }

        [$run, $problems, $hasToBeWorkedOut] = $desk->ask(
            $group, self::reader($request), $asked['kind'], $asked['reach'], array_map(intval(...), $asked['ids'] ?? []), $asked['from'], $asked['to'],
        );

        if ($run === null) {
            return self::refused($problems);
        }

        if ($hasToBeWorkedOut) {
            RunConsolidation::dispatch((int) $run->id)->afterCommit();
        }

        return response()->json(['data' => $this->view->whole($run->fresh() ?? $run)], $run->wasRecentlyCreated ? 201 : 200);
    }

    public function show(ConsolidationGroup $group, ConsolidationRun $run): JsonResponse
    {
        return response()->json(['data' => $this->view->whole($run)]);
    }

    /** What one line was added up from, a page at a time. */
    public function parts(Request $request, ConsolidationGroup $group, ConsolidationRun $run, ConsolidationRunLine $line): JsonResponse
    {
        $asked = $request->validate([
            'side' => ['sometimes', 'string', Rule::in(ConsolidationRunPart::SIDES)],
            'company_id' => ['sometimes', 'integer', 'min:1'],
        ]);

        $page = $line->madeOf()
            ->when(isset($asked['side']), static fn ($of) => $of->where('side', $asked['side']))
            ->when(isset($asked['company_id']), static fn ($of) => $of->where('company_id', (int) $asked['company_id']))
            ->paginate(self::PARTS_PER_PAGE);
        $parts = $page->getCollection();
        $figures = new Figures(ReasonsInWords::among($line->missing, ...$parts->pluck('missing')->all()));
        $companies = CompaniesNamed::of($parts->pluck('company_id')->filter());
        // A part is on the page of its line, and the entries behind it take a permission of their own.
        $needs = $request->user()->firstMissing(GroupAccess::entries());

        return response()->json([
            'data' => $parts->map(static fn (ConsolidationRunPart $part): array => array_merge(
                $row = GroupReportView::part($part, $figures, $companies, $run->currency_code),
                ['has_entries' => $row['has_entries'] && $needs === null],
            ))->values()->all(),
            'meta' => self::pages($page) + [
                'entries_need' => $needs === null ? null : MissingPermission::of($needs, $request->user())->inBoth(),
                'line' => GroupReportView::line($line, $figures, $run->currency_code), 'report' => GroupReportView::short($run->loadMissing(GroupReportView::WITH)),
            ],
        ]);
    }

    /** The posted entries behind one part, in the currency of the company they are in. */
    public function entries(Request $request, ConsolidationGroup $group, ConsolidationRun $run, ConsolidationRunPart $part, AccountEntries $entries): JsonResponse
    {
        $asked = $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        if (! GroupReportView::hasEntries($part)) {
            return self::refused(['part_has_no_entries']);
        }

        $line = ConsolidationRunLine::query()->findOrFail($part->consolidation_run_line_id);
        $of = ConsolidationRunCompany::query()->where('consolidation_run_id', $run->id)->where('company_id', $part->company_id)->firstOrFail();
        [$from, $to] = GroupReportView::daysOf($part, (string) $line->section, $run, $of);
        $page = (int) ($asked['page'] ?? 1);
        $found = $entries->of((int) $part->company_id, (int) $part->account_odoo_id, $part->account_code, $part->account_type, $from, $to, $page, self::PARTS_PER_PAGE, $run->finished_at);
        // The way round the report states it: what is owed or earned without a minus sign.
        $net = BigDecimal::of($found['net'])->multipliedBy(Sections::signIn($line->section));

        return response()->json([
            'data' => array_map(static fn (array $row): array => [
                ...$row, 'debit' => Money::of($row['debit'], $row['currency']), 'credit' => Money::of($row['credit'], $row['currency']),
            ], $found['rows']),
            'meta' => [
                'total' => $found['total'], 'per_page' => self::PARTS_PER_PAGE, 'current_page' => $page, 'last_page' => max(1, (int) ceil($found['total'] / self::PARTS_PER_PAGE)),
                'from' => $from, 'to' => $to,
                // What the entries come to now, and whether that is still what the report took of them.
                'net' => (new Figures(ReasonsInWords::among()))->of((string) $net, (string) $part->local_currency),
                'agrees' => $part->local_amount !== null && $net->isEqualTo((string) $part->local_amount),
                'part' => GroupReportView::part($part, new Figures(ReasonsInWords::among($part->missing)), CompaniesNamed::of([$part->company_id]), $run->currency_code),
                'report' => GroupReportView::short($run->loadMissing(GroupReportView::WITH)),
            ],
        ]);
    }

    /** The report as a file, through the one pipeline every file leaves by. */
    public function export(Request $request, ConsolidationGroup $group, ConsolidationRun $run, ReportRunner $runner, RunFile $file): JsonResponse
    {
        $format = $request->validate(['format' => ['required', 'string', Rule::in(ReportDefinition::TABLE_FORMATS)]])['format'];

        if ($run->totals === null) {
            return self::refused(['report_has_no_figures']);
        }

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        // The two kinds are two views, so a file made from one is never listed as the other.
        $view = $run->kind === ConsolidationRun::FORMAL ? ['view' => 'formal_consolidation'] : ['view' => 'combined_view'];
        $filters = $view + [
            'companies' => $run->companies()->orderBy('company_id')->pluck('company_id')->map(intval(...))->all(),
            'consolidation' => (int) $run->id,
            'from' => $run->period_from->toDateString(),
            'to' => $run->period_to->toDateString(),
            'currency' => $run->currency_code,
        ];
        $export = $runner->runView(self::reader($request), $format, $filters, ReportMeta::build($filters, app()->getLocale()), static fn (string $locale): array => $file->build($run, $locale));

        return response()->json(['data' => [
            'id' => $export->id,
            'format' => $export->format,
            'status' => $export->status,
            'row_count' => $export->row_count,
            'file_size' => $export->file_size,
            'expires_at' => $export->expires_at?->toIso8601String(),
            'download_url' => $export->status === 'completed' ? url('/api/v1/exports/download/'.$export->download_token) : null,
        ]], 201);
    }
}

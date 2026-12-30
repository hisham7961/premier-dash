<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Group;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Strategy\Center\GroupInView;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Group\CommonGround;
use App\Domain\Strategy\Group\Performance;
use App\Domain\Strategy\Group\Portfolio;
use App\Domain\Strategy\Group\PortfolioFile;
use App\Domain\Strategy\Group\ReportsOfTheGroup;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Group\GroupDaysRequest;
use App\Http\Resources\Strategy\GroupAnswer;
use App\Http\Support\Consolidation\GroupAccess;
use App\Http\Support\Consolidation\GroupReportView;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Several companies beside one another: what is said of each, how each did, where they meet, and what a finished report adds up. */
final class PortfolioController extends Controller
{
    public function __construct(private readonly GroupInView $group, private readonly Performance $performance) {}

    public function overview(Request $request, Portfolio $portfolio): JsonResponse
    {
        return $this->told($portfolio->of($this->group->companies, $request->user()));
    }

    public function performance(GroupDaysRequest $request): JsonResponse
    {
        $days = $request->days($this->performance->lastDayOver($this->group->companies));

        return $this->performance->areOver($this->group->companies, $days->endDate())
            ? $this->told($this->performance->over($this->group->companies, $request->user(), $days))
            : Refusal::because(['days_not_over'], 'strategy_group');
    }

    public function ahead(GroupDaysRequest $request): JsonResponse
    {
        $figure = $request->validated('figure', Performance::AHEAD[0]);

        return $this->told([
            'figure' => $figure, 'title' => Said::of('strategy_group.figures.'.$figure),
            'companies' => $this->performance->ahead($this->group->companies, $request->user(), $figure, (int) $request->validated('months', 3)),
        ]);
    }

    public function regions(GroupDaysRequest $request): JsonResponse
    {
        $days = $request->days($this->performance->lastDayOver($this->group->companies));

        return $this->performance->areOver($this->group->companies, $days->endDate())
            ? $this->told($this->performance->byRegion($this->group->companies, $request->user(), $days))
            : Refusal::because(['days_not_over'], 'strategy_group');
    }

    public function ground(Request $request, CommonGround $ground): JsonResponse
    {
        return $this->told($ground->of($this->group->companies, $request->user()));
    }

    /** What the companies come to together: out of finished reports of a group, or not at all. */
    public function reports(Request $request, ReportsOfTheGroup $reports, GroupReportView $view): JsonResponse
    {
        $lacks = $request->user()->firstMissing([Permissions::FINANCE_VIEW_CONSOLIDATION, ...GroupAccess::figures()]);

        if ($lacks !== null) {
            return $this->told(['state' => 'not_permitted', 'needs' => MissingPermission::of($lacks, $request->user())->inBoth(), 'reports' => []]);
        }

        $found = array_map(static fn (array $one): array => [
            ...array_intersect_key($view->whole($one['run']), array_flip(['id', 'group', 'kind', 'reach', 'period', 'currency', 'is_complete', 'is_reconciled', 'finished_at', 'totals', 'owners', 'coverage', 'reconciliation'])),
            'said' => $one['said'], 'company_ids' => $one['companies'], 'in_part_ids' => $one['in_part'], 'not_in_it_ids' => $one['not_in_it'],
        ], $reports->over($this->group->companies));

        return $this->told(['state' => $found === [] ? 'no_report' : 'told', 'said' => Said::of($found === [] ? 'strategy_group.reports.none' : 'strategy_group.reports.only_these'), 'reports' => $found]);
    }

    public function export(Request $request, GroupDaysRequest $days, Portfolio $portfolio, ReportRunner $runner): JsonResponse
    {
        $format = $request->validate(['format' => ['required', 'string', Rule::in(ReportDefinition::TABLE_FORMATS)]])['format'];
        $over = $days->days($this->performance->lastDayOver($this->group->companies));

        if (! $this->performance->areOver($this->group->companies, $over->endDate())) {
            return Refusal::because(['days_not_over'], 'strategy_group');
        }

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        $companies = $this->group->companies;
        $performance = $this->performance->over($companies, $request->user(), $over);
        $lines = $portfolio->of($companies, $request->user())['lines'];
        $books = array_values(array_unique(array_merge(...$companies->map(static fn (LegalEntity $one): array => CompanyAuthority::companiesBehind((int) $one->id))->all())));
        $filters = [
            'view' => PortfolioFile::VIEW, 'companies' => $books, 'legal_entity_ids' => array_map(intval(...), $companies->modelKeys()), 'from' => $over->startDate(), 'to' => $over->endDate(),
            // Asked again when the file is fetched, for each of the companies it opened something of.
            'relies_on' => CompanyAuthority::whatOpened($request->user(), $needs = self::needsOf($performance), $books),
            'opened_by' => PortfolioFile::openedBy($request->user(), $companies, $needs),
        ];
        $file = $runner->runView($request->user(), $format, $filters, [
            ...ReportMeta::build($filters, app()->getLocale()), 'companies' => $companies->map(static fn (LegalEntity $one): string => $one->displayName(app()->getLocale()))->implode(', '),
        ], fn (string $locale): array => PortfolioFile::build($companies, $performance, $lines, $this->group->leftOut, $locale, onPaper: $format === 'pdf'));

        return response()->json(['data' => [
            'id' => $file->id, 'format' => $file->format, 'status' => $file->status, 'row_count' => $file->row_count, 'file_size' => $file->file_size, 'expires_at' => $file->expires_at?->toIso8601String(),
            'download_url' => $file->status === 'completed' ? url('/api/v1/exports/download/'.$file->download_token) : null,
        ], 'scope' => GroupAnswer::scope($this->group)], 201);
    }

    /**
     * @param  list<array<string, mixed>>  $performance
     * @return list<string>
     */
    private static function needsOf(array $performance): array
    {
        $figures = array_merge(...array_map(static fn (array $one): array => array_column($one['figures'] ?? [], 'figure'), $performance));

        return array_values(array_unique(array_merge([], ...array_map(static fn (Figure $one): array => $one->needs, $figures))));
    }

    /** @param  array<array-key, mixed>  $data */
    private function told(array $data): JsonResponse
    {
        return response()->json(['data' => $data, 'scope' => GroupAnswer::scope($this->group)]);
    }
}

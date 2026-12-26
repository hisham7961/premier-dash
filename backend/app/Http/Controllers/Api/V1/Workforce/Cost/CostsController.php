<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Cost;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Workforce\Costs\CostFile;
use App\Domain\Workforce\Costs\Division;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Cost\CostFileRequest;
use App\Http\Requests\Workforce\Cost\CostsOfAMonthRequest;
use App\Http\Requests\Workforce\Cost\DivideCostsRequest;
use App\Http\Requests\Workforce\Cost\ListCostEntriesRequest;
use App\Http\Requests\Workforce\Cost\RecordBillRequest;
use App\Http\Support\FileOfAnOffice;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforceCostView;
use App\Models\AiSpend;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;
use App\Models\WorkforcePurse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** What one office paid for models and research, what it was for, and what lies before it. */
final class CostsController extends Controller
{
    public function __construct(private readonly WorkforceCostView $view, private readonly OfficeLedger $ledger) {}

    public function show(CostsOfAMonthRequest $request, WorkforceOffice $office): JsonResponse
    {
        return response()->json(['data' => $this->view->overview($office, $request->user(), $request->validated('month'))]);
    }

    public function by(CostsOfAMonthRequest $request, WorkforceOffice $office, string $what): JsonResponse
    {
        return response()->json(['data' => $this->view->by($office, $what, $request->validated('month'))]);
    }

    /** One order, employee, department, project or run, for the page it has. */
    /** The month as it is told on the page, as a file: the whole, its parts in the way that is asked, and what each company of a group bears. */
    public function file(CostFileRequest $request, WorkforceOffice $office, CostFile $costs, FileOfAnOffice $file): JsonResponse
    {
        [$format, $by, $between] = [$request->validated('format'), $request->validated('by') ?? 'department', $this->view->month($office, $request->validated('month'))];

        return $file->make($request->user(), $office, CostFile::VIEW, $format, $between[0]->toDateString(), $between[1]->subDay()->toDateString(), ['by' => $by, 'relies_on' => $costs->needs($office, $by, $between)],
            static fn (string $locale): array => $costs->build($office, $by, $between, $locale, $format));
    }

    public function part(WorkforceOffice $office, string $what, int $number): JsonResponse
    {
        $isThere = match ($what) {
            'order' => WorkforceOrder::query()->seenBy(request()->user())->where('office_id', $office->id)->whereKey($number)->exists(),
            'deployment' => WorkforceDeployment::query()->where('office_id', $office->id)->whereKey($number)->exists(),
            'department' => WorkforceDepartment::query()->where('office_id', $office->id)->whereKey($number)->exists(),
            'project' => WorkforceProject::query()->where('office_id', $office->id)->whereKey($number)->exists(),
            default => WorkforcePurse::query()->where('office_id', $office->id)->where('run_id', $number)->exists(),
        };

        return $isThere ? response()->json(['data' => $this->view->part($office, $what, $number)]) : Refusal::notFound('workforce_cost');
    }

    public function entries(ListCostEntriesRequest $request, WorkforceOffice $office): JsonResponse
    {
        $between = $this->view->month($office, $request->validated('month'));
        $rows = $this->ledger->rows($office, between: $between);
        $narrowed = $request->narrowedBy();

        foreach ($narrowed as $what => $value) {
            $rows->where(OfficeLedger::BY[$what], $value);
        }

        $page = match ($request->validated('state')) {
            'held' => $rows->where('state', AiSpend::RESERVED),
            'charged' => $rows->where('state', AiSpend::SETTLED)->where('cost_known', true),
            'estimated' => $rows->where('state', AiSpend::SETTLED)->where('cost_known', false),
            default => $rows,
        };
        $page = $page->orderByDesc('reserved_at')->orderByDesc('id')->paginate((int) ($request->validated('per_page') ?? 50));

        return response()->json(['data' => $this->view->entries($page->getCollection()), 'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
            'period' => $this->view->period($office, $between), 'narrowed' => $this->view->narrowed($narrowed), 'may' => array_values(array_intersect(['bill', 'bill_less'], $this->view->may($office, $request->user())))]]);
    }

    /** The bill of a call that nobody had priced, or the right one in the place of a wrong one. Entered by hand from what the provider sent. */
    public function bill(RecordBillRequest $request, WorkforceOffice $office, int $entry, BudgetKeeper $keeper, AuditLogger $audit): JsonResponse
    {
        $row = AiSpend::query()->where('workforce_office_id', $office->id)->findOrFail($entry);

        $problem = DB::transaction(function () use ($request, $office, $row, $keeper, $audit): ?string {
            $before = AiSpend::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();
            $says = [$request->validated('amount'), $request->validated('receipt'), $request->user()];
            $problem = $before->whyNoBill(...$says);
            $problem === null && $keeper->billed((int) $row->id, ...$says);

            foreach ($problem === null ? $office->companyIds() : [] as $company) {
                $audit->log('workforce.cost.billed', $row, ['actual_cost' => ['from' => $before->actual_cost, 'to' => $request->validated('amount')], 'receipt' => ['from' => $before->receipt, 'to' => $request->validated('receipt')]],
                    ['legal_entity_id' => $company] + ($office->isOfAGroup() ? ['legal_entity_ids' => $office->companyIds()] : []), $request->user());
            }

            return $problem;
        });

        return $problem === null ? response()->json(['data' => $this->view->entries(AiSpend::query()->whereKey($row->id)->get())[0]]) : Refusal::because([$problem], 'workforce_cost');
    }

    public function load(Request $request, WorkforceOffice $office): JsonResponse
    {
        return response()->json(['data' => $this->view->load($office, $request->user())]);
    }

    public function divide(DivideCostsRequest $request, WorkforceOffice $office, Division $division): JsonResponse
    {
        [$rule, $problems] = $division->decide($office, $request->validated(), $request->user());

        return $rule === null ? Refusal::because($problems, 'workforce_cost') : response()->json(['data' => $this->view->overview($office, $request->user(), null)], 201);
    }
}

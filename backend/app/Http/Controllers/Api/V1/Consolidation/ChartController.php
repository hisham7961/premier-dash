<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Domain\Consolidation\CompanyAccounts;
use App\Domain\Consolidation\Papers\ChartDesk;
use App\Domain\Consolidation\Papers\PaperDesk;
use App\Http\Support\Consolidation\CompaniesNamed;
use App\Http\Support\Consolidation\GroupWords;
use App\Http\Support\Consolidation\PaperView;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMapping;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The accounts of a group, and which account of each company stands on which of them. */
final class ChartController extends DraftsPapers
{
    /** What is asked for is placed a page at a time, and so is what somebody sends. */
    private const MOST_PLACED = 500;

    public function __construct(PaperView $view, private readonly PaperDesk $desk, private readonly ChartDesk $charts)
    {
        parent::__construct($view);
    }

    public function index(ConsolidationGroup $group): JsonResponse
    {
        return $this->listed($group, ConsolidationChart::class, 'version');
    }

    /** Started empty, from an earlier version, or with one account for each type Odoo gives an account. */
    public function store(Request $request, ConsolidationGroup $group): JsonResponse
    {
        $asked = $request->validate(self::FROM + [
            'start' => ['required', 'string', Rule::in(ChartDesk::STARTS)],
            'from_id' => ['required_if:start,'.ChartDesk::VERSION, 'nullable', 'integer', 'min:1'],
        ]);
        $from = $asked['start'] === ChartDesk::VERSION
            ? ConsolidationChart::query()->where('consolidation_group_id', $group->id)->with(['accounts', 'mappings'])->find((int) $asked['from_id'])
            : null;

        return $this->answered($request, $this->charts->draft($group, $asked, self::reader($request), $asked['start'], $from), 201);
    }

    public function show(Request $request, ConsolidationGroup $group, ConsolidationChart $chart): JsonResponse
    {
        return $this->shown($request, $chart);
    }

    /** The accounts of the group as a whole list. One that stays keeps what was placed on it. */
    public function update(Request $request, ConsolidationGroup $group, ConsolidationChart $chart): JsonResponse
    {
        $asked = $request->validate(self::FROM + [
            'accounts' => ['sometimes', 'array', 'max:500'],
            'accounts.*.code' => ['required', 'string', 'max:32'],
            'accounts.*.name' => ['required', 'string', 'max:160'],
            'accounts.*.name_ar' => ['required', 'string', 'max:160'],
            'accounts.*.class' => ['required', 'string', Rule::in(ConsolidationAccount::CLASSES)],
        ]);

        return $this->answered($request, $this->desk->change($chart, $asked, self::reader($request)));
    }

    /** The accounts of one company, each with where it stands. No amounts: this is who goes where. */
    public function accounts(Request $request, ConsolidationGroup $group, ConsolidationChart $chart, CompanyAccounts $accounts): JsonResponse
    {
        $asked = $request->validate([
            'company_id' => ['required', 'integer', 'min:1'],
            'only' => ['sometimes', 'string', 'in:not_placed'],
        ]);
        $company = (int) $asked['company_id'];

        if (! in_array($company, $group->companyIds(), true)) {
            return self::refused(['unknown:company']);
        }

        $codes = $chart->accounts->keyBy('id');
        $placed = $chart->mappings->where('company_id', $company)->keyBy(static fn (ConsolidationMapping $one): int => (int) $one->account_odoo_id);
        $rows = array_map(static function (array $one) use ($placed, $codes): array {
            $on = $codes->get($placed->get($one['odoo_id'])?->consolidation_account_id);

            return [
                'account_odoo_id' => $one['odoo_id'], 'code' => $one['code'], 'name' => $one['name'],
                'type' => $one['type'] === null ? null : ['code' => $one['type'], 'en' => ChartDesk::typeNamed($one['type'], 'en'), 'ar' => ChartDesk::typeNamed($one['type'], 'ar')],
                'class' => GroupWords::one('class', $one['class']),
                'is_beside' => $one['beside'],
                'placed_on' => $on === null ? null : ['code' => $on->code, 'name' => $on->name, 'name_ar' => $on->name_ar],
            ];
        }, array_values($accounts->of($company)));
        $waiting = array_values(array_filter($rows, static fn (array $row): bool => $row['placed_on'] === null && ! $row['is_beside']));

        return response()->json([
            'data' => ($asked['only'] ?? null) === 'not_placed' ? $waiting : $rows,
            'meta' => ['company' => CompaniesNamed::of([$company])[$company] ?? null, 'total' => count($rows), 'not_placed' => count($waiting)],
        ]);
    }

    /** Some accounts at a time. One named with no account of the group is taken off again. */
    public function place(Request $request, ConsolidationGroup $group, ConsolidationChart $chart): JsonResponse
    {
        $asked = $request->validate([
            'placings' => ['required', 'array', 'min:1', 'max:'.self::MOST_PLACED],
            'placings.*.company_id' => ['required', 'integer', 'min:1'],
            'placings.*.account_odoo_id' => ['required', 'integer', 'min:1'],
            'placings.*.account_code' => ['present', 'nullable', 'string', 'max:32'],
        ]);

        return $this->answered($request, $this->charts->place($chart, array_values($asked['placings']), self::reader($request)));
    }
}

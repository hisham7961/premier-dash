<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Planning;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Planning\BudgetDesk;
use App\Domain\Enterprise\Planning\Outlooks;
use App\Domain\Enterprise\Planning\PlanReading;
use App\Domain\Enterprise\Planning\SeenPeriod;
use App\Domain\Enterprise\Planning\Views\OutlookOfABudget;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Planning\KeepOutlookRequest;
use App\Http\Support\Refusal;
use App\Models\BudgetOutlook;
use App\Models\BudgetOutlookPeriod;
use App\Models\BudgetVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Where an approved budget is going: as it is worked out now, and as it was kept on other days. */
final class OutlooksController extends Controller
{
    private const int MOST = 60;

    public function __construct(private readonly EnterpriseScope $scope, private readonly Outlooks $outlooks, private readonly PlanReading $plans, private readonly EntityClock $clock) {}

    public function index(Request $request, int $entity, BudgetVersion $version): JsonResponse
    {
        if (! BudgetDesk::isReadBy($version, $request->user())) {
            return Refusal::because(['not_yours_to_read'], 'enterprise_plan', 403);
        }

        $plan = BudgetDesk::heldBy($version);
        $mayPlan = CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_PLAN_BUDGETS, $entity);

        if ($plan === null) {
            return response()->json(['data' => ['blocks' => [], 'open' => []], 'meta' => ['may_keep' => false]]);
        }

        $company = $this->scope->company();
        $line = $this->plans->line($company, $plan, $plan->startsOn, $plan->endsOn, static fn (string $right): bool => CompanyAuthority::holdsForEntity($request->user(), $right, (int) $company->id));
        $seen = $this->outlooks->of($company, $plan);
        $kept = BudgetOutlook::query()->whereIn('budget_version_id', BudgetVersion::query()->where('series', $version->series)->select('id'))->with(['periods', 'madeBy:id,name'])->latest('id')->limit(self::MOST)->get()->all();

        return response()->json(['data' => [
            'blocks' => $line === null ? [] : OutlookOfABudget::blocks($line, $seen, $this->plans->parts($line), $kept),
            // The periods a person may still write by hand.
            'open' => array_values(array_map(static fn (SeenPeriod $one): array => ['start' => $one->planned->start, 'end' => $one->planned->end], array_filter($seen, fn (SeenPeriod $one): bool => $one->planned->end >= $this->clock->today($company)->toDateString()))),
        ], 'meta' => ['may_keep' => $mayPlan && $version->state === BudgetVersion::APPROVED]]);
    }

    public function store(KeepOutlookRequest $request, int $entity, BudgetVersion $version): JsonResponse
    {
        if (! BudgetDesk::isReadBy($version, $request->user())) {
            return Refusal::because(['not_yours_to_read'], 'enterprise_plan', 403);
        }

        try {
            return response()->json(['data' => self::kept($this->outlooks->keep($this->scope->company(), $version, $request->said(), $request->user())->load(['periods', 'madeBy:id,name', 'version']))], 201);
        } catch (NotSettled $not) {
            return Refusal::because($not->problems, 'enterprise_plan', 422);
        }
    }

    /** @return array<string, mixed> */
    private static function kept(BudgetOutlook $one): array
    {
        return [
            'id' => (int) $one->id, 'made_on' => $one->made_on->toDateString(), 'made_by' => $one->madeBy?->name, 'why' => $one->why, 'version' => $one->version->number, 'currency' => trim($one->currency_code),
            'total' => $one->total()?->toDecimalString(),
            'periods' => $one->periods->map(static fn (BudgetOutlookPeriod $its): array => [
                'start' => $its->period_start->toDateString(), 'end' => $its->period_end->toDateString(), 'kind' => $its->kind, 'title' => Said::of('enterprise_plan.seen_kinds.'.$its->kind), 'amount' => $its->amount, 'low' => $its->low, 'high' => $its->high, 'missing' => $its->missing, 'is_estimate' => $its->is_estimate,
            ])->all(),
        ];
    }
}

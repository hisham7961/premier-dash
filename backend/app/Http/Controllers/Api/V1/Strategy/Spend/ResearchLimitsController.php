<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Spend;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Research\Limits\FreeLimits;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Strategy\Spend\CeilingDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Spend\CeilingRequest;
use App\Http\Requests\Strategy\Spend\FreeLimitsRequest;
use App\Http\Requests\Strategy\Spend\PauseResearchRequest;
use App\Http\Support\GateWords;
use App\Http\Support\ResearchSpendView;
use App\Models\LegalEntity;
use App\Models\ResearchCeiling;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What holds for every company of the installation: free reading, the pause of all, and ceilings over several. */
final class ResearchLimitsController extends Controller
{
    public function __construct(
        private readonly FreeLimits $limits,
        private readonly ResearchPauses $pauses,
        private readonly CeilingDesk $ceilings,
        private readonly LegalEntityContext $entities,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return $this->told($request->user());
    }

    public function setLimits(FreeLimitsRequest $request): JsonResponse
    {
        $this->limits->set($request->limits(), $request->user());

        return $this->told($request->user());
    }

    public function pause(PauseResearchRequest $request): JsonResponse
    {
        $this->pauses->everywhereIs($request->validated('what'), $request->user(), $request->validated('because'));

        return $this->told($request->user());
    }

    public function addCeiling(CeilingRequest $request): JsonResponse
    {
        return $this->set(null, $request, 201);
    }

    public function changeCeiling(CeilingRequest $request, ResearchCeiling $ceiling): JsonResponse
    {
        return $this->set($ceiling, $request, 200);
    }

    private function set(?ResearchCeiling $ceiling, CeilingRequest $request, int $status): JsonResponse
    {
        [$row, $problems] = $this->ceilings->set($ceiling, $request->says(), $request->user());

        return $row === null ? GateWords::refusal($problems, 'strategy_spend') : $this->told($request->user())->setStatusCode($status);
    }

    private function told(User $reader): JsonResponse
    {
        $everywhere = $this->pauses->everywhere();
        $ceilings = $this->ceilings->openTo($reader);
        $names = $this->entities->runOverGranted($reader, static fn () => LegalEntity::query()->get()->keyBy('id'));

        return response()->json(['data' => [
            'free_limits' => $this->limits->now(),
            'pause' => $everywhere === null ? null : [...$everywhere, 'by' => $everywhere['by'] === null ? null : User::query()->withTrashed()->find($everywhere['by'])?->name],
            'ceilings' => $ceilings->map(fn (ResearchCeiling $one): array => [
                'id' => (int) $one->id, 'name' => $one->name, 'reaches_all' => $one->reaches_all,
                'companies' => array_values(array_filter(array_map(static fn (int $id): ?array => $names->has($id) ? [
                    'id' => $id, 'name' => $names[$id]->displayName('en'), 'name_ar' => $names[$id]->displayName('ar'),
                ] : null, $one->reaches_all ? [] : (array) $this->ceilings->companiesUnder($one)))),
                'module' => $one->module === null ? null : ResearchSpendView::module($one->module), 'provider' => $one->provider,
                'month_usd' => $one->month_usd === null ? null : (string) $one->month_usd, 'month_pages' => $one->month_pages === null ? null : (int) $one->month_pages,
                'is_on' => $one->is_on, 'because' => $one->because, 'by' => $one->setBy?->name, 'since' => $one->updated_at?->toIso8601String(),
            ])->all(),
            'may' => [
                'administer' => $reader->hasPermission(Permissions::STRATEGY_ADMINISTER),
                'set_ceilings' => $reader->hasPermission(Permissions::STRATEGY_ADMINISTER) && $reader->hasPermission(Permissions::STRATEGY_VIEW_PORTFOLIO) && $reader->hasPermission(Permissions::REPORTS_VIEW_COMBINED),
                'reach_all' => (bool) $reader->is_owner,
            ],
        ]]);
    }
}

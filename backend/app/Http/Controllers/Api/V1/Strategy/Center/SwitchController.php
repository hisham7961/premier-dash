<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Center;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\TurnStrategyRequest;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Whether the strategic center is on, for the installation and for each company the reader holds whole. */
final class SwitchController extends Controller
{
    public function __construct(private readonly StrategySwitch $switch, private readonly LegalEntityContext $entities) {}

    public function show(Request $request): JsonResponse
    {
        return $this->told($request->user());
    }

    public function turnCenter(TurnStrategyRequest $request): JsonResponse
    {
        return $this->turned(null, $request);
    }

    public function turnCompany(TurnStrategyRequest $request, LegalEntity $entity): JsonResponse
    {
        return $this->turned($entity, $request);
    }

    private function turned(?LegalEntity $company, TurnStrategyRequest $request): JsonResponse
    {
        $problems = $this->switch->turn($company, $request->boolean('on'), $request->user(), $request->validated('reason'));

        return $problems === [] ? $this->told($request->user()) : Refusal::because($problems, 'strategy_core');
    }

    private function told(User $reader): JsonResponse
    {
        $center = $this->switch->center();

        $companies = $this->entities->runOverGranted($reader, static function () use ($reader): array {
            $rows = StrategyCompany::query()->with(['turnedBy', 'pausedBy'])->get()->keyBy('legal_entity_id');

            return LegalEntity::query()->whereKey(CompaniesInReach::of($reader))->orderBy('id')->get()
                ->map(static fn (LegalEntity $one): array => [
                    'id' => (int) $one->id,
                    'name' => $one->displayName('en'),
                    'name_ar' => $one->displayName('ar'),
                    'is_on' => (bool) $rows->get($one->id)?->is_on,
                    'since' => $rows->get($one->id)?->turned_at?->toIso8601String(),
                    'by' => $rows->get($one->id)?->turnedBy?->name,
                    'reason' => $rows->get($one->id)?->turned_because,
                    'is_paused' => (bool) $rows->get($one->id)?->is_paused,
                    'paused_since' => $rows->get($one->id)?->paused_at?->toIso8601String(),
                    'paused_by' => $rows->get($one->id)?->pausedBy?->name,
                    'pause_reason' => $rows->get($one->id)?->paused_because,
                ])->all();
        });

        return response()->json(['data' => [
            'is_on' => $center['on'],
            'since' => $center['since'],
            'by' => $center['by'] === null ? null : User::query()->withTrashed()->find($center['by'])?->name,
            'reason' => $center['reason'],
            'companies' => $companies,
        ]]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Requests\WhatIfRequest;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * V3 §36: the same period under different suppositions.
 *
 * Behind `finance.view`, like the cash flow statement, and for the same reason: the profit chain is
 * guarded figure by figure inside {@see FinanceMetrics}, so a reader
 * entitled to revenue and not to profit gets a simulated revenue and a withheld profit rather than
 * a closed door or an open one. Gating the route on `finance.view_profit` would hide the revenue
 * simulation from somebody allowed to see revenue.
 *
 * Nothing in this controller writes. A simulation reads six measured figures, multiplies them and
 * answers; §36's *"do not modify historical data"* is not enforced by a check here but by there
 * being no write path at all. Saving a scenario is a separate, later piece of work, and until it
 * exists a simulation lives exactly as long as the request that asked for it.
 */
class WhatIfController extends Controller
{
    public function __construct(private readonly SimulationEngine $engine) {}

    /** What may be supposed, and the reason beside each thing that may not. */
    public function levers(AnalyticsRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        return response()->json([
            'data' => $this->catalogue(),
            'meta' => $this->rules($request->user()),
        ]);
    }

    public function simulate(WhatIfRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        $context = $request->metricContext();

        return response()->json([
            'data' => $this->engine->run($context, $request->assumptions()),
            'meta' => array_merge($this->rules($request->user()), [
                'companies' => $context->companyIds,
                'currency' => $context->reportingCurrency,
                'range' => [
                    'start' => $context->range->start->toDateString(),
                    'end' => $context->range->end->toDateString(),
                ],
                'synced' => $this->syncedAt(),
                'is_simulated' => true,
            ]),
        ]);
    }

    /**
     * Every lever §36 names, each saying whether it is modelled and why not.
     *
     * @return array<int, array<string, mixed>>
     */
    private function catalogue(): array
    {
        $levers = [];

        foreach (Lever::catalogue() as $key => $spec) {
            $levers[] = array_merge(['lever' => $key], $spec);
        }

        return $levers;
    }

    /**
     * The rules a client needs on every answer: which levers are modelled, how wide one may be, and
     * the volume rule. The catalogue's reasons are not repeated here — they are long, they do not
     * change between simulations, and `what-if/levers` is the one call that carries them.
     *
     * @return array<string, mixed>
     */
    private function rules(?User $user): array
    {
        return [
            'modelled' => Lever::MODELLED,
            'declared' => Lever::ALL,
            'limit_percent' => Lever::LIMIT,
            'requires_volume' => SimulationEngine::REQUIRES_VOLUME,
            'requires_volume_because' => 'Section 36 forbids supposing that sales volume holds '
                .'unless that is explicitly selected, so an assumption about what a customer pays '
                .'must arrive with one about how much they buy. Nought is a valid answer.',
            'requires_volume_because_ar' => 'يمنع البند ٣٦ افتراض ثبات حجم المبيعات ما لم يُختر '
                .'ذلك صراحةً، فلا يصل افتراض عمّا يدفعه العميل إلا ومعه افتراض عن مقدار شرائه. '
                .'والصفر جواب صحيح.',
            'permissions' => [
                Permissions::FINANCE_VIEW_PROFIT => $user?->hasPermission(Permissions::FINANCE_VIEW_PROFIT) ?? false,
                Permissions::FINANCE_VIEW_EXPENSES => $user?->hasPermission(Permissions::FINANCE_VIEW_EXPENSES) ?? false,
            ],
        ];
    }

    private function syncedAt(): ?string
    {
        $last = SyncCheckpoint::query()->max('last_success_at');

        return $last === null
            ? null
            : CarbonImmutable::parse((string) $last)->timezone(BusinessTime::zone())->format('Y-m-d H:i');
    }
}

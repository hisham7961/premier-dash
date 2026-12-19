<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Analytics\KpiService;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use Illuminate\Http\JsonResponse;

/**
 * The analytics endpoints.
 *
 * Each returns figures already assembled by KpiService. No client recomputes anything, so
 * the number on a phone, in the browser and in an export are the same number.
 */
class DashboardController extends Controller
{
    public function __construct(private readonly KpiService $kpi) {}

    public function dashboard(AnalyticsRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->kpi->dashboard($request->metricContext())]);
    }

    public function sales(AnalyticsRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->kpi->sales($request->metricContext())]);
    }

    public function finance(AnalyticsRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->kpi->finance($request->metricContext())]);
    }

    public function inventory(AnalyticsRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->kpi->inventory($request->metricContext())]);
    }
}

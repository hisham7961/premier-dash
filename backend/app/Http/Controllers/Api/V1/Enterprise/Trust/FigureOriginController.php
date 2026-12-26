<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Trust;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Trust\TraceTold;
use App\Domain\Fabric\Lineage\FigureReference;
use App\Domain\Fabric\Lineage\Lineage;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Where one figure comes from: its rule, whom it asked, and the records behind it. */
final class FigureOriginController extends Controller
{
    public function __construct(private readonly EnterpriseScope $scope, private readonly Lineage $lineage) {}

    public function show(Request $request, string $figure): JsonResponse
    {
        $given = $request->validate([
            'range' => ['sometimes', 'string', Rule::in(DateRange::presets())], 'start' => ['required_with:end', 'date_format:Y-m-d'], 'end' => ['required_with:start', 'date_format:Y-m-d', 'after_or_equal:start'],
            'currency' => ['sometimes', ...Currency::codeRules()], 'page' => ['sometimes', 'integer', 'min:1', 'max:10000'], 'size' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $days = isset($given['start']) ? DateRange::of($given['start'], $given['end'], 'custom') : DateRange::preset($given['range'] ?? 'last_30_days');
        $context = MetricContext::from(app(CompanyContext::class), $days, $given['currency'] ?? null);
        $trace = $this->lineage->of(new FigureReference($figure, $this->scope->ids(), $days->startDate(), $days->endDate(), $context->reportingCurrency), $request->user(), (int) ($given['page'] ?? 1), (int) ($given['size'] ?? 25))
            ?? throw new NotFoundHttpException((string) __('enterprise_trust.origin.none'));

        return response()->json(['data' => TraceTold::of($trace), 'meta' => ['page' => $trace->page, 'last_page' => $trace->pages, 'total' => $trace->all]]);
    }
}

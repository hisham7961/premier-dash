<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Metrics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Metrics\Dictionary;
use App\Domain\Enterprise\Metrics\FactsBehind;
use App\Domain\Enterprise\Metrics\Figure;
use App\Domain\Enterprise\Metrics\MetricResult;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** What the figures of the center are called and mean, what one of them is, and the facts behind it. */
final class FigureController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => ['figures' => array_values(Dictionary::openTo($request->user()))]]);
    }

    public function show(Request $request, string $figure, MetricResult $results): JsonResponse
    {
        $context = $this->context($request);

        return response()->json(['data' => $results->of($this->asked($request->user(), $figure), $context, $request->user())]);
    }

    public function facts(Request $request, FactsBehind $facts): JsonResponse
    {
        $given = $request->validate([
            'figure' => ['required', 'string', 'max:80'], 'source' => ['sometimes', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1', 'max:10000'], 'size' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);
        $figure = $this->asked($request->user(), $given['figure']);
        $metric = MetricRegistry::get($figure->id);

        // The records behind a figure of the books have pages of their own, which the figure names.
        if (! FactSource::isTold($metric->source)) {
            throw new NotFoundHttpException((string) __('enterprise_metrics.no_such_figure'));
        }

        return response()->json(['data' => $facts->of($metric, $this->context($request), isset($given['source']) ? [(int) $given['source']] : [], (int) ($given['page'] ?? 1), (int) ($given['size'] ?? 50))]);
    }

    /** A figure that is not there and one this reader may not see are the same to them. */
    private function asked(User $reader, string $id): Figure
    {
        $figure = Dictionary::openTo($reader)[$id] ?? null;

        return $figure !== null && $figure->isAsked ? $figure : throw new NotFoundHttpException((string) __('enterprise_metrics.no_such_figure'));
    }

    private function context(Request $request): MetricContext
    {
        $given = $request->validate([
            'range' => ['sometimes', 'string', Rule::in(DateRange::presets())], 'start' => ['required_with:end', 'date_format:Y-m-d'], 'end' => ['required_with:start', 'date_format:Y-m-d', 'after_or_equal:start'],
            'currency' => ['sometimes', ...Currency::codeRules()],
        ]);

        return MetricContext::from(
            app(CompanyContext::class), isset($given['start']) ? DateRange::of($given['start'], $given['end'], 'custom') : DateRange::preset($given['range'] ?? 'last_30_days'), $given['currency'] ?? null,
        );
    }
}

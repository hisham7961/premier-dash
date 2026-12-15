<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What the owner should know about this period, computed rather than written.
 *
 * Every item here comes from a detector that did arithmetic on figures the metric registry
 * measured. No model is involved, which is the point: the list is the same on every request
 * with the same data, the figures are attached, and the method that produced each one is
 * stated. The AI layer reads this through a tool like anything else — it describes insights,
 * it does not decide them.
 *
 * The response has three parts and a screen needs all three. `data` is what was found.
 * `unavailable` is what could not be checked and why. `withheld` is what this reader's
 * permissions do not open. An empty `data` with those two empty means *nothing is wrong*; an
 * empty `data` with entries in them means *we did not look*.
 */
class InsightController extends Controller
{
    public function __construct(
        private readonly InsightEngine $engine,
        private readonly CompanyContext $companies,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // Named against the registry rather than by length: a mistyped preset used to
            // reach DateRange, throw, and come back as a 500 with a stack frame in it. A
            // request the server cannot honour is the client's error and says so.
            'range' => ['sometimes', 'string', Rule::in([...DateRange::presets(), 'custom'])],
            'start' => ['required_if:range,custom', 'date_format:Y-m-d'],
            'end' => ['required_if:range,custom', 'date_format:Y-m-d', 'after_or_equal:start'],
            'currency' => ['sometimes', ...Currency::codeRules()],
            'severity' => ['sometimes', 'string', 'in:'.implode(',', Insight::SEVERITIES)],
        ]);

        $user = $request->user();
        $companies = $this->companies->resolve($user);
        $arabic = $request->header('X-Locale') === 'ar';

        // A named preset wins over explicit dates, as it does on every other endpoint: the
        // server owns what "this month" means, in the business timezone, so a list opened
        // from a figure covers the same days as the figure.
        $preset = (string) ($validated['range'] ?? '');

        $range = $preset !== '' && $preset !== 'custom'
            ? DateRange::preset($preset)
            : (isset($validated['start'], $validated['end'])
                ? DateRange::of($validated['start'], $validated['end'])
                : DateRange::preset('last_30_days'));

        if ($companies->isEmpty()) {
            return response()->json([
                'data' => [],
                // The same keys as every other answer. A branch that drops `currency`,
                // `counts` or `found` is a branch a typed client meets once, on the day a
                // reader's last company is taken away, and crashes on.
                'meta' => [
                    'companies' => [],
                    'currency' => strtoupper(
                        $validated['currency'] ?? (string) config('premier.default_reporting_currency', 'KWD'),
                    ),
                    'range' => $range,
                    'ran' => [],
                    'withheld' => [],
                    // An object even when empty. Keyed by detector, so a client that reads it
                    // as a map must not meet a JSON array on the quiet days — which is what a
                    // bare PHP `[]` encodes to, and what a typed mobile client crashes on.
                    'unavailable' => (object) [],
                    'counts' => ['urgent' => 0, 'notable' => 0, 'informational' => 0],
                    'found' => ['urgent' => 0, 'notable' => 0, 'informational' => 0],
                    'state' => 'no_companies',
                ],
            ]);
        }

        $context = MetricContext::from(
            $companies,
            $range,
            $validated['currency'] ?? null,
            false,
        );

        $found = $this->engine->detect($context, $user);

        $insights = $found['insights'];

        if (isset($validated['severity'])) {
            $insights = array_values(array_filter(
                $insights,
                static fn (Insight $insight): bool => $insight->severity === $validated['severity'],
            ));
        }

        return response()->json([
            'data' => array_map(fn (Insight $insight): array => $this->present($insight, $arabic), $insights),
            'meta' => [
                'companies' => $companies->ids(),
                'currency' => $context->reportingCurrency,
                'range' => $range,
                // Named so a screen can say "six checks ran, two could not".
                'ran' => $found['ran'],
                'withheld' => $found['withheld'],
                'unavailable' => (object) array_map(
                    static fn (Unavailable $why): array => [
                        'reason' => $why->reason,
                        'said' => $why->said,
                        'needs' => $why->needs,
                        'has' => $why->has,
                    ],
                    $found['unavailable'],
                ),
                // Counted over what was returned. The unfiltered totals used to live here,
                // which put "2 urgent" in the ledger above a screen saying nothing needed
                // the reader — a contradiction, and the sort that makes a person stop
                // believing the figures underneath it.
                'counts' => [
                    'urgent' => $this->countBy($insights, Insight::URGENT),
                    'notable' => $this->countBy($insights, Insight::NOTABLE),
                    'informational' => $this->countBy($insights, Insight::INFORMATIONAL),
                ],
                // What the period holds, before `severity` narrowed it: a client that filters
                // can say "showing one of two urgent". Identical to `counts` when nothing was
                // filtered, which is every request the dashboard makes.
                'found' => [
                    'urgent' => $this->countBy($found['insights'], Insight::URGENT),
                    'notable' => $this->countBy($found['insights'], Insight::NOTABLE),
                    'informational' => $this->countBy($found['insights'], Insight::INFORMATIONAL),
                ],
                // A statement about the period, not about the filter: a severity that matched
                // nothing is still a period in which something was found.
                'state' => $found['insights'] === [] && $found['unavailable'] === []
                    ? 'nothing_found'
                    : 'ok',
            ],
        ]);
    }

    /** @param list<Insight> $insights */
    private function countBy(array $insights, string $severity): int
    {
        return count(array_filter($insights, static fn (Insight $i): bool => $i->severity === $severity));
    }

    /**
     * The reader's own language resolved server-side, with both kept for an export.
     *
     * @return array<string, mixed>
     */
    private function present(Insight $insight, bool $arabic): array
    {
        return [
            'kind' => $insight->kind,
            'severity' => $insight->severity,
            'direction' => $insight->direction,
            'title' => $arabic ? $insight->title['ar'] : $insight->title['en'],
            'body' => $arabic ? $insight->body['ar'] : $insight->body['en'],
            'method' => $insight->method === null
                ? null
                : ($arabic ? $insight->method['ar'] : $insight->method['en']),
            'figures' => $insight->figures,
            'where' => $insight->where,
        ];
    }
}

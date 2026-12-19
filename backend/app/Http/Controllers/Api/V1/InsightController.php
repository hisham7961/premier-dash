<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\DecisionBook;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Intelligence\Insights\InsightPresenter;
use App\Domain\Intelligence\Insights\SubjectNames;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Http\Requests\InsightDecisionRequest;
use App\Models\Currency;
use App\Models\InsightDecision;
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
        private readonly DecisionBook $decisions,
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
            // A dismissal is "I have seen this", so the default list leaves them out. Asking for
            // them back is how an owner checks what they have been hiding from themselves.
            'include_dismissed' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        // The resolved context, not a fresh resolution: re-resolving with no ids throws away
        // the request's own company selection and computes every insight across the reader's
        // whole grant. A revenue shift measured over two businesses added together is not the
        // shift either of them had. See `AiChatController::scope()` for the same fix.
        $companies = $this->companies;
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
                    'dismissed' => 0,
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

        /*
         * The sweep. Seventeen detectors over a business's whole history is sixteen seconds of
         * work cold, and nothing about it changes between two requests a second apart — so the
         * engine remembers it. `InsightCache` holds the key and why; this controller does not
         * manage it, because the assistant reads the same engine and a cache only the screen
         * benefited from was the wrong shape of help.
         *
         * Presented here, outside the cache, so one sweep serves Arabic and English alike. The
         * decisions below are read live for the same reason they always were: an owner who
         * dismisses a card expects it gone on the next refresh.
         */
        $presenter = InsightPresenter::for($companies);
        $found = $this->engine->detect($context, $user);

        $rows = array_map(
            fn (Insight $insight): array => $presenter->present($insight, $range, $arabic),
            $found['insights'],
        );

        $unavailable = array_map(
            static fn (Unavailable $why): array => [
                'reason' => $why->reason,
                'said' => $why->said,
                'needs' => $why->needs,
                'has' => $why->has,
            ],
            $found['unavailable'],
        );

        $all = $rows;

        if (isset($validated['severity'])) {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => $row['severity'] === $validated['severity'],
            ));
        }

        // One query for the whole list. A decision lookup per card is how a screen acquires a dozen
        // queries nobody notices until there are a hundred cards.
        $filed = $this->decisions->forFindings($user, array_map(
            static fn (array $row): string => (string) $row['fingerprint'],
            $rows,
        ));

        $dismissed = 0;
        $shown = [];

        foreach ($rows as $row) {
            $decision = $filed[(string) $row['fingerprint']] ?? null;

            if ($decision !== null && $decision->state === InsightDecision::DISMISSED) {
                $dismissed++;

                if (! (bool) ($validated['include_dismissed'] ?? false)) {
                    continue;
                }
            }

            $row['decision'] = $decision === null ? null : [
                'state' => $decision->state,
                'note' => $decision->note,
                'follow_up_on' => $decision->follow_up_on?->toDateString(),
                'decided_at' => $decision->updated_at?->toIso8601String(),
            ];

            $shown[] = $row;
        }

        return response()->json([
            'data' => $shown,
            'meta' => [
                'companies' => $companies->ids(),
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
                'range' => $range,
                // Named so a screen can say "six checks ran, two could not".
                'ran' => $found['ran'],
                'withheld' => $found['withheld'],
                'unavailable' => (object) $unavailable,
                // Counted over what was returned. The unfiltered totals used to live here,
                // which put "2 urgent" in the ledger above a screen saying nothing needed
                // the reader — a contradiction, and the sort that makes a person stop
                // believing the figures underneath it.
                'counts' => [
                    'urgent' => $this->countShown($shown, Insight::URGENT),
                    'notable' => $this->countShown($shown, Insight::NOTABLE),
                    'informational' => $this->countShown($shown, Insight::INFORMATIONAL),
                ],
                // How many of this period's findings this reader has already acknowledged. Named
                // rather than left to be inferred from the difference between `counts` and `found`,
                // because a screen that says "3 dismissed" gives the owner a way back to them.
                'dismissed' => $dismissed,
                // What the period holds, before `severity` narrowed it: a client that filters
                // can say "showing one of two urgent". Identical to `counts` when nothing was
                // filtered, which is every request the dashboard makes.
                'found' => [
                    'urgent' => $this->countShown($all, Insight::URGENT),
                    'notable' => $this->countShown($all, Insight::NOTABLE),
                    'informational' => $this->countShown($all, Insight::INFORMATIONAL),
                ],
                // A statement about the period, not about the filter: a severity that matched
                // nothing is still a period in which something was found.
                'state' => $all === [] && $unavailable === []
                    ? 'nothing_found'
                    : 'ok',
            ],
        ]);
    }

    /**
     * Counted over what was returned, dismissals already removed.
     *
     * @param  list<array<string, mixed>>  $shown
     */
    private function countShown(array $shown, string $severity): int
    {
        return count(array_filter($shown, static fn (array $row): bool => $row['severity'] === $severity));
    }

    // ----------------------------------------------------------------- the decision workspace

    /**
     * Dismiss a finding, save it, or mark it for follow-up.
     *
     * V3 §39's three verbs, and one row per reader per finding: changing one's mind replaces the
     * decision rather than adding a second. Nothing here recomputes the finding, and nothing stores
     * its figures - the identity is validated in `InsightDecisionRequest` and the evidence is
     * measured again when the finding is read back.
     */
    public function decide(InsightDecisionRequest $request): JsonResponse
    {
        $decision = $this->decisions->recordParts(
            $request->user(),
            (string) $request->validated('kind'),
            $request->validated('subject'),
            $request->companyIds(),
            $request->period(),
            (string) $request->validated('state'),
            $request->validated('note'),
            $request->validated('follow_up_on'),
        );

        return response()->json(['data' => $this->presentDecision($decision)], 201);
    }

    /**
     * Undo a decision, so the finding is shown again.
     *
     * Resolved through this reader's own rows, so another reader's decision is a 404 rather than a
     * 403: confirming that a row exists is itself a disclosure, and there is nothing for a reader to
     * learn about what their colleagues have dismissed.
     */
    public function undo(Request $request, int $decision): JsonResponse
    {
        $user = $request->user();

        $row = InsightDecision::query()
            ->where('user_id', $user->id)
            ->findOrFail($decision);

        $this->decisions->forget($user, $row);

        return response()->json(null, 204);
    }

    /**
     * The workspace: what this reader saved and what they marked for follow-up.
     *
     * Dismissals are left out unless asked for, because a list of everything a person has ever
     * acknowledged is not a workspace. Each row carries the identity of the finding and the reader's
     * own note - not a copy of the figures, which are recomputed wherever the finding is shown.
     */
    public function decisions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'state' => ['sometimes', Rule::in(InsightDecision::STATES)],
        ]);

        $rows = $this->decisions->workspace($request->user(), $validated['state'] ?? null);

        // One lookup for the whole workspace rather than one per card, bounded by the companies
        // the reader holds now: a decision kept about a company since taken away shows its id.
        $names = SubjectNames::for($rows, $this->companies->grantedIds());

        return response()->json([
            'data' => $rows->map(fn (InsightDecision $row): array => $this->presentDecision($row, $names))->all(),
            'meta' => [
                'counts' => [
                    'saved' => $rows->where('state', InsightDecision::SAVED)->count(),
                    'follow_up' => $rows->where('state', InsightDecision::FOLLOW_UP)->count(),
                ],
                'note' => 'A saved finding keeps its identity and not its figures. Opening it measures the period again, so a figure here is never a stale copy.',
                'note_ar' => 'الملاحظة المحفوظة تحتفظ بهويتها لا بأرقامها. وفتحها يعيد قياس الفترة، فلا يكون أي رقم هنا نسخة قديمة.',
            ],
        ]);
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function presentDecision(InsightDecision $decision, array $names = []): array
    {
        return [
            'id' => (int) $decision->id,
            'kind' => $decision->kind,
            'subject' => $decision->subject,
            // What the subject is, where it names a record the reader may still see. Null where
            // the subject is already a word, where the record has gone, or where the reader no
            // longer holds its company — the screen then shows nothing rather than a bare id.
            'subject_name' => $names[$decision->kind.':'.$decision->subject] ?? null,
            'state' => $decision->state,
            'note' => $decision->note,
            'follow_up_on' => $decision->follow_up_on?->toDateString(),
            'period' => [
                'start' => $decision->period_start?->toDateString(),
                'end' => $decision->period_end?->toDateString(),
            ],
            'companies' => array_map(intval(...), (array) $decision->company_ids),
            'fingerprint' => $decision->fingerprint,
            'decided_at' => $decision->updated_at?->toIso8601String(),
        ];
    }
}

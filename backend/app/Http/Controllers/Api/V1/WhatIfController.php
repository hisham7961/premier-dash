<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\ScenarioComparison;
use App\Domain\Intelligence\WhatIf\ScenarioDefinition;
use App\Domain\Intelligence\WhatIf\ScenarioLibrary;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Reporting\ScenarioView;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Requests\WhatIfCompareRequest;
use App\Http\Requests\WhatIfRequest;
use App\Http\Requests\WhatIfScenarioRequest;
use App\Http\Requests\WhatIfScenarioUpdateRequest;
use App\Http\Support\SpokenValidator;
use App\Models\User;
use App\Models\WhatIfScenario;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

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
    public function __construct(
        private readonly SimulationEngine $engine,
        private readonly ScenarioLibrary $library,
        private readonly ScenarioComparison $comparison,
    ) {}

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
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
                'range' => [
                    'start' => $context->range->start->toDateString(),
                    'end' => $context->range->end->toDateString(),
                ],
                'synced' => $this->syncedAt(),
                'is_simulated' => true,
            ]),
        ]);
    }

    // ------------------------------------------------------------------- §36's saved scenarios

    /** Everything this reader may run: their own, then what somebody shared. */
    public function scenarios(AnalyticsRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        $reader = $request->user();

        return response()->json([
            'data' => $this->library->all($reader)
                ->map(fn (WhatIfScenario $scenario): array => $this->library->present($scenario, $reader))
                ->values(),
            'meta' => array_merge($this->rules($reader), [
                'comparison_limit' => ScenarioLibrary::COMPARISON_LIMIT,
                'holds_no_figures' => 'A saved scenario holds a supposition and never an answer. '
                    .'Running one resolves every company and every permission against whoever runs '
                    .'it, so sharing a scenario shares the question and not the money.',
                'holds_no_figures_ar' => 'يحتفظ السيناريو المحفوظ بافتراض لا بجواب. وتشغيله يحسم كل '
                    .'شركة وكل صلاحية أمام من يشغّله، فمشاركته مشاركة للسؤال لا للمال.',
            ]),
        ]);
    }

    /** Save one. Saving again under a name you have used overwrites it. */
    public function store(WhatIfScenarioRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        $this->refuseATakenName($request->user(), $request->scenarioName());

        $scenario = $this->library->save(
            $request->user(),
            $request->scenarioName(),
            $request->scenarioDescription(),
            $request->isShared(),
            $request->definition(),
        );

        return response()->json(
            ['data' => $this->library->present($scenario, $request->user())],
            201,
        );
    }

    /** Change what one supposes, or its name, description or sharing. Author only. */
    public function update(WhatIfScenarioUpdateRequest $request, int $scenario): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        $found = $this->library->find($scenario, $request->user());
        abort_if($found === null, 404);

        $changes = $request->changes();

        if (isset($changes['name'])) {
            $this->refuseATakenName($request->user(), $changes['name']);
        }

        if ($request->changesAssumptions()) {
            $changes['definition'] = $request->definition();
        }

        $updated = $this->library->update($found, $request->user(), $changes);

        // Somebody else's scenario is not editable, and saying "forbidden" would confirm whose it
        // is. A reader who may run it already knows it exists, so 403 is the honest answer here.
        abort_if($updated === null, 403, 'Only the author may change a scenario.');

        return response()->json(['data' => $this->library->present($updated, $request->user())]);
    }

    /** The legal simulator keeps its scenarios beside these, and a name is one slot across both. */
    private function refuseATakenName(User $author, string $name): void
    {
        if ($this->library->nameIsTaken($author, $name)) {
            throw ValidationException::withMessages([
                'name' => __('validation.unique', ['attribute' => SpokenValidator::nameOf('name')]),
            ]);
        }
    }

    public function destroy(AnalyticsRequest $request, int $scenario): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        $found = $this->library->find($scenario, $request->user());
        abort_if($found === null, 404);
        abort_unless($this->library->forget($found, $request->user()), 403, 'Only the author may delete a scenario.');

        return response()->json(['data' => ['id' => $scenario, 'deleted' => true]]);
    }

    /**
     * Run one saved scenario, answering in exactly the shape an ad-hoc simulation answers in.
     *
     * The period and the reporting currency come from the row, because replaying a supposition
     * under whatever period somebody is looking at now would answer a question nobody saved. The
     * companies and the permissions do not: those are the reader's own, every time.
     */
    public function run(AnalyticsRequest $request, int $scenario): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        $found = $this->library->find($scenario, $request->user());
        abort_if($found === null, 404);

        $definition = ScenarioDefinition::fromRow((array) $found->definition);

        if (! $definition->isRunnable()) {
            return response()->json([
                'message' => 'This scenario was saved in a shape this platform no longer runs.',
                'errors' => ['definition' => array_column($definition->problems, 'en')],
                'data' => ['scenario' => $this->library->present($found, $request->user())],
            ], 422);
        }

        $context = $request->metricContext()
            ->withRange($definition->dateRange())
            ->withCurrency($definition->currency ?? $request->metricContext()->reportingCurrency);

        $simulation = $this->engine->run($context, $definition->assumptions);
        $this->library->markRun($found);

        return response()->json([
            'data' => $simulation,
            'meta' => array_merge($this->rules($request->user()), [
                'scenario' => $this->library->present($found->fresh(['user:id,name']) ?? $found, $request->user()),
                'companies' => $context->companyIds,
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
                'range' => [
                    'start' => $context->range->start->toDateString(),
                    'end' => $context->range->end->toDateString(),
                ],
                'synced' => $this->syncedAt(),
                'is_simulated' => true,
            ]),
        ]);
    }

    /** Several saved scenarios side by side, with one baseline per period and currency. */
    public function compare(WhatIfCompareRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        $asked = $request->scenarioIds();
        $context = $request->metricContext();

        return response()->json([
            'data' => $this->comparison->compare(
                $this->library->findMany($asked, $request->user()),
                $context,
                $request->user(),
                $asked,
            ),
            'meta' => array_merge($this->rules($request->user()), [
                'companies' => $context->companyIds,
                'requested' => $asked,
                'comparison_limit' => ScenarioLibrary::COMPARISON_LIMIT,
                'synced' => $this->syncedAt(),
                'is_simulated' => true,
            ]),
        ]);
    }

    /**
     * The comparison as a file.
     *
     * Two permissions, as with every other file this platform writes: `finance.view` to read the
     * figures at all, and `reports.export` to take them out of the building. The file is built from
     * a fresh run rather than from anything the client sent, so it cannot disagree with the
     * comparison it came from.
     */
    public function export(WhatIfCompareRequest $request, ScenarioView $view, ReportRunner $runner): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        $format = $request->fileFormat();

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([
                'error' => 'pdf_unavailable',
                // @redaction-exempt — a fixed sentence about this server's own missing
                // capability, carrying no external input.
                'message' => (new MissingPdfBrowser)->getMessage(),
                'formats' => ['csv', 'xlsx'],
            ], 503);
        }

        $asked = $request->scenarioIds();
        $context = $request->metricContext();
        $comparison = $this->comparison->compare(
            $this->library->findMany($asked, $request->user()),
            $context,
            $request->user(),
            $asked,
        );

        $export = $runner->runView(
            $request->user(),
            $format,
            // The question on the audit row: "somebody exported a comparison" is not an answer to
            // "which figures left the building"; this is.
            [
                'view' => 'what_if_scenarios',
                'companies' => $context->companyIds,
                'scenarios' => $asked,
                'periods' => array_values(array_unique(array_column($comparison['scenarios'], 'period'))),
            ],
            [
                'locale' => app()->getLocale(),
                'period' => CarbonImmutable::now(BusinessTime::zone())->toDateString(),
                'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'),
                'synced' => $this->syncedAt(),
            ],
            fn (string $locale): array => $view->build($comparison, $locale),
        );

        return response()->json([
            'data' => [
                'id' => $export->id,
                'format' => $export->format,
                'status' => $export->status,
                'row_count' => $export->row_count,
                'file_size' => $export->file_size,
                'expires_at' => $export->expires_at?->toIso8601String(),
                'download_url' => $export->status === 'completed'
                    ? url('/api/v1/exports/download/'.$export->download_token)
                    : null,
            ],
            'meta' => [
                'scenarios' => count($comparison['scenarios']),
                'comparable' => $comparison['comparable'],
                'retention_hours' => (int) config('premier.exports.retention_hours', 48),
                'nothing_in_it_is_an_accounting_figure' => 'A file of suppositions. Only the '
                    .'measured columns are accounting figures, nothing in it was posted, and '
                    .'nothing was written to Odoo.',
                'nothing_in_it_is_an_accounting_figure_ar' => 'ملف افتراضات. الأعمدة المقاسة وحدها '
                    .'أرقام محاسبية، ولم يُقيَّد شيء منه ولم يُكتب شيء في أودو.',
            ],
        ], 201);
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
            /*
             * §36's rule, in the owner's words rather than the brief's.
             *
             * A sentence that opens "Section 36 forbids" tells a reader this platform has rules
             * and not why the answer would be wrong without one. The rule is that a price change
             * nobody reacts to is an assumption of its own, and an unstated assumption is the
             * kind a scenario quietly gets its confidence from.
             */
            'requires_volume_because' => 'A price change that nobody reacts to is itself an '
                .'assumption, so an assumption about what a customer pays arrives with one about '
                .'how much they buy. Nought — they buy exactly as much — is a valid answer, and '
                .'saying it is different from not being asked.',
            'requires_volume_because_ar' => 'تغيّر السعر الذي لا يتفاعل معه أحد هو افتراض بذاته، '
                .'لذا يصل الافتراض عمّا يدفعه العميل ومعه افتراض عن مقدار شرائه. والصفر — أي أن '
                .'يشتري القدر نفسه — جواب صحيح، وقوله يختلف عن ألا يُسأل عنه.',
            'permissions' => [
                Permissions::FINANCE_VIEW_PROFIT => $user?->hasPermission(Permissions::FINANCE_VIEW_PROFIT) ?? false,
                Permissions::FINANCE_VIEW_EXPENSES => $user?->hasPermission(Permissions::FINANCE_VIEW_EXPENSES) ?? false,
            ],
        ];
    }

    /** When the mirrored data behind these figures was last refreshed, in business time. */
    private function syncedAt(): ?string
    {
        // Scoped to the accounts in the reader's own scope, and the OLDEST successful step of
        // each: see `ProvenanceLine`, which implements both halves of the rule once. Read
        // unscoped off the checkpoints, this reported the newest step of every account — so a
        // figure drawn from an account a month behind carried another account's freshness.
        return app(ProvenanceLine::class)->statedAt();
    }
}

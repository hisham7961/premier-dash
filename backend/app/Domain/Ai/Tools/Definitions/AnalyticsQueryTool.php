<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Reporting\FigureStates;
use App\Domain\Support\Redactor;

/**
 * The one tool that returns figures — through the same engine every screen uses.
 *
 * This is where the architecture earns its keep. The model does not get a database, a query
 * language or a table name. It gets the vocabulary of the metric and dimension registries, and
 * the engine turns that into SQL exactly as it does for the dashboard, the Statistics Centre
 * and the exports. So the answer a conversation gives and the figure on the screen behind it
 * are the same number by construction, not by coincidence — and the brief's rule that *"for
 * the same scope and definition, identical financial figures must produce identical results"*
 * holds across the AI too.
 *
 * Two consequences worth stating.
 *
 * **The arithmetic is not the model's.** Totals, margins and growth are computed in PHP with
 * decimal arithmetic before anything is sent: *"Do not rely on LLM arithmetic for authoritative
 * financial results."* The model reads figures and explains them; it does not produce them.
 *
 * **The scope is not the model's either.** There is no `company` argument and there will not
 * be one. Companies come from the context the server resolved, and a model asking about a
 * company this reader cannot see gets the reader's own scope, not an error that confirms the
 * company exists.
 */
final class AnalyticsQueryTool implements AiTool, OpensMore
{
    public function __construct(
        private readonly QueryEngine $engine,
        private readonly ComparisonEngine $comparisons,
    ) {}

    public function key(): string
    {
        return 'query_metrics';
    }

    public function purpose(): string
    {
        return 'Read business figures: one or more metrics, optionally broken down by dimensions and '
            .'optionally compared with an earlier period. Use list_metrics first if you are not sure a '
            .'name exists. All arithmetic is done by the application — read the figures it returns and do '
            .'not recompute them. The companies in scope are decided by the signed-in user, not by this call.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'metrics' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Metric ids from list_metrics, e.g. ["revenue","gross_profit"].',
                    'maxItems' => AnalyticsQuery::MAX_METRICS,
                ],
                'dimensions' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Dimension ids to break the figures down by, e.g. ["customer"]. Omit for a single total.',
                    'maxItems' => AnalyticsQuery::MAX_DIMENSIONS,
                ],
                'range' => [
                    'type' => 'string',
                    'description' => 'A named period such as last_30_days, this_month, previous_month, this_year. Use "custom" with start and end for anything else.',
                ],
                'start' => ['type' => 'string', 'description' => 'YYYY-MM-DD. Required when range is custom.'],
                'end' => ['type' => 'string', 'description' => 'YYYY-MM-DD. Required when range is custom.'],
                'grain' => [
                    'type' => 'string',
                    'enum' => Grain::all(),
                    'description' => 'Time bucket, when breaking down over time.',
                ],
                'compare' => [
                    'type' => 'string',
                    // Not `ComparisonMode::all()`. That list includes `custom`, which needs two
                    // dates of its own, and this tool declares no argument to carry them — so a
                    // model offered `custom` could only ever be refused for omitting dates it
                    // had no way to send. A schema may not name a value the tool cannot serve.
                    'enum' => array_values(array_diff(ComparisonMode::all(), [ComparisonMode::CUSTOM])),
                    'description' => 'Compare the period with an earlier one. Use same_period_last_year for a year-on-year reading.',
                ],
                'sort' => ['type' => 'string', 'description' => 'Metric id to order by.'],
                'direction' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'How many groups to return. Defaults to 10 and is capped.',
                    'minimum' => 1,
                    'maximum' => 100,
                ],
                'tax' => ['type' => 'string', 'enum' => TaxPresentation::all()],
            ],
            'required' => ['metrics'],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Grouped by customer, supplier or salesperson, this returns names. It does not always
        // — an ungrouped total names nobody — but the declaration is for every call, because
        // the model picks the grouping after the model has already been chosen.
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        return Permissions::DASHBOARD_VIEW;
    }

    /**
     * Each figure costs what the dashboard asks for it, and is dropped here where the reader has not got it.
     * So does a grouping that names people.
     */
    public function opens(array $arguments): array
    {
        return [
            ...MetricRegistry::permissionsBehind((array) ($arguments['metrics'] ?? [])),
            ...DimensionPermissions::behind((array) ($arguments['dimensions'] ?? [])),
        ];
    }

    /**
     * Read the figures, or refuse in words the orchestrator can act on.
     *
     * Everything the model wrote is read inside one `try`, and every way that reading can fail
     * leaves as a `ToolRefused`. The alternative is not a thin answer — it is no answer at all:
     * an exception thrown here passes straight through `ToolRegistry::invoke()`, which does not
     * wrap `run()`, and out of `Answerer::answer()`, which catches only `ToolRefused` and
     * `AiGatewayException`. The turn then ends as a 422 with no assistant message written, and
     * the budget reservation taken before the first call is neither released nor settled: the
     * reader's allowance keeps a hold for a turn that produced nothing. §26 requires every
     * invocation to fail safely, §30 requires the loop to stay bounded, and a refusal the model
     * can read is also the only outcome that lets it ask for something that exists.
     */
    public function run(array $arguments, ToolContext $context): ToolResult
    {
        try {
            $range = EngineReading::range($arguments);

            // The same validated construction the HTTP endpoint uses, with the *context's* user:
            // metric permissions are checked inside, against the reader, not against anything
            // the model asserted about itself.
            $query = AnalyticsQuery::fromArray([
                'metrics' => $arguments['metrics'] ?? [],
                'dimensions' => $arguments['dimensions'] ?? [],
                'grain' => Argument::text($arguments, 'grain'),
                'tax' => Argument::text($arguments, 'tax'),
                'sort' => Argument::text($arguments, 'sort'),
                'direction' => Argument::text($arguments, 'direction') ?? 'desc',
                // A model asking for everything gets a readable page, not a dump that fills the
                // context window with rows nobody will read.
                'limit' => Argument::whole($arguments, 'limit', 10, 1, 100),
                'totals' => true,
            ], $context->user, $range);

            $metricContext = MetricContext::from(
                app(CompanyContext::class),
                $range,
                $context->currency,
                false,
            );

            // Inside the try, because this is where the model's own word for a comparison is
            // read and where the engine decides whether the comparison can honestly be made at
            // all. A snapshot metric set beside last year, or a mode nobody defined, is a
            // correctable mistake and not the end of the conversation.
            $compare = Argument::text($arguments, 'compare') ?? ComparisonMode::NONE;

            $snapshot = $this->snapshotNote($query, $range);
            $together = self::together(count($metricContext->companyIds));

            if ($compare !== ComparisonMode::NONE) {
                $paired = $this->comparisons->run($query, $metricContext, $compare, null, null);
                $remark = EngineReading::remark(
                    static fn (bool $arabic): FigureStates => FigureStates::ofPairs($paired['rows'], $paired['totals'], $query->metrics, $arabic),
                    $query->metrics,
                    $snapshot,
                );

                return $this->result($query, $paired['rows'], $remark, [
                    'totals' => EngineReading::plain($paired['totals']),
                    'total_groups' => $paired['total_groups'],
                    'period' => EngineReading::plain($paired['current']->meta['range'] ?? null),
                    'currency' => $paired['current']->meta['currency'] ?? null,
                    'comparison' => EngineReading::plain($paired['meta']),
                    ...array_intersect_key($paired['current']->meta, ['order_note' => true]),
                    ...$together,
                ]);
            }

            $result = $this->engine->run($query, $metricContext);
            $remark = EngineReading::remark(static fn (bool $arabic): FigureStates => FigureStates::of($result, false, $arabic), $query->metrics, $snapshot);

            return $this->result($query, $result->rows, $remark, [
                'totals' => EngineReading::plain($result->totals),
                'total_groups' => $result->totalGroups,
                // `range`, which is the key the engine writes. Read as `period` this was `null`
                // on every answer the assistant has ever given, so the model was handed figures
                // with no period attached and wrote the period from the question instead.
                'period' => EngineReading::plain($result->meta['range'] ?? null),
                'currency' => $result->meta['currency'] ?? null,
                // What an order of quantities in several kinds of unit is worth, where they are ordered.
                ...array_intersect_key($result->meta, ['order_note' => true]),
                ...$together,
            ]);
        } catch (InvalidAnalyticsQuery $e) {
            // Back to the model as a tool result it can act on: a mistyped metric is a thing it
            // can correct on the next call, and the alternative is an invented figure. Through
            // the redactor on the way, because this sentence reaches further than a log does.
            throw ToolRefused::badArguments(Redactor::string($e->getMessage()));
        }
    }

    /**
     * The engine's answer as something a model can read, with the identities pulled out of it.
     *
     * Both halves live in `EngineReading`, because `run_report` needs exactly the same two
     * things over exactly the same rows. What stays here is what is particular to this tool:
     * which dimensions it was asked to group by, and therefore what it may hand back.
     *
     * @param  iterable<ResultRow|array<string, mixed>>  $rows  Engine rows, or the comparison
     *                                                          engine's already-paired ones.
     * @param  array{note: array{en: string, ar: string}|null, direction: string|null, doubted: list<string>}  $remark
     * @param  array<string, mixed>  $meta
     */
    private function result(AnalyticsQuery $query, iterable $rows, array $remark, array $meta): ToolResult
    {
        // Every identifying dimension in the grouping, not the first of them. A query grouped
        // by product and customer carries two names per row and both have to be withheld.
        $identifying = EngineReading::identifying($query->dimensions);

        // One walk, in `EngineReading`, shared with `run_report`: plain rows out, and the
        // identities out with them. See that class for why it is only ever walked once.
        $read = EngineReading::walk($rows, $identifying);
        $flat = $read['rows'];

        return new ToolResult(
            // `columns` names what each number in `rows` is, in both languages, from the same
            // registries the dashboard reads. It is for the model — a column list stops it
            // guessing what "revenue" was measured in — and it is what lets the answer carry
            // the measured rows as a table the application built rather than as prose the
            // model wrote about them.
            data: [
                'columns' => EngineReading::columns($query->dimensions, $query->metrics, isset($flat[0]['period'])),
                'rows' => $flat,
                ...$meta,
            ],
            // Derived from what was actually read rather than declared once, so a new dimension
            // cannot accidentally widen what leaves the building.
            classification: $identifying === [] ? Classification::INTERNAL : Classification::CONFIDENTIAL,
            entities: $read['entities'],
            sources: $read['sources'],
            note: $remark['note'],
            direction: $remark['direction'],
            doubted: $remark['doubted'],
        );
    }

    /**
     * What figures of several companies at once are, for whoever writes the sentence around them.
     *
     * They add up what each company recorded. A consolidation takes out what the companies owe and
     * sell each other, and is a report of its own that people prepare and approve: this is not one, and
     * a model that is not told so calls it one.
     *
     * @return array<string, mixed> nothing where there is one company
     */
    private static function together(int $companies): array
    {
        return $companies < 2 ? [] : [
            'adds_up' => ['companies' => $companies, 'is_a_consolidation' => false, 'what_they_owe_each_other_is_left_in' => true],
        ];
    }

    /**
     * The caveat a subscription figure needs when it is asked about a period that has ended.
     *
     * Recurring revenue, live subscriptions and the figures beside them are snapshots: the mirror
     * holds what each subscription is worth *now* and this platform keeps no reconstruction of
     * what it was worth in March. Ask the engine for last month and it answers with today's
     * figure, correctly — the period narrows nothing, because there is nothing in the fact table
     * to narrow. On a screen that is obvious, because the figure sits under a label that says
     * snapshot. In a conversation it is not obvious at all: a model handed `230.000` and the
     * words "last month" will write *"recurring revenue last month was 230"*, which is a sentence
     * about a measurement nobody took.
     *
     * So the application says it, rather than hoping the model infers it, and points at the tool
     * that can answer the question actually being asked. §17: *"clearly distinguish historical
     * coverage from newly collected observations"*. The movement bridge is built on observations
     * and refuses a window it did not observe; this figure is not, and must not be read as though
     * it were.
     *
     * Inventory is deliberately not caught by this. Stock figures are snapshots too, but the
     * engine reconstructs them as at the date asked about from the movements it mirrored, so a
     * past date is a measurement and not today's number wearing a past date's label.
     *
     * @return array{en: string, ar: string}|null
     */
    private function snapshotNote(AnalyticsQuery $query, DateRange $range): ?array
    {
        if ($range->end->toDateString() >= BusinessTime::today()->toDateString()) {
            return null;
        }

        $snapshots = array_values(array_filter(
            $query->metrics,
            static function (string $id): bool {
                if (! MetricRegistry::has($id)) {
                    return false;
                }

                $definition = MetricRegistry::get($id);

                return $definition->source === FactSource::SUBSCRIPTIONS
                    && $definition->aggregation !== Aggregation::RATIO;
            },
        ));

        if ($snapshots === []) {
            return null;
        }

        $names = implode(', ', array_map(static fn (string $id): string => MetricRegistry::get($id)->label, $snapshots));
        $namesAr = implode('، ', array_map(static fn (string $id): string => MetricRegistry::get($id)->labelAr, $snapshots));
        $ended = $range->end->toDateString();

        return [
            'en' => "{$names}: a snapshot of how the subscriptions stand today, not a measurement of "
                ."the period ending {$ended}. This platform keeps no reconstruction of what a "
                .'subscription was worth on a past date, so do not describe this figure as that '
                ."period's. For what changed between two dates — new, expansion, contraction, churn "
                .'— call subscription_intelligence, which is built on dated observations and refuses '
                .'a window it did not observe.',
            'ar' => "{$namesAr}: لقطة لوضع الاشتراكات اليوم، لا قياساً للفترة المنتهية في {$ended}. "
                .'لا تحتفظ هذه المنصة بإعادة بناء لقيمة الاشتراك في تاريخ ماضٍ، فلا تَصِف هذا الرقم '
                .'على أنه رقم تلك الفترة. ولمعرفة ما تغيّر بين تاريخين — جديد وتوسّع وانكماش وتسرّب — '
                .'استدعِ subscription_intelligence، فهو مبني على ملاحظات مؤرَّخة ويرفض نافذة لم يلاحظها.',
        ];
    }
}

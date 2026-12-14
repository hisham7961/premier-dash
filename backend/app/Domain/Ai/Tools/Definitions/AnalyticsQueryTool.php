<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Support\Redactor;
use Carbon\CarbonImmutable;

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
final class AnalyticsQueryTool implements AiTool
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
                    'enum' => ComparisonMode::all(),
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

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $range = $this->range($arguments);

        try {
            // The same validated construction the HTTP endpoint uses, with the *context's* user:
            // metric permissions are checked inside, against the reader, not against anything
            // the model asserted about itself.
            $query = AnalyticsQuery::fromArray([
                'metrics' => $arguments['metrics'] ?? [],
                'dimensions' => $arguments['dimensions'] ?? [],
                'grain' => $arguments['grain'] ?? null,
                'tax' => $arguments['tax'] ?? null,
                'sort' => $arguments['sort'] ?? null,
                'direction' => $arguments['direction'] ?? 'desc',
                // A model asking for everything gets a readable page, not a dump that fills the
                // context window with rows nobody will read.
                'limit' => min(100, max(1, (int) ($arguments['limit'] ?? 10))),
                'totals' => true,
            ], $context->user, $range);
        } catch (InvalidAnalyticsQuery $e) {
            // Back to the model as a tool result it can act on: a mistyped metric is a thing it
            // can correct on the next call, and the alternative is an invented figure. Through
            // the redactor on the way, because this sentence reaches further than a log does.
            throw ToolRefused::badArguments(Redactor::string($e->getMessage()));
        }

        $metricContext = MetricContext::from(
            app(CompanyContext::class),
            $range,
            $context->currency,
            false,
        );

        $compare = (string) ($arguments['compare'] ?? ComparisonMode::NONE);

        if ($compare !== ComparisonMode::NONE) {
            $paired = $this->comparisons->run($query, $metricContext, $compare, null, null);

            return $this->result($query, $paired['rows'], [
                'totals' => $this->plain($paired['totals']),
                'total_groups' => $paired['total_groups'],
                'period' => $paired['current']->meta['period'] ?? null,
                'currency' => $paired['current']->meta['currency'] ?? null,
                'comparison' => $this->plain($paired['meta']),
            ]);
        }

        $result = $this->engine->run($query, $metricContext);

        return $this->result($query, $result->rows, [
            'totals' => $this->plain($result->totals),
            'total_groups' => $result->totalGroups,
            'period' => $result->meta['period'] ?? null,
            'currency' => $result->meta['currency'] ?? null,
        ]);
    }

    /**
     * Flatten the engine's answer into something a model can read, and pull the identities out
     * of it on the way past.
     *
     * The engine hands back `ResultRow` and `Metric` objects and a generator of rows, which is
     * right for a controller that is about to serialise them and wrong for this: the rows have
     * to be walked once, here, both to turn them into plain data and to collect which entity
     * each row is about. Walking them for the entities and then expecting them to still be
     * there for the payload is how a generator yields nothing the second time.
     *
     * Identity comes from `keys`, which holds the record's own id, and the readable name from
     * `labels`. That is what makes minimisation work by identity rather than by matching
     * strings in finished text, and what makes a citation resolve: the id in a source is the
     * id the engine grouped by.
     *
     * @param  iterable<ResultRow>  $rows
     * @param  array<string, mixed>  $meta
     */
    private function result(AnalyticsQuery $query, iterable $rows, array $meta): ToolResult
    {
        $identifying = array_values(array_intersect(
            $query->dimensions,
            ['customer', 'customer_group', 'supplier', 'salesperson', 'sales_team', 'product', 'variant', 'brand'],
        ));

        $dimension = $identifying[0] ?? null;
        $kind = $dimension === null ? null : $this->kindOf($dimension);

        $flat = [];
        $entities = [];
        $sources = [];

        foreach ($rows as $row) {
            $plain = ['metrics' => $this->plain($row->metrics)];

            if ($row->bucket !== null) {
                $plain['period'] = $row->bucket;
            }

            if ($row->labels !== []) {
                $plain['group'] = $row->labels;
            }

            $flat[] = $plain;

            if ($dimension === null) {
                continue;
            }

            $id = $row->keys[$dimension] ?? null;
            $label = $row->labels[$dimension] ?? null;

            if ($id === null) {
                continue;
            }

            $entities[] = ['kind' => $kind, 'id' => $id, 'name' => $label === null ? null : (string) $label];
            // Built here, from the record's own identifier. The model never composes one — and
            // the link is this application's own route, resolved from the kind, so a citation
            // opens the record it names and cannot be made to point anywhere else.
            $sources[] = [
                'kind' => $kind,
                'id' => $id,
                'label' => (string) ($label ?? $id),
                'href' => $this->route($kind, $id),
            ];
        }

        return new ToolResult(
            // `columns` names what each number in `rows` is, in both languages, from the same
            // registries the dashboard reads. It is for the model — a column list stops it
            // guessing what "revenue" was measured in — and it is what lets the answer carry
            // the measured rows as a table the application built rather than as prose the
            // model wrote about them.
            data: ['columns' => $this->columns($query, $flat), 'rows' => $flat, ...$meta],
            // Derived from what was actually read rather than declared once, so a new dimension
            // cannot accidentally widen what leaves the building.
            classification: $dimension === null ? Classification::INTERNAL : Classification::CONFIDENTIAL,
            entities: $entities,
            sources: $sources,
        );
    }

    /**
     * One entry per column in `rows`, in the order a table would show them.
     *
     * Labels come from the metric and dimension registries, so the assistant and the Statistics
     * Centre cannot disagree about what a column is called. *"Maintain one authoritative source
     * for metric definitions."*
     *
     * @param  list<array<string, mixed>>  $flat
     * @return list<array<string, mixed>>
     */
    private function columns(AnalyticsQuery $query, array $flat): array
    {
        $columns = [];

        if (isset($flat[0]['period'])) {
            $columns[] = ['key' => 'period', 'kind' => 'period', 'label' => 'Period', 'label_ar' => 'الفترة'];
        }

        foreach ($query->dimensions as $dimension) {
            if (! DimensionRegistry::has($dimension)) {
                continue;
            }

            $definition = DimensionRegistry::get($dimension);

            $columns[] = [
                'key' => $dimension,
                'kind' => 'dimension',
                'label' => $definition->label,
                'label_ar' => $definition->labelAr,
            ];
        }

        foreach ($query->metrics as $metric) {
            if (! MetricRegistry::has($metric)) {
                continue;
            }

            $definition = MetricRegistry::get($metric);

            $columns[] = [
                'key' => $metric,
                'kind' => 'metric',
                'label' => $definition->label,
                'label_ar' => $definition->labelAr,
                'value_type' => $definition->valueType,
                'unit' => $definition->unit,
            ];
        }

        return $columns;
    }

    /** Engine value objects as plain data. */
    private function plain(mixed $value): mixed
    {
        if ($value instanceof \JsonSerializable) {
            return $this->plain($value->jsonSerialize());
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->plain($item), $value);
        }

        return $value;
    }

    /**
     * Where a cited record lives in this application, or null when it has no page of its own.
     *
     * Only the kinds with a real detail screen get a link. A brand or a sales team is a
     * grouping, not a record, and a citation that opened a 404 would be worse than one that
     * stayed a label.
     */
    private function route(string $kind, mixed $id): ?string
    {
        return match ($kind) {
            'customer' => '/customers/'.$id,
            'product' => '/products/'.$id,
            'supplier' => '/suppliers/'.$id,
            default => null,
        };
    }

    private function kindOf(string $dimension): string
    {
        return match ($dimension) {
            'supplier' => 'supplier',
            'product', 'variant' => 'product',
            'brand' => 'brand',
            'salesperson', 'sales_team' => 'person',
            default => 'customer',
        };
    }

    /** @param array<string, mixed> $arguments */
    private function range(array $arguments): DateRange
    {
        $preset = (string) ($arguments['range'] ?? 'last_30_days');

        if ($preset !== 'custom') {
            return in_array($preset, DateRange::presets(), true)
                ? DateRange::preset($preset)
                : DateRange::preset('last_30_days');
        }

        $start = (string) ($arguments['start'] ?? '');
        $end = (string) ($arguments['end'] ?? '');

        if ($start === '' || $end === '') {
            throw ToolRefused::badArguments('A custom range needs both start and end, as YYYY-MM-DD.');
        }

        // Strictly YYYY-MM-DD. Carbon will happily read "last tuesday" and "today", and a range
        // silently resolved from words the schema never offered is a range nobody chose: the
        // answer would then describe a period the question did not ask about.
        foreach ([$start, $end] as $date) {
            if (preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date) !== 1) {
                throw ToolRefused::badArguments('Dates must be written as YYYY-MM-DD. Received: '.$date);
            }
        }

        try {
            $range = DateRange::of(CarbonImmutable::parse($start), CarbonImmutable::parse($end), 'custom');
        } catch (\Throwable) {
            throw ToolRefused::badArguments('Those dates could not be read. Use YYYY-MM-DD.');
        }

        if ($range->days() > 1830) {
            throw ToolRefused::badArguments('That range is longer than five years. Ask about a narrower period.');
        }

        return $range;
    }
}

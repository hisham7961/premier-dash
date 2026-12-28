<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\MissingPermission;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Models\User;
use Closure;
use JsonSerializable;
use LogicException;

/**
 * A validated analytical question.
 *
 * Nothing executable crosses the wire. The client names metrics, dimensions, a grain, filters and
 * a sort, all of which are checked against the registries here; the SQL is written by this
 * codebase from those names alone. There is no path by which a caller — a person, the mobile app,
 * or a language model — can reach the database with an expression of their own.
 *
 * Construction either produces a legal query or throws `InvalidAnalyticsQuery`, which the HTTP
 * layer turns into a 422 naming the offending field. A query object that exists is a query that
 * may be run.
 */
final class AnalyticsQuery implements JsonSerializable
{
    public const MAX_DIMENSIONS = 3;

    public const MAX_METRICS = 12;

    public const MAX_LIMIT = 500;

    /** Beyond this many groups the engine refuses rather than folding for a minute. */
    public const MAX_GROUPS = 20000;

    /**
     * Beyond this many rows the converting path refuses, which is a different ceiling from
     * MAX_GROUPS and used to be the same one.
     *
     * Converting money cannot be done in the database: a rate belongs to a currency, a date
     * and a company, so the engine groups by those three on top of whatever the caller asked
     * for, and folds the pieces back together in PHP. That fold is strictly finer than the
     * answer. How much finer is the number of distinct dates each group spans times the
     * currencies times the companies, which for a question with no time axis is the whole
     * range: a year of daily trade in two currencies fans one result row out into some
     * hundreds.
     *
     * Checking that fan-out against MAX_GROUPS refused questions whose answers were nowhere
     * near it. Measured on this engine, 700 customers over fifteen days in two currencies is
     * a 700-row answer folded from 21,000 rows, so a breakdown the client could render in
     * one page came back as `result_too_large` and nothing else. The result ceiling now
     * governs the result, and the fold has its own, set where the fold itself stops being
     * something a request should do synchronously rather than where the answer stops fitting.
     *
     * Where that is: the same measurement timed the whole 21,000-row question at 0.90s in
     * this container, database round trip included, which is about 43 microseconds a row. A
     * hundred thousand rows is therefore some four seconds — slow for an unusual question and
     * still an answer, where the next order of magnitude would be most of a minute and should
     * be refused. `premier.analytics.max_fold_rows` overrides it for an operator whose
     * hardware measures differently, and for the test that has to reach the ceiling without
     * seeding a hundred thousand facts to do it.
     *
     * MAX_GROUPS stays a constant: it also caps a page and bounds the unpaged comparison
     * read, so it is part of the API's contract rather than a property of the machine.
     */
    public const MAX_FOLD_ROWS = 100000;

    /**
     * @param  list<string>  $metrics  In the order the caller wants them displayed.
     * @param  list<string>  $dimensions  Non-time groupings, outermost first.
     * @param  array<string, list<scalar>>  $filters  Dimension id to the values kept.
     */
    private function __construct(
        public readonly array $metrics,
        public readonly array $dimensions,
        public readonly ?string $grain,
        public readonly array $filters,
        public readonly string $taxPresentation,
        public readonly ?string $sortMetric,
        public readonly string $sortDirection,
        public readonly int $limit,
        public readonly int $offset,
        public readonly bool $withTotals,
        /** Whether quantities are told in the unit their product is kept in: see `inUnitOfProduct()`. */
        public readonly bool $inProductUnit = false,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws InvalidAnalyticsQuery
     */
    public static function fromArray(array $input, User $user, DateRange $range): self
    {
        return self::build($input, $user, $range);
    }

    /**
     * A declared panel, asked for a set of books and not for a reader, so it names nobody whose
     * grants could be checked. What comes back is stored, and whoever hands it out checks then. A
     * ceiling is asked there as well, by the price that page or paper has put on it.
     *
     * Answered only inside `CompanyContext::runOver()`. Anywhere else a request with nobody signed
     * in would be a way round every permission in this class.
     */
    public static function forTheBooks(StatisticsPanel $panel, MetricContext $context): self
    {
        if (! $context->answersOnNobodysBehalf()) {
            throw new LogicException('Only a calculation made for the books may ask without a reader.');
        }

        return self::build([
            'metrics' => $panel->metrics,
            'dimensions' => $panel->dimensions,
            'grain' => $panel->grain,
            'limit' => $panel->limit,
        ], null, $context->range, isPricedByItsCaller: true);
    }

    /**
     * A question asked for no reader, in unattended work, with everything a reader's own may hold.
     *
     * What comes of it says which permissions its reader has to hold ({@see MetricRegistry::permissionsBehind()}).
     * Under a ceiling it may ask what somebody may who holds everything on its list, and nothing besides.
     *
     * @param  array<string, mixed>  $input  as for {@see self::fromArray()}
     */
    public static function forNobody(array $input, MetricContext $context): self
    {
        if (! $context->answersOnNobodysBehalf()) {
            throw new LogicException('Only unattended work may ask without a reader.');
        }

        return self::build($input, null, $context->range);
    }

    /**
     * The same question from a person, or from unattended work where there is none.
     *
     * @param  array<string, mixed>  $input  as for {@see self::fromArray()}
     */
    public static function asked(array $input, ?User $user, MetricContext $context): self
    {
        return $user === null ? self::forNobody($input, $context) : self::fromArray($input, $user, $context->range);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  ?User  $user  null only from {@see self::forNobody()} and {@see self::panel()}
     */
    private static function build(array $input, ?User $user, DateRange $range, bool $isPricedByItsCaller = false): self
    {
        $ceiling = app(AuthorityCeiling::class);
        $missing = static function (MetricDefinition $metric) use ($isPricedByItsCaller, $ceiling, $user): ?string {
            foreach ($isPricedByItsCaller ? [] : $metric->needs() as $permission) {
                if (($lacks = $ceiling->missingForFigures($user, $permission)) !== null) {
                    return $lacks;
                }
            }

            return null;
        };
        $mayCutBy = static fn (string $dimension): bool => $isPricedByItsCaller || DimensionPermissions::isOpenTo($dimension, $user);
        $metrics = self::stringList($input['metrics'] ?? [], 'metrics');
        $dimensions = self::stringList($input['dimensions'] ?? [], 'dimensions');
        $grain = isset($input['grain']) && $input['grain'] !== null && $input['grain'] !== ''
            ? (string) $input['grain']
            : null;

        if ($metrics === []) {
            throw new InvalidAnalyticsQuery('metrics', 'Name at least one metric.', arabic: 'اختر مؤشراً واحداً على الأقل.');
        }

        if (count($metrics) > self::MAX_METRICS) {
            throw new InvalidAnalyticsQuery('metrics', 'At most '.self::MAX_METRICS.' metrics in one query.', arabic: 'يجب ألا يزيد عدد المؤشرات في السؤال الواحد على '.self::MAX_METRICS.'.');
        }

        if (count($dimensions) > self::MAX_DIMENSIONS) {
            throw new InvalidAnalyticsQuery('dimensions', 'At most '.self::MAX_DIMENSIONS.' groupings in one query.', arabic: 'يجب ألا يزيد عدد طرق التجميع في السؤال الواحد على '.self::MAX_DIMENSIONS.'.');
        }

        if (count($dimensions) !== count(array_unique($dimensions))) {
            throw new InvalidAnalyticsQuery('dimensions', 'The same grouping is named twice.', arabic: 'اختيرت طريقة التجميع نفسها مرتين.');
        }

        $metrics = array_values(array_unique($metrics));
        $definitions = [];

        foreach ($metrics as $id) {
            if (! MetricRegistry::has($id)) {
                throw new InvalidAnalyticsQuery('metrics', "Unknown metric '{$id}'.");
            }

            $definition = MetricRegistry::get($id);

            if (($lacks = $missing($definition)) !== null) {
                [$needs, $needsAr] = MissingPermission::said($lacks, $user);

                throw new InvalidAnalyticsQuery('metrics', "Your role does not open the metric '{$id}'. {$needs}", 403, "لا تسمح صلاحياتك بالاطلاع على «{$definition->labelAr}». {$needsAr}");
            }

            $definitions[$id] = $definition;
        }

        // Ratios are recomputed from their components, so the components must be computable too.
        foreach ($definitions as $definition) {
            foreach (self::componentsOf($definition) as $componentId) {
                $component = MetricRegistry::get($componentId);

                if (($lacks = $missing($component)) !== null) {
                    [$needs, $needsAr] = MissingPermission::said($lacks, $user);

                    throw new InvalidAnalyticsQuery(
                        'metrics',
                        "The metric '{$definition->id}' is computed from '{$componentId}', which your role does not open. {$needs}",
                        403,
                        "يُحسب «{$definition->labelAr}» من «{$component->labelAr}»، ولا تسمح صلاحياتك بالاطلاع عليه. {$needsAr}",
                    );
                }
            }
        }

        foreach ($dimensions as $dimension) {
            if (! DimensionRegistry::has($dimension)) {
                throw new InvalidAnalyticsQuery('dimensions', "Unknown grouping '{$dimension}'.");
            }

            $definition = DimensionRegistry::get($dimension);

            if ($definition->unavailable !== null) {
                throw new InvalidAnalyticsQuery('dimensions', $definition->unavailable['en'], arabic: $definition->unavailable['ar']);
            }

            /*
             * A grouping can disclose more than the figure it cuts.
             *
             * Until this check existed, authorisation here was a property of the metric alone:
             * a reader holding `sales.view` and not `sales.view_customers` asked for revenue by
             * customer and received the ranked book, names and all, while the customer screen
             * answered them 403. {@see DimensionPermissions} for why the table lives where it
             * does and what every dimension is classified as.
             *
             * 403 and not 422: the question is well formed and is not theirs to ask, which is
             * the distinction `InvalidAnalyticsQuery` carries its own status for.
             */
            if (! $mayCutBy($dimension)) {
                throw new InvalidAnalyticsQuery(
                    'dimensions',
                    "Your role does not open the grouping '{$dimension}'.",
                    403,
                    'لا تسمح صلاحياتك بالتجميع حسب «'.DimensionRegistry::get($dimension)->labelAr.'».',
                );
            }

            foreach ($definitions as $metric) {
                if (! $metric->supportsDimension($dimension)) {
                    $elsewhere = array_keys($definition->expressions);

                    throw new InvalidAnalyticsQuery(
                        'dimensions',
                        "'{$metric->label}' cannot be cut by '{$definition->label}'. ".($elsewhere === []
                            ? 'No imported data supports that grouping.'
                            : 'That grouping is only recorded on: '.implode(', ', $elsewhere).'.'),
                        arabic: "لا يمكن تقسيم «{$metric->labelAr}» حسب «{$definition->labelAr}»، لأن البيانات المستوردة لا تسجّل ذلك.",
                    );
                }
            }
        }

        if ($grain !== null) {
            if (! Grain::valid($grain)) {
                throw new InvalidAnalyticsQuery('grain', "Unknown time grain '{$grain}'.");
            }

            /*
             * A ratio standing on a balance cannot be plotted either, and the component is what
             * the reader has to be told about.
             *
             * This loop tested the metrics that were ASKED FOR, so a RATIO passed — correctly, on
             * its own account: a rate per month is a meaningful thing to draw. What was not
             * checked is what the rate is a rate OF. `QueryEngine` nulls the grain for a snapshot
             * source, so the snapshot's row came back with no bucket, never merged with the
             * bucketed rows, and `complete()` filled the gap with a hard money zero; `stock_cover_days`
             * then published 0.00 days of cover in a month holding 200.000 of stock, and
             * `inventory_turnover`, whose sides are reversed, reported "No activity in either
             * period" in a month in which goods were sold.
             *
             * The components were already being walked eleven lines above, for permissions. The
             * test is `FactSource::isSnapshot()` rather than the aggregation, which closes
             * `subscribed_customers` as well — NON_ADDITIVE over the same snapshot source, and
             * accepted on a time axis because only SEMI_ADDITIVE was refused.
             */
            foreach ($definitions as $metric) {
                if (($refusal = self::refusesTimeGrain($metric->id, $grain)) !== null) {
                    throw new InvalidAnalyticsQuery('grain', $refusal['en'], arabic: $refusal['ar']);
                }
            }

            $buckets = Grain::buckets($grain, $range);

            if ($buckets > 1500) {
                throw new InvalidAnalyticsQuery(
                    'grain',
                    "A {$grain} grain over this period produces {$buckets} points. Choose a coarser grain or a shorter period.",
                    arabic: "بهذا التقسيم ينتج عن هذه الفترة {$buckets} نقطة، وهذا أكثر مما يُعرض. اختر تقسيماً أوسع أو فترة أقصر.",
                );
            }
        }

        $filters = self::validateFilters($input['filters'] ?? [], $definitions, $mayCutBy);

        $tax = (string) ($input['tax'] ?? TaxPresentation::EXCLUDING);

        if (! TaxPresentation::valid($tax)) {
            throw new InvalidAnalyticsQuery('tax', "Unknown tax presentation '{$tax}'.");
        }

        $sortMetric = isset($input['sort']) && $input['sort'] !== null && $input['sort'] !== ''
            ? (string) $input['sort']
            : null;

        if ($sortMetric !== null && ! in_array($sortMetric, ['label', 'time'], true)) {
            // A ranking may be by a figure or by how that figure moved: "change:revenue" is the
            // largest rise or fall in the amount, "change_percent:revenue" the steepest. The
            // metric named is still validated as a metric; only a comparison can answer it,
            // which the engine that cannot compare refuses rather than quietly ignores.
            $subject = self::changeSortOf($sortMetric)['metric'] ?? $sortMetric;
            // What the tax switch shows in place of a figure, or beside it, is a column of the answer like the rest.
            $shown = $definitions[$subject] ?? (in_array($subject, self::shownFor(array_keys($definitions), $tax), true) ? MetricRegistry::get($subject) : null);

            if ($shown === null) {
                throw new InvalidAnalyticsQuery('sort', "Cannot sort by '{$sortMetric}', which is not among the metrics requested.", arabic: 'رتّب النتائج بأحد المؤشرات المختارة.');
            }

            if (! $shown->sortable) {
                throw new InvalidAnalyticsQuery('sort', "'{$subject}' cannot be sorted on.", arabic: "لا يمكن الترتيب حسب «{$shown->labelAr}».");
            }
        }

        $direction = strtolower((string) ($input['direction'] ?? 'desc'));

        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidAnalyticsQuery('direction', "Sort direction must be 'asc' or 'desc'.");
        }

        $limit = (int) ($input['limit'] ?? 20);

        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new InvalidAnalyticsQuery('limit', 'Limit must be between 1 and '.self::MAX_LIMIT.'.');
        }

        $offset = (int) ($input['offset'] ?? 0);

        if ($offset < 0) {
            throw new InvalidAnalyticsQuery('offset', 'Offset cannot be negative.');
        }

        return new self(
            metrics: $metrics,
            dimensions: $dimensions,
            grain: $grain,
            filters: $filters,
            taxPresentation: $tax,
            sortMetric: $sortMetric,
            sortDirection: $direction,
            limit: $limit,
            offset: $offset,
            withTotals: (bool) ($input['totals'] ?? true),
        );
    }

    /**
     * The columns the answer carries, in display order, after the tax switch has been applied.
     *
     * Asking for revenue while the switch reads "including tax" returns the gross metric under its
     * own name, not the net one under a misleading label. In breakdown mode it returns all three.
     *
     * @return list<string>
     */
    public function resolvedMetrics(): array
    {
        return self::shownFor($this->metrics, $this->taxPresentation);
    }

    /**
     * @param  list<string>  $metrics  as they were asked for
     * @return list<string>
     */
    private static function shownFor(array $metrics, string $tax): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (string $id): array => MetricRegistry::underTax($id, $tax), $metrics))));
    }

    /**
     * The metric ids actually computed: those displayed, plus the components every requested ratio
     * is recomputed from.
     *
     * @return list<string>
     */
    public function computedMetrics(): array
    {
        $ids = $this->resolvedMetrics();

        foreach ($ids as $id) {
            foreach (self::componentsOf(MetricRegistry::get($id)) as $component) {
                $ids[] = $component;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Why this metric cannot be drawn over time, or null if it can.
     *
     * Public and by id because the dashboard builder asks the same question at save time and has
     * been answering it differently: `DashboardLayout::validate()` checks that a metric exists and
     * nothing more, so a line chart of a balance is accepted, stored, and then refused by the
     * engine every time it is drawn. One rule, asked in both places, or the two drift — which is
     * the shape of the defect this guard was written for.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function refusesTimeGrain(string $metricId, string $grain): ?array
    {
        if (! MetricRegistry::has($metricId)) {
            return null;
        }

        $metric = MetricRegistry::get($metricId);

        // Components before the metric itself, so the refusal names the figure that cannot be
        // drawn rather than the rate standing on it. Told that "days of stock cover is a balance",
        // a reader would conclude a rate cannot be plotted over time, which is false and is not
        // the reason.
        foreach ([...self::componentsOf($metric), $metric->id] as $partId) {
            $part = MetricRegistry::get($partId);

            if (! Aggregation::allowsTimeGrain($part->aggregation) || FactSource::isSnapshot($part->source)) {
                return [
                    'en' => "'{$part->label}' is a balance, not a flow. It cannot be plotted over time, "
                        .'because the same stock would be counted again on every date.',
                    'ar' => "«{$part->labelAr}» رصيد قائم الآن وليس حركة على مدى فترة، فلا يُرسم على مدى الزمن.",
                ];
            }

            if ($grain === Grain::HOUR && ! FactSource::supportsHour($part->source)) {
                return [
                    'en' => "'{$part->label}' is measured on a date that carries no time of day, so it "
                        .'cannot be grouped by hour.',
                    'ar' => "يُسجَّل «{$part->labelAr}» بتاريخ لا ساعة فيه، فلا يُقسَّم على الساعات.",
                ];
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function componentsOf(MetricDefinition $definition): array
    {
        $components = $definition->componentIds();

        if ($components === []) {
            return [];
        }

        $nested = [];

        foreach ($components as $component) {
            $nested = [...$nested, ...self::componentsOf(MetricRegistry::get($component))];
        }

        return array_values(array_unique([...$components, ...$nested]));
    }

    /** The fact sources this query touches, each queried once. @return list<string> */
    public function sources(): array
    {
        $sources = [];

        foreach ($this->computedMetrics() as $id) {
            $sources[MetricRegistry::get($id)->source] = true;
        }

        return array_keys($sources);
    }

    /** Whether any grouping at all was asked for. */
    public function isGrouped(): bool
    {
        return $this->dimensions !== [] || $this->grain !== null;
    }

    /**
     * @param  mixed  $value
     * @return list<string>
     */
    private static function stringList($value, string $field): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_string($value)) {
            $value = array_filter(array_map('trim', explode(',', $value)), static fn (string $v): bool => $v !== '');
        }

        if (! is_array($value)) {
            throw new InvalidAnalyticsQuery($field, "'{$field}' must be a list.");
        }

        $out = [];

        foreach ($value as $item) {
            if (! is_string($item) && ! is_int($item)) {
                throw new InvalidAnalyticsQuery($field, "'{$field}' must contain names, not structures.");
            }

            $out[] = (string) $item;
        }

        return array_values($out);
    }

    /**
     * @param  mixed  $filters
     * @param  array<string, MetricDefinition>  $definitions
     * @param  Closure(string): bool  $mayCutBy
     * @return array<string, list<scalar>>
     */
    private static function validateFilters($filters, array $definitions, Closure $mayCutBy): array
    {
        if ($filters === null || $filters === []) {
            return [];
        }

        if (! is_array($filters)) {
            throw new InvalidAnalyticsQuery('filters', 'Filters must be given as a mapping of grouping to values.');
        }

        $clean = [];

        foreach ($filters as $dimension => $values) {
            $dimension = (string) $dimension;

            if (! DimensionRegistry::has($dimension)) {
                throw new InvalidAnalyticsQuery('filters', "Unknown filter '{$dimension}'.");
            }

            $definition = DimensionRegistry::get($dimension);

            if ($definition->unavailable !== null) {
                throw new InvalidAnalyticsQuery('filters', $definition->unavailable['en']);
            }

            /*
             * The same gate as the `dimensions` loop, and it is not a belt-and-braces copy of
             * it. A filter on a gated dimension is the identical disclosure arrived at by
             * halving: `filters: {"customer": [900]}` with no customer grouping asks "is this
             * the customer who bought that", and enough of those questions rebuild the book
             * from answers that never name a customer in the result at all.
             */
            if (! $mayCutBy($dimension)) {
                throw new InvalidAnalyticsQuery(
                    'filters',
                    "Your role does not open the grouping '{$dimension}'.",
                    403,
                    'لا تسمح صلاحياتك بالتجميع حسب «'.DimensionRegistry::get($dimension)->labelAr.'».',
                );
            }

            foreach ($definitions as $metric) {
                if (! $definition->supports($metric->source)) {
                    throw new InvalidAnalyticsQuery(
                        'filters',
                        "The metric '{$metric->id}' cannot be filtered by '{$dimension}'.",
                    );
                }
            }

            $values = is_array($values) ? array_values($values) : [$values];

            if ($values === []) {
                continue;
            }

            if (count($values) > 200) {
                throw new InvalidAnalyticsQuery('filters', "Too many values for '{$dimension}'.");
            }

            foreach ($values as $value) {
                if (is_array($value) || is_object($value)) {
                    throw new InvalidAnalyticsQuery('filters', "Filter values for '{$dimension}' must be plain values.");
                }
            }

            $clean[$dimension] = $values;
        }

        return $clean;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'metrics' => $this->metrics,
            'dimensions' => $this->dimensions,
            'grain' => $this->grain,
            'filters' => (object) $this->filters,
            'tax' => $this->taxPresentation,
            'sort' => $this->sortMetric,
            'direction' => $this->sortDirection,
            'limit' => $this->limit,
            'offset' => $this->offset,
        ];
    }

    /**
     * The movement this ranking is ordered by, if it is ordered by a movement at all.
     *
     * Returns the metric and whether the order is by amount or by proportion, or null when the
     * sort is an ordinary one. Both forms are needed and neither stands in for the other: a
     * customer who went from 1.000 to 100.000 rose by 99.000 and by 9,900%, and which of those
     * ranks first depends entirely on the question being asked.
     *
     * @return array{metric: string, basis: string}|null
     */
    public function changeSort(): ?array
    {
        return $this->sortMetric === null ? null : self::changeSortOf($this->sortMetric);
    }

    /** @return array{metric: string, basis: string}|null */
    private static function changeSortOf(string $sort): ?array
    {
        foreach (['change_percent:' => 'percent', 'change:' => 'absolute'] as $prefix => $basis) {
            if (str_starts_with($sort, $prefix)) {
                return ['metric' => substr($sort, strlen($prefix)), 'basis' => $basis];
            }
        }

        return null;
    }

    /**
     * The same question, at another page of the same answer.
     *
     * The engine caps one question at MAX_LIMIT rows, so anything that has to walk every
     * group — an export of a whole ranking, for one — walks it by offset rather than asking
     * for a limit the engine would refuse. Nothing else about the question may change on the
     * way: the metrics, the breakdown, the filters, the tax presentation and above all the
     * order are carried over untouched, because a page of a differently-ordered answer is
     * not the next page of this one.
     */
    public function page(int $limit, int $offset): self
    {
        return new self(
            metrics: $this->metrics,
            dimensions: $this->dimensions,
            grain: $this->grain,
            filters: $this->filters,
            taxPresentation: $this->taxPresentation,
            sortMetric: $this->sortMetric,
            sortDirection: $this->sortDirection,
            limit: max(1, min($limit, self::MAX_GROUPS)),
            offset: max(0, $offset),
            withTotals: $this->withTotals,
        );
    }

    /**
     * The same question over every group, with no page taken out of it.
     *
     * A comparison has to pair the two periods across the whole filtered set before anything is
     * ranked or cut: paging each period on its own and then pairing what is left reports a
     * customer who is merely below this period\'s cut as one who stopped buying, and one below
     * the earlier period\'s cut as new. The ceiling is the engine\'s own refusal threshold, so
     * nothing is silently truncated that the engine would not already have refused.
     *
     * The sort comes back as the plain metric, because a movement cannot be ordered on until
     * the two periods have been paired, and that happens in the comparison engine.
     */
    public function overWholeSet(): self
    {
        $change = $this->changeSort();

        return new self(
            metrics: $this->metrics,
            dimensions: $this->dimensions,
            grain: $this->grain,
            filters: $this->filters,
            taxPresentation: $this->taxPresentation,
            sortMetric: $change === null ? $this->sortMetric : $change['metric'],
            sortDirection: $this->sortDirection,
            limit: self::MAX_GROUPS,
            offset: 0,
            withTotals: $this->withTotals,
            inProductUnit: $this->inProductUnit,
        );
    }

    /**
     * The same question with every quantity in the unit its product is kept in.
     *
     * For what is set beside a shelf or beside another answer about the same product. It holds for
     * the rows of a question that is grouped by product or asked about one product; a sum over
     * several products has no such unit and is told as it is without this.
     */
    public function inUnitOfProduct(): self
    {
        return new self(
            metrics: $this->metrics,
            dimensions: $this->dimensions,
            grain: $this->grain,
            filters: $this->filters,
            taxPresentation: $this->taxPresentation,
            sortMetric: $this->sortMetric,
            sortDirection: $this->sortDirection,
            limit: $this->limit,
            offset: $this->offset,
            withTotals: $this->withTotals,
            inProductUnit: true,
        );
    }
}

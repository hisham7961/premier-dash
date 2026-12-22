<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Access\ScopeSelection;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Models\SavedAnalysis;
use App\Models\User;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * A saved question, as structured configuration.
 *
 * This is what gets stored — never SQL, never a closure, never anything executable. Every
 * field is either a registry identifier, a date, an enum value or a number, and each one is
 * checked on the way in and again on every execution. `resolve()` is the only way to turn
 * one back into a question, and it does so against the reader who is running it, so a
 * definition saved by somebody with wider access answers narrower for somebody with less.
 *
 * `visualisation` is presentation, not data: the engine ignores it. It is stored so the
 * interface can reopen the analysis looking the way it was left.
 */
final class AnalysisDefinition implements JsonSerializable
{
    public const VISUALISATIONS = ['table', 'bar', 'line', 'area', 'donut', 'comparison'];

    private function __construct(
        /** @var list<string> */
        public readonly array $metrics,
        /** @var list<string> */
        public readonly array $dimensions,
        public readonly ?string $grain,
        public readonly string $tax,
        public readonly ?string $sort,
        public readonly string $direction,
        public readonly int $limit,
        /** @var array<string, list<scalar>> */
        public readonly array $filters,
        public readonly string $range,
        public readonly ?string $start,
        public readonly ?string $end,
        public readonly ?string $currency,
        /** @var list<int> */
        public readonly array $companies,
        public readonly string $compare,
        public readonly ?string $compareStart,
        public readonly ?string $compareEnd,
        public readonly string $visualisation,
    ) {}

    /**
     * Normalise a payload into the stored shape.
     *
     * Shape only. Whether the identifiers mean anything, and whether this reader may ask
     * for them, is `AnalyticsQuery`'s job and happens in `resolve()`.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws InvalidAnalyticsQuery
     */
    public static function fromArray(array $input): self
    {
        $range = self::string($input, 'range') ?? 'last_30_days';

        if ($range !== 'custom' && ! in_array($range, DateRange::presets(), true)) {
            throw new InvalidAnalyticsQuery('range', "There is no period called '{$range}'.");
        }

        $start = self::date($input, 'start');
        $end = self::date($input, 'end');

        if ($range === 'custom' && ($start === null || $end === null)) {
            throw new InvalidAnalyticsQuery('range', 'A custom period needs a start date and an end date.', arabic: 'أدخل تاريخ بداية الفترة وتاريخ نهايتها.');
        }

        if ($start !== null && $end !== null && $start > $end) {
            throw new InvalidAnalyticsQuery('start', 'The period ends before it begins.', arabic: 'لا يجوز أن تنتهي الفترة قبل أن تبدأ.');
        }

        $compare = self::string($input, 'compare') ?? ComparisonMode::NONE;

        if (! in_array($compare, ComparisonMode::all(), true)) {
            throw new InvalidAnalyticsQuery('compare', "There is no comparison called '{$compare}'.");
        }

        $compareStart = self::date($input, 'compare_start');
        $compareEnd = self::date($input, 'compare_end');

        if ($compare === ComparisonMode::CUSTOM && ($compareStart === null || $compareEnd === null)) {
            throw new InvalidAnalyticsQuery('compare', 'A custom comparison needs its own start and end dates.', arabic: 'أدخل تاريخ بداية فترة المقارنة وتاريخ نهايتها.');
        }

        $visualisation = self::string($input, 'visualisation') ?? 'table';

        if (! in_array($visualisation, self::VISUALISATIONS, true)) {
            throw new InvalidAnalyticsQuery('visualisation', "There is no view called '{$visualisation}'.");
        }

        $currency = self::string($input, 'currency');

        if ($currency !== null && preg_match('/^[A-Za-z]{3}$/', $currency) !== 1) {
            throw new InvalidAnalyticsQuery('currency', 'A currency is a three-letter code.', arabic: 'رمز العملة ثلاثة حروف.');
        }

        return new self(
            metrics: self::strings($input, 'metrics'),
            dimensions: self::strings($input, 'dimensions'),
            grain: self::string($input, 'grain'),
            tax: self::string($input, 'tax') ?? TaxPresentation::EXCLUDING,
            sort: self::string($input, 'sort'),
            direction: self::string($input, 'direction') === 'asc' ? 'asc' : 'desc',
            limit: self::limit($input),
            filters: self::filters($input),
            range: $range,
            start: $start,
            end: $end,
            currency: $currency === null ? null : strtoupper($currency),
            // `all` is the scope the middleware already resolved for this request, and it has
            // resolved it against the caller's grants. An empty list here means "whatever the
            // request resolved to", which is exactly what `all` asks for — so it is accepted
            // and carried no further, rather than rejected as a non-numeric company id.
            companies: self::companyIds($input),
            compare: $compare,
            compareStart: $compareStart,
            compareEnd: $compareEnd,
            visualisation: $visualisation,
        );
    }

    /** Rebuild from a stored row, refusing a shape this code does not understand. */
    public static function fromStored(SavedAnalysis $saved): self
    {
        if ($saved->definition_version > SavedAnalysis::DEFINITION_VERSION) {
            throw new InvalidAnalyticsQuery(
                'definition',
                'This analysis was saved by a newer version of Premier than the one answering you.',
                arabic: 'حُفظ هذا التحليل في إصدار أحدث من الإصدار الذي تستخدمه الآن.',
            );
        }

        return self::fromArray(is_array($saved->definition) ? $saved->definition : []);
    }

    /**
     * Turn the stored question back into a question this reader may ask.
     *
     * The incoming context carries the reader's resolved company scope; the definition can
     * only narrow it. Overrides let the interface reopen a saved analysis over a different
     * period without resaving it.
     *
     * @param  array{range?: ?string, start?: ?string, end?: ?string, currency?: ?string, companies?: ?list<int>}  $overrides
     * @return array{query: AnalyticsQuery, context: MetricContext, definition: self}
     *
     * @throws InvalidAnalyticsQuery
     */
    public function resolve(User $user, MetricContext $context, array $overrides = [], int $offset = 0): array
    {
        $effective = $this->with($overrides);
        $range = $effective->dateRange();

        $resolved = $context->withRange($range)->withCompanies($effective->companies);

        if ($effective->currency !== null) {
            $resolved = $resolved->withCurrency($effective->currency);
        }

        $query = AnalyticsQuery::fromArray([
            'metrics' => $effective->metrics,
            'dimensions' => $effective->dimensions,
            'grain' => $effective->grain,
            'tax' => $effective->tax,
            'sort' => $effective->sort,
            'direction' => $effective->direction,
            'limit' => $effective->limit,
            // Where the page starts. Deliberately not part of the stored definition: a
            // saved question is a question, not a question plus "page three".
            'offset' => $offset,
            'filters' => $effective->filters,
        ], $user, $range);

        return ['query' => $query, 'context' => $resolved, 'definition' => $effective];
    }

    /** The period this definition asks for. */
    public function dateRange(): DateRange
    {
        if ($this->range !== 'custom') {
            return DateRange::preset($this->range);
        }

        return DateRange::of(
            CarbonImmutable::parse((string) $this->start),
            CarbonImmutable::parse((string) $this->end),
            'custom',
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     *
     * @throws InvalidAnalyticsQuery
     */
    public function with(array $overrides): self
    {
        $given = array_filter(
            $overrides,
            static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== [],
        );

        return $given === [] ? $this : self::fromArray([...$this->toArray(), ...$given]);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'metrics' => $this->metrics,
            'dimensions' => $this->dimensions,
            'grain' => $this->grain,
            'tax' => $this->tax,
            'sort' => $this->sort,
            'direction' => $this->direction,
            'limit' => $this->limit,
            'filters' => (object) $this->filters,
            'range' => $this->range,
            'start' => $this->start,
            'end' => $this->end,
            'currency' => $this->currency,
            'companies' => $this->companies,
            'compare' => $this->compare,
            'compare_start' => $this->compareStart,
            'compare_end' => $this->compareEnd,
            'visualisation' => $this->visualisation,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @param array<string, mixed> $input */
    private static function string(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            throw new InvalidAnalyticsQuery($key, "'{$key}' has to be a single value.");
        }

        return trim($value);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private static function strings(array $input, string $key): array
    {
        $value = $input[$key] ?? [];
        $value = is_string($value) ? explode(',', $value) : $value;

        if (! is_array($value)) {
            throw new InvalidAnalyticsQuery($key, "'{$key}' has to be a list.");
        }

        $out = [];

        foreach ($value as $item) {
            if (! is_string($item) && ! is_int($item)) {
                throw new InvalidAnalyticsQuery($key, "'{$key}' has to be a list of names.");
            }

            $name = trim((string) $item);

            if ($name !== '') {
                $out[] = $name;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * The companies a definition names, with `all` meaning "do not narrow further".
     *
     * `?companies=all` is read by `ResolveCompanyContext`, which turns it into the caller's
     * authorised set before any of this runs. By the time a definition is built the scope is
     * already decided; all this has to do is not override it. See `ScopeSelection`.
     *
     * @param  array<string, mixed>  $input
     * @return list<int>
     */
    private static function companyIds(array $input): array
    {
        $raw = $input['companies'] ?? null;

        if (is_string($raw) && strtolower(trim($raw)) === ScopeSelection::ALL) {
            return [];
        }

        return self::ints($input, 'companies');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<int>
     */
    private static function ints(array $input, string $key): array
    {
        $out = [];

        foreach (self::strings($input, $key) as $value) {
            if (preg_match('/^\d+$/', $value) !== 1) {
                throw new InvalidAnalyticsQuery($key, "'{$key}' has to be a list of numbers.");
            }

            $out[] = (int) $value;
        }

        return array_values(array_unique($out));
    }

    /** @param array<string, mixed> $input */
    private static function date(array $input, string $key): ?string
    {
        $value = self::string($input, $key);

        if ($value === null) {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new InvalidAnalyticsQuery($key, "'{$key}' has to be a date written as YYYY-MM-DD.");
        }

        return $value;
    }

    /** @param array<string, mixed> $input */
    private static function limit(array $input): int
    {
        $value = $input['limit'] ?? 50;

        if (! is_int($value) && (! is_string($value) || preg_match('/^\d+$/', $value) !== 1)) {
            throw new InvalidAnalyticsQuery('limit', 'The number of rows has to be a whole number.');
        }

        $limit = (int) $value;

        if ($limit < 1 || $limit > AnalyticsQuery::MAX_LIMIT) {
            throw new InvalidAnalyticsQuery('limit', 'The number of rows has to be between 1 and '.AnalyticsQuery::MAX_LIMIT.'.');
        }

        return $limit;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, list<scalar>>
     */
    private static function filters(array $input): array
    {
        $filters = $input['filters'] ?? [];
        $filters = is_object($filters) ? (array) $filters : $filters;

        if (! is_array($filters)) {
            throw new InvalidAnalyticsQuery('filters', 'Filters have to be a set of named lists.');
        }

        $out = [];

        foreach ($filters as $dimension => $values) {
            if (! is_string($dimension)) {
                throw new InvalidAnalyticsQuery('filters', 'Each filter is named after the dimension it narrows.');
            }

            $values = is_array($values) ? $values : [$values];
            $clean = [];

            foreach ($values as $value) {
                if (is_array($value) || is_object($value)) {
                    throw new InvalidAnalyticsQuery("filters.{$dimension}", 'A filter holds plain values.');
                }

                if ($value !== null && $value !== '') {
                    $clean[] = is_bool($value) ? $value : (string) $value;
                }
            }

            if ($clean !== []) {
                $out[$dimension] = array_values(array_unique($clean, SORT_REGULAR));
            }
        }

        return $out;
    }
}

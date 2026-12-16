<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\Redactor;
use Carbon\CarbonImmutable;
use JsonSerializable;
use Throwable;

/**
 * Turning what the engine returns into what a model may read — once, for every tool.
 *
 * `query_metrics` and `run_report` both end up holding the same thing: rows out of
 * `QueryEngine`, value objects that have to become plain data, dimension groupings that have to
 * become citations, and a period written in words the model chose. Writing that twice would be a
 * second primitive over the same figures, which is the mistake V2.1 found in the change
 * calculator and is not worth repeating for the sake of two files that read a little more
 * directly.
 *
 * Nothing here decides anything. It does not choose metrics, it does not check a permission and
 * it does not know which tool called it. Everything that can be refused is refused by the tool,
 * before this is reached.
 */
final class EngineReading
{
    /** Dimensions that name a real-world party or thing, and so carry an identity. */
    public const IDENTIFYING = [
        'customer', 'customer_group', 'supplier', 'salesperson', 'sales_team', 'product', 'variant', 'brand',
        'company',
    ];

    /** Five years. A model asking for more is asking for a dump, not an answer. */
    public const MAX_DAYS = 1830;

    /** Engine value objects as plain data. */
    public static function plain(mixed $value): mixed
    {
        if ($value instanceof JsonSerializable) {
            return self::plain($value->jsonSerialize());
        }

        if (is_array($value)) {
            return array_map(static fn (mixed $item): mixed => self::plain($item), $value);
        }

        return $value;
    }

    /**
     * The first dimension in a grouping that names something, or null when none does.
     *
     * @param  list<string>  $dimensions
     */
    public static function identifying(array $dimensions): ?string
    {
        return array_values(array_intersect($dimensions, self::IDENTIFYING))[0] ?? null;
    }

    public static function kindOf(string $dimension): string
    {
        return match ($dimension) {
            'supplier' => 'supplier',
            'product', 'variant' => 'product',
            'brand' => 'brand',
            'salesperson', 'sales_team' => 'person',
            'company' => 'company',
            default => 'customer',
        };
    }

    /**
     * Where a cited record lives in this application, or null when it has no page of its own.
     *
     * Only the kinds with a real detail screen get a link. A brand or a sales team is a
     * grouping, not a record, and a citation that opened a 404 would be worse than one that
     * stayed a label.
     */
    public static function route(string $kind, mixed $id): ?string
    {
        return match ($kind) {
            'customer' => '/customers/'.$id,
            'product' => '/products/'.$id,
            'supplier' => '/suppliers/'.$id,
            default => null,
        };
    }

    /**
     * Walk the engine's rows once: plain data out, identities out with them.
     *
     * Once, because they are a generator. Walking them for the entities and then expecting them
     * to still be there for the payload is how a generator yields nothing the second time.
     *
     * Identity comes from `keys`, which holds the record's own id, and the readable name from
     * `labels`. That is what makes minimisation work by identity rather than by matching strings
     * in finished text, and what makes a citation resolve: the id in a source is the id the
     * engine grouped by.
     *
     * @param  iterable<ResultRow|array<string, mixed>>  $rows  Engine rows, or the comparison
     *                                                          engine's already-paired ones.
     * @return array{rows: list<array<string, mixed>>, entities: list<array<string, mixed>>, sources: list<array<string, mixed>>}
     */
    public static function walk(iterable $rows, ?string $dimension): array
    {
        $kind = $dimension === null ? null : self::kindOf($dimension);

        $flat = [];
        $entities = [];
        $sources = [];

        foreach ($rows as $row) {
            // The engine yields `ResultRow` objects; the comparison engine yields rows it has
            // already paired into plain arrays of the same four parts.
            $metrics = $row instanceof ResultRow ? $row->metrics : (array) ($row['metrics'] ?? []);
            $bucket = $row instanceof ResultRow ? $row->bucket : ($row['bucket'] ?? null);
            $labels = $row instanceof ResultRow ? $row->labels : (array) ($row['labels'] ?? []);
            $keys = $row instanceof ResultRow ? $row->keys : (array) ($row['keys'] ?? []);

            $plain = ['metrics' => self::plain($metrics)];

            if ($bucket !== null) {
                $plain['period'] = $bucket;
            }

            if ($labels !== []) {
                $plain['group'] = $labels;
            }

            if (! $row instanceof ResultRow && isset($row['present_in'])) {
                // Which of the two periods this group traded in. A group that appears only in
                // the earlier one has not shrunk to zero; it has stopped, and the model must be
                // able to tell those apart.
                $plain['present_in'] = (string) $row['present_in'];
            }

            $flat[] = $plain;

            if ($dimension === null) {
                continue;
            }

            $id = $keys[$dimension] ?? null;
            $label = $labels[$dimension] ?? null;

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
                'href' => self::route((string) $kind, $id),
            ];
        }

        return ['rows' => $flat, 'entities' => $entities, 'sources' => $sources];
    }

    /**
     * One entry per column in `rows`, in the order a table would show them.
     *
     * Labels come from the metric and dimension registries, so the assistant and the Statistics
     * Centre cannot disagree about what a column is called. *"Maintain one authoritative source
     * for metric definitions."*
     *
     * @param  list<string>  $dimensions
     * @param  list<string>  $metrics
     * @return list<array<string, mixed>>
     */
    public static function columns(array $dimensions, array $metrics, bool $hasPeriod): array
    {
        $columns = [];

        if ($hasPeriod) {
            $columns[] = ['key' => 'period', 'kind' => 'period', 'label' => 'Period', 'label_ar' => 'الفترة'];
        }

        foreach ($dimensions as $dimension) {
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

        foreach ($metrics as $metric) {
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

    /**
     * The period the model asked for, as a range this application recognises.
     *
     * Named, never substituted. Quietly reading the last thirty days for a period the model
     * called something else produces figures for a period nobody asked about, under prose that
     * names the period the model asked for — and nothing anywhere in the answer says the two
     * differ. A refusal it can correct is the only outcome that keeps the figure and its period
     * the same thing.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws ToolRefused
     */
    public static function range(array $arguments, string $default = 'last_30_days'): DateRange
    {
        $preset = Argument::text($arguments, 'range') ?? $default;

        if ($preset !== 'custom') {
            if (! in_array($preset, DateRange::presets(), true)) {
                throw ToolRefused::badArguments(
                    "'".Redactor::string(mb_substr($preset, 0, 60))."' is not a period this system knows. "
                    .'Use one of: '.implode(', ', DateRange::presets()).'; or "custom" with start and end.',
                );
            }

            return DateRange::preset($preset);
        }

        $start = Argument::text($arguments, 'start') ?? '';
        $end = Argument::text($arguments, 'end') ?? '';

        if ($start === '' || $end === '') {
            throw ToolRefused::badArguments('A custom range needs both start and end, as YYYY-MM-DD.');
        }

        // Strictly YYYY-MM-DD. Carbon will happily read "last tuesday" and "today", and a range
        // silently resolved from words the schema never offered is a range nobody chose.
        foreach ([$start, $end] as $date) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
                throw ToolRefused::badArguments('Dates must be written as YYYY-MM-DD. Received: '.$date);
            }
        }

        try {
            $range = DateRange::of(CarbonImmutable::parse($start), CarbonImmutable::parse($end), 'custom');
        } catch (Throwable) {
            throw ToolRefused::badArguments('Those dates could not be read. Use YYYY-MM-DD.');
        }

        if ($range->days() > self::MAX_DAYS) {
            throw ToolRefused::badArguments('That range is longer than five years. Ask about a narrower period.');
        }

        return $range;
    }
}

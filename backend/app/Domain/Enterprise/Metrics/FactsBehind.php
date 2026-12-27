<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Told\Telling;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The very facts a figure counts, each with what it adds to it. They are found by the figure's own rule, so the two cannot
 * come to say different things. A share or an average has no facts of its own and opens those of its upper side.
 *
 * Nothing here names a customer, and the words of a bank beside a movement stay behind the page that asks for them.
 */
final class FactsBehind
{
    /**
     * @param  list<int>  $sources  only those told by these; none is all that are counted
     * @return array{figure: string, rows: list<array<string, mixed>>, page: int, pages: int, all: int}
     */
    public function of(MetricDefinition $metric, MetricContext $context, array $sources = [], int $page = 1, int $size = 50): array
    {
        $figure = $this->counted($metric);
        $rows = $this->rows($figure, $context, $sources);
        $all = DB::query()->fromSub($rows, 'counted')->count();
        $found = (clone $rows)->orderByDesc('day')->orderByDesc('id')->forPage($page, $size)->get();
        $names = DB::table('connect_sources')->whereIn('legal_entity_id', $context->entityIds)->whereIn('id', $found->pluck('source')->unique())->pluck('name', 'id');

        return [
            'figure' => $figure->id,
            'rows' => $found->map(static fn (object $one): array => [
                'id' => (int) $one->id, 'key' => (string) $one->key, 'day' => $one->day === null ? null : (string) $one->day, 'company' => (int) $one->company, 'source' => ['id' => (int) $one->source, 'name' => (string) ($names[$one->source] ?? '')],
                'state' => $one->state, 'kind' => $one->kind, 'counts' => (string) $one->counts, 'currency' => $one->currency,
            ])->all(),
            'page' => $page, 'pages' => max(1, (int) ceil($all / $size)), 'all' => $all,
        ];
    }

    /** The figure whose facts are shown: itself, or what is divided in it. */
    private function counted(MetricDefinition $metric): MetricDefinition
    {
        $part = $metric->ratio['numerator'] ?? $metric->difference['minuend'] ?? null;

        return $part === null ? $metric : $this->counted(MetricRegistry::get($part));
    }

    /** @param  list<int>  $sources */
    private function rows(MetricDefinition $metric, MetricContext $context, array $sources): Builder
    {
        $source = Telling::of($metric->source, $context)->source;
        $whole = $source->whole();
        // What is worked out of an order lies in no table of its own: the order is what can be opened.
        $one = $source->isWorkedOut ? $whole.'.id' : 'f.id';
        $said = static fn (string $dimension): string => DimensionRegistry::get($dimension)->supports($metric->source) ? 'min('.DimensionRegistry::get($dimension)->for($metric->source)['key'].')' : 'null::text';

        return FactSource::query($metric->source, $context, $metric->joins)
            ->when($sources !== [], static fn (Builder $query): Builder => $query->whereIn('f.connect_source_id', $sources))
            ->selectRaw(implode(', ', [
                "{$one} as id", "min({$whole}.key) as key", 'min('.FactSource::dateExpression($metric->source).') as day', 'min(f.legal_entity_id) as company', 'min(f.connect_source_id) as source',
                $said('told_state').' as state', $said('told_kind').' as kind', "({$metric->expression}) as counts", ($metric->isMoney() ? 'min('.FactSource::currencyColumn($metric->source).')' : 'null::text').' as currency',
            ]))
            ->groupByRaw($one)
            ->havingRaw("coalesce(({$metric->expression}), 0) <> 0");
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Metrics\Dictionary;
use App\Domain\Enterprise\Metrics\FactsBehind;
use App\Domain\Enterprise\Metrics\Figure;
use App\Domain\Fabric\Contracts\KnowsFigures;
use App\Domain\Fabric\Lineage\FigureReference;
use App\Domain\Fabric\Lineage\FigureTold;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\Told\Voice;
use App\Models\User;

/** The figures of the one registry, for whoever asks where one comes from. */
final readonly class FiguresKnown implements KnowsFigures
{
    public function __construct(private QueryEngine $engine, private FactsBehind $facts, private LegalEntityContext $entities) {}

    public function told(FigureReference $figure, User $reader): ?FigureTold
    {
        return $this->entities->runOverThese($reader, $figure->companies, fn (): ?FigureTold => $this->worked($figure, $reader));
    }

    private function worked(FigureReference $figure, User $reader): ?FigureTold
    {
        $known = Dictionary::openTo($reader);
        $its = $known[$figure->figure] ?? null;
        $told = $its === null ? [] : array_values(array_filter($its->restsOn, FactSource::isTold(...)));

        if ($its === null || $told === [] || ! isset(MetricRegistry::all()[$its->id])) {
            return null;
        }

        $metric = MetricRegistry::get($its->id);
        $range = DateRange::of($figure->from, $figure->to, 'custom');
        $context = MetricContext::from(app(CompanyContext::class), $range, $figure->currency);
        $parts = $metric->isDerived() ? $metric->componentIds() : [];
        $found = $this->engine->run(AnalyticsQuery::fromArray(['metrics' => [$its->id, ...$parts]], $reader, $range), $context)->totals;
        $told = array_map(static fn (string $one): Telling => Telling::of($one, $context), $told);

        // Who was believed on none of these days is in nothing of it.
        $spoke = static fn (Telling $one): array => array_values(array_filter($one->voices, static fn (Voice $voice): bool => $one->source->isStanding || $voice->isWithin($figure->from, $figure->to)));

        return new FigureTold(
            $its->id, self::name($its), ['en' => $its->formulaEn, 'ar' => $its->formulaAr], $its->version, $found[$its->id],
            array_values(array_map(static fn (string $one): array => ['id' => $one, 'name' => self::name($known[$one]), 'version' => $known[$one]->version, 'result' => $found[$one]], array_filter($parts, static fn (string $one): bool => isset($known[$one])))),
            array_map(static fn (Telling $one): array => [
                'dataset' => $one->source->dataset, 'fact' => $one->source->fact,
                'voices' => array_map(static fn (Voice $voice): array => ['company' => $voice->company, 'source' => $voice->source, 'from' => $voice->from, 'to' => $voice->to, 'version' => $voice->version], $spoke($one)),
                'beside' => array_values(array_diff(array_map(static fn (Reach $reach): int => $reach->source, $one->reaches), array_map(static fn (Voice $voice): int => $voice->source, $spoke($one)))),
            ], $told),
            fn (int $source, ?string $from, ?string $to): int => $this->entities->runOverThese($reader, $figure->companies, fn (): int => $this->facts->of($metric, self::within($figure, $from, $to), [$source], 1, 1)['all']),
            fn (int $page, int $size): array => $this->entities->runOverThese($reader, $figure->companies, fn (): array => $this->rows($metric->id, $context, $page, $size)),
        );
    }

    /** The days that were asked about, as far as somebody is believed for them. */
    private static function within(FigureReference $figure, ?string $from, ?string $to): MetricContext
    {
        return MetricContext::from(app(CompanyContext::class), DateRange::of(max($figure->from, $from ?? ''), min($figure->to, $to ?? $figure->to), 'custom'), $figure->currency);
    }

    /** @return array{rows: list<array{dataset: string, source: int, key: string, day: ?string, counts: string, currency: ?string}>, page: int, pages: int, all: int} */
    private function rows(string $figure, MetricContext $context, int $page, int $size): array
    {
        $found = $this->facts->of(MetricRegistry::get($figure), $context, [], $page, $size);
        $dataset = ToldSources::all()[MetricRegistry::get($found['figure'])->source]->dataset;

        return [
            'rows' => array_map(static fn (array $one): array => ['dataset' => $dataset, 'source' => $one['source']['id'], 'key' => $one['key'], 'day' => $one['day'], 'counts' => $one['counts'], 'currency' => $one['currency'] === null ? null : trim((string) $one['currency'])], $found['rows']),
            'page' => $found['page'], 'pages' => $found['pages'], 'all' => $found['all'],
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function name(Figure $one): array
    {
        return ['en' => $one->en, 'ar' => $one->ar];
    }
}

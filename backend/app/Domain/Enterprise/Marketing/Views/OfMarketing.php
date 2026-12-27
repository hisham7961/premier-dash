<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\WhatElse;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Intelligence\Delta;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Seasons\Seasons;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** What the pages of marketing have in common: the names of figures out of the registry, tiles, ways and the days marked on a course. */
trait OfMarketing
{
    private const array UNITS = [
        'ad_click_rate' => Unit::PERCENT, 'ad_claims_per_click' => Unit::PERCENT, 'ad_share_of_sales' => Unit::PERCENT,
        'platform_roas' => Unit::TIMES, 'marketing_efficiency' => Unit::TIMES, 'ad_frequency' => Unit::TIMES,
    ];

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_marketing.'.$what, $with);
    }

    /** A figure is called on a page what it is called everywhere. */
    private static function nameOf(string $figure): Said
    {
        $its = MetricRegistry::get($figure);

        return self::say('as_told', ['words' => ['en' => $its->label, 'ar' => $its->labelAr]]);
    }

    private static function shown(string $figure, Metric $value): Metric
    {
        return isset(self::UNITS[$figure]) && $value->isAvailable() ? Unit::on($value, self::UNITS[$figure]) : $value;
    }

    /**
     * @param  array<string, Metric>  $now
     * @param  array<string, Metric>|null  $before
     * @param  array<string, array<string, Metric>>  $course
     */
    private static function tile(string $figure, array $now, ?array $before = null, array $course = [], ?string $link = null, ?Said $says = null): Tile
    {
        $was = $before[$figure] ?? null;
        $of = MetricRegistry::get($figure);

        return new Tile($figure, self::nameOf($figure), self::shown($figure, $now[$figure]), $was === null ? null : self::shown($figure, $was), $was === null ? null : self::change($figure, $now[$figure], $was),
            $of->higherIsBetter, array_values(array_map(static fn (array $one): ?string => ($one[$figure] ?? null)?->decimal(), $course)), $link, $says);
    }

    /** By how much it differs: of a hundred, and in points where the figure is itself one of a hundred. */
    private static function change(string $figure, Metric $now, Metric $was): Metric
    {
        $delta = Delta::between($now, $was, MetricRegistry::get($figure));
        [$by, $unit] = (self::UNITS[$figure] ?? null) === Unit::PERCENT ? [$delta->points, Unit::POINTS] : [$delta->percent, Unit::PERCENT];

        return $by->isAvailable() ? Unit::on($by, $unit) : $by;
    }

    /** @param  array<string, string|int>  $with */
    private static function way(string $view, array $with = []): string
    {
        return '/enterprise/marketing?'.http_build_query(['view' => 'marketing.'.$view, ...$with]);
    }

    /** By day up to six weeks, then by week, then by month. */
    private static function grain(Ask $ask): string
    {
        return match (true) {
            $ask->days->days() <= 42 => 'day', $ask->days->days() <= 190 => 'week', default => 'month'
        };
    }

    /** @return array<string, list<scalar>> what the filters of the page leave of the accounts and campaigns */
    private static function filters(Ask $ask): array
    {
        return array_filter(['source' => $ask->only(Filter::SOURCE) === null ? [] : [$ask->only(Filter::SOURCE)]]);
    }

    /**
     * Seasons and sharp changes of a budget, on the day they begin.
     *
     * @param  list<array<string, mixed>>  $changed  of `ChangedBudgets`
     * @return list<array{day: string, said: Said, link: ?string}>
     */
    private static function marks(Ask $ask, ?array $countries, array $changed = []): array
    {
        $marks = [];

        foreach (Seasons::between($ask->days->startDate(), $ask->days->endDate(), $countries) as $one) {
            $marks[] = ['day' => max($one->from, $ask->days->startDate()), 'said' => self::say('as_told', ['words' => WhatElse::named($one)]), 'link' => null];
        }

        foreach ($changed as $one) {
            foreach ($one['its']->changes as $change) {
                if ($change['day'] >= $ask->days->startDate()) {
                    $marks[] = ['day' => $change['day'], 'said' => self::say('marks.budget', ['name' => $one['name'], 'was' => self::amount($change['was']), 'is' => self::amount($change['is'])]), 'link' => null];
                }
            }
        }

        usort($marks, static fn (array $one, array $other): int => strcmp($one['day'], $other['day']));

        return $marks;
    }

    /** An amount as a source told it, without the noughts it is kept with. */
    private static function amount(string|int|float $told): string
    {
        return (string) BigDecimal::of((string) $told)->strippedOfTrailingZeros();
    }

    /**
     * The number of the thing a campaign is, by the way the figures name it. One the rules have not looked at yet has none.
     *
     * @param  list<int>  $companies
     * @return array<string, int>
     */
    private static function thingsOf(array $companies): array
    {
        return ReadOnce::of('campaigns as things '.implode(',', $companies), static fn (): array => DB::table('fabric_entity_links')->whereIn('legal_entity_id', $companies)->where('kind', 'campaign')->where('state', 'linked')->whereNull('valid_to')
            ->where('key', 'like', 'c:%')->whereNotNull('connect_source_id')->selectRaw("connect_source_id || ':' || substr(key, 3) as named, fabric_entity_id as thing")->pluck('thing', 'named')->map(static fn (mixed $one): int => (int) $one)->all());
    }

    /** @return list<string>|null the campaigns the filter names, as the figures name them; null where none was chosen */
    private static function chosen(Ask $ask): ?array
    {
        $thing = $ask->only(Filter::CAMPAIGN);

        return $thing === null ? null : array_map(strval(...), array_keys(self::thingsOf($ask->companies), (int) $thing, true));
    }

    /**
     * @param  array<string, mixed>  $cells
     * @return array{key: string, cells: array<string, mixed>, link: ?string, tone: ?string}
     */
    private static function row(string $key, array $cells, ?string $link = null, ?string $tone = null): array
    {
        return ['key' => $key, 'cells' => $cells, 'link' => $link, 'tone' => $tone];
    }

    /**
     * @param  list<Column>  $columns
     * @param  list<array{key: string, cells: array<string, mixed>, link: ?string, tone: ?string}>  $rows
     */
    private static function paged(Ask $ask, string $key, Said $title, array $columns, array $rows, ?Said $says = null): Table
    {
        return new Table($key, $title, $columns, array_slice($rows, ($ask->page - 1) * $ask->size, $ask->size), $ask->page, max(1, (int) ceil(count($rows) / $ask->size)), count($rows), says: $says);
    }

    /** @param  list<array{said: Said, tone: ?string, link: ?string}>  $these */
    private static function sentences(string $key, Said $title, array $these, ?Said $says = null): ?Sentences
    {
        return $these === [] ? null : new Sentences($key, $title, $these, $says);
    }

    /** @param  list<string>  $figures  @return list<Column> */
    private static function columns(array $figures, string ...$main): array
    {
        return array_map(static fn (string $one): Column => new Column($one, self::nameOf($one), Column::FIGURE, in_array($one, $main, true)), $figures);
    }

    /**
     * @param  array<string, Metric>  $metrics
     * @param  list<string>  $figures
     * @return array<string, Metric>
     */
    private static function cells(array $metrics, array $figures): array
    {
        return array_combine($figures, array_map(static fn (string $one): Metric => self::shown($one, $metrics[$one]), $figures));
    }

    private static function inOneCurrency(AdFigures $figures): Said
    {
        return self::say('in_currency', ['currency' => $figures->currency()]);
    }
}

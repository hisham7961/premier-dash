<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Commerce\ShopsRead;
use App\Domain\Enterprise\Things\Views\Product360;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Commerce\CostsOfASale;
use App\Domain\Intelligence\Delta;
use App\Domain\Intelligence\Economics\Left;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\Told\WhatAnOrderLeaves;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** What the views of selling have in common: how they ask for figures, and how they say from where. */
trait OfCommerce
{
    /** Where somebody says the least an article is sold for, or why a store has another price. */
    private const string RULES = '/enterprise/commerce/price-rules';

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_commerce.'.$what, $with);
    }

    /** A name as a source gives it, where only a sentence can stand. */
    private static function named(string $words): Said
    {
        return self::say('as_told', ['words' => $words]);
    }

    /** One currency for the whole page: that of the company, or of the reader where there are several. */
    private static function context(Ask $ask, ?DateRange $days = null): MetricContext
    {
        $currency = $ask->currency ?? ($ask->isAboutOne() ? ReadOnce::of('the currency of '.$ask->companies[0], static fn (): string => FigureNow::currencyOf(LegalEntity::query()->findOrFail($ask->companies[0]))) : null);

        return MetricContext::from(app(CompanyContext::class), $days ?? $ask->days, $currency);
    }

    /**
     * @param  list<string>  $metrics
     * @param  array<string, mixed>  $more  grouping, grain, filters
     */
    private static function ask(Ask $ask, array $metrics, array $more = [], ?DateRange $days = null): QueryResult
    {
        $context = self::context($ask, $days);
        $filters = array_filter([
            'source' => $ask->only(Filter::CHANNEL) ?? $ask->only(Filter::SOURCE), 'country' => $ask->only(Filter::COUNTRY),
        ], static fn (mixed $one): bool => $one !== null);

        $asked = ['metrics' => $metrics, 'limit' => AnalyticsQuery::MAX_LIMIT, ...$more, 'filters' => [...array_map(static fn (mixed $one): array => is_array($one) ? $one : [$one], $filters), ...$more['filters'] ?? []]];

        // Two parts of a page rest on the same figures.
        return ReadOnce::of('selling '.implode(',', $ask->companies).' '.$context->range->key().' '.$context->reportingCurrency.' '.json_encode($asked, JSON_THROW_ON_ERROR), static fn (): QueryResult => app(QueryEngine::class)->run(AnalyticsQuery::fromArray($asked, $ask->reader, $context->range), $context));
    }

    /** @return list<int>|null the stores that were chosen */
    private static function stores(Ask $ask): ?array
    {
        $chosen = $ask->only(Filter::CHANNEL) ?? $ask->only(Filter::SOURCE);

        return $chosen === null ? null : array_map(intval(...), is_array($chosen) ? $chosen : [$chosen]);
    }

    /**
     * What is left of the sales, by the key of a grouping, or altogether: over the orders whose goods have a known cost.
     *
     * @param  string|list<string>|null  $by  one grouping, or several whose keys stand in one line
     * @return array<string, Left>
     */
    private static function left(Ask $ask, string|array|null $by = null, ?DateRange $days = null): array
    {
        if ($by === null) {
            $known = array_find(self::sold($ask, $days)->rows, static fn (ResultRow $one): bool => $one->keys['cost_known'] === 'known');

            return ['' => CostsOfASale::left($known->metrics ?? [])];
        }

        $told = self::ask($ask, ['store_sales_kept', ...array_values(CostsOfASale::FIGURES)], ['dimensions' => (array) $by, 'totals' => false, 'filters' => ['cost_known' => ['known']]], $days);

        return array_map(static fn (ResultRow $one): Left => CostsOfASale::left($one->metrics), array_column(array_map(static fn (ResultRow $one): array => [self::keyOf($one, (array) $by), $one], $told->rows), 1, 0));
    }

    /** What was sold and given back and what it cost: altogether, and apart for the orders with and without a known cost. One question answers a whole page. */
    private static function sold(Ask $ask, ?DateRange $days = null): QueryResult
    {
        return self::ask($ask, ['store_sales_kept', 'store_given_back_of_orders', ...self::seesProfit($ask) ? array_values(CostsOfASale::FIGURES) : []], ['dimensions' => ['cost_known']], $days);
    }

    /** What is left where it means what it says. Without the cost of the goods it would be no more than the sale, and is not told as a result. */
    private static function amountOf(Left $left): Metric
    {
        return self::isWithoutGoods($left) ? Metric::unavailable(Unavailable::NO_COST_BASIS) : $left->amount;
    }

    private static function shareOf(Left $left): Metric
    {
        return self::isWithoutGoods($left) ? Metric::unavailable(Unavailable::NO_COST_BASIS) : self::percent($left->share);
    }

    private static function isWithoutGoods(Left $left): bool
    {
        return array_any($left->before, static fn (Part $one): bool => $one->key === WhatAnOrderLeaves::GOODS);
    }

    /** The costs nobody told, by their names. */
    private static function unknown(Left $left): Said|string
    {
        $name = static fn (Part $one, string $locale): string => $one->untold === null ? ($locale === 'ar' ? $one->ar : $one->en) : (string) __('enterprise_commerce.unknown_of', ['what' => $locale === 'ar' ? $one->ar : $one->en, ...$one->untold], $locale);
        $names = static fn (string $locale): string => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (Part $one): string => $name($one, $locale), $left->before));

        return $left->before === [] ? self::say('nothing_unknown') : self::say('as_told', ['words' => ['en' => $names('en'), 'ar' => $names('ar')]]);
    }

    /** What a cost came to, no surer than it was told: of a part of the orders, or as somebody expects it. */
    private static function amountOfCost(Part $one, ?Money $amount = null): Metric
    {
        $told = $one->amount === null ? ($one->why ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE)) : Metric::ok($amount ?? $one->amount);

        return $one->amount === null || $one->basis === null ? $told : $told->doubted($one->basis, $one->basisAr ?? (string) __('enterprise_commerce.basis.'.($one->standing === Part::ALLOCATED ? 'allocated' : 'assumed'), [], 'ar'));
    }

    private static function leftTile(Left $left): Tile
    {
        return new Tile('left', self::say('tiles.left'), self::amountOf($left), isMoreBetter: true, says: self::say('tiles.left_how'));
    }

    /** Of what was sold, how much had a known cost: what is left is told of this part and of no other. */
    private static function covered(Metric $known, Metric $all): Metric
    {
        return self::share($known, $all);
    }

    /** Out of a hundred, of two amounts in one currency or two numbers. */
    private static function share(Metric $part, Metric $whole): Metric
    {
        foreach ([$whole, $part] as $one) {
            if (! $one->isAvailable() || $one->decimal() === null) {
                return $one->isAvailable() ? Metric::unavailable(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN) : Metric::missingAs($one);
            }
        }

        $all = BigDecimal::of((string) $whole->decimal());

        return $part->money()?->currency !== $whole->money()?->currency || ! $all->isPositive() ? Metric::unavailable(Unavailable::NO_ACTIVITY)
            : Unit::on(Metric::ok(BigDecimal::of((string) $part->decimal())->multipliedBy(100)->dividedBy($all, 2, RoundingMode::HalfUp))->asSureAs($part, $whole), Unit::PERCENT);
    }

    private static function percent(Metric $figure): Metric
    {
        if (! $figure->isAvailable() || $figure->decimal() === null) {
            return $figure;
        }

        return Unit::on(Metric::ok(BigDecimal::of($figure->decimal())->toScale(2, RoundingMode::HalfUp))->asSureAs($figure), Unit::PERCENT);
    }

    private static function money(mixed $amount, ?string $currency): Metric
    {
        return $amount === null || $currency === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok(Money::fromDatabase($amount, trim($currency)));
    }

    private static function number(mixed $one): Metric
    {
        return $one === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok(is_int($one) ? $one : BigDecimal::of((string) $one)->strippedOfTrailingZeros());
    }

    /** A figure of the registry as a tile, with what it was before where that was asked. */
    private static function tile(string $figure, ?QueryResult $now, ?QueryResult $before = null, ?string $title = null, ?string $link = null, ?Said $says = null): Tile
    {
        $value = $now?->totals[$figure] ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        $definition = MetricRegistry::get($figure);
        $was = $before?->totals[$figure] ?? null;

        return new Tile($figure, self::say($title ?? 'tiles.'.$figure), self::shown($figure, $value), $was, $was === null ? null : self::moved($value, $was, $figure), $definition->higherIsBetter, link: $link, says: $says);
    }

    /** By how much out of a hundred it moved, or by how many points where it is a percentage itself. */
    private static function moved(Metric $now, Metric $was, string $figure): Metric
    {
        $delta = Delta::between($now, $was, $definition = MetricRegistry::get($figure));
        $isShare = $definition->valueType === 'percent';
        $by = $isShare ? $delta->points : $delta->percent;

        return $by->isAvailable() ? Unit::on($by, $isShare ? Unit::POINTS : Unit::PERCENT) : $by;
    }

    /**
     * @param  list<string>  $datasets
     * @return list<Covered>
     */
    private static function coverage(Ask $ask, array $datasets = ['orders']): array
    {
        $shops = app(ShopsRead::class);

        return array_merge(...array_map(static fn (string $one): array => $shops->coverage($ask->companies, $one, $ask->days, only: self::stores($ask)), $datasets));
    }

    /** @param  array<string, int|string>  $only  filters that go along */
    private static function to(string $view, ?int $company = null, array $only = []): string
    {
        return '/enterprise/'.strstr($view, '.', true).'?'.http_build_query(['view' => $view, ...$only, ...$company === null ? [] : ['entity' => $company]]);
    }

    private static function wordsOf(string $view): string
    {
        return $view === 'commerce.prices' ? 'price_list' : substr($view, 9);
    }

    /** @param  list<string>  $views */
    private static function leads(array $views, string ...$more): Leads
    {
        return new Leads('ways', self::say('blocks.ways'), array_map(static fn (string $one): array => ['key' => $one, 'title' => self::say(self::wordsOf($one).'.title'), 'says' => self::say(self::wordsOf($one).'.about'), 'link' => self::to('commerce.'.substr($one, 9))], $views));
    }

    /**
     * The course of one or more figures over the days, a step for each day, week or month from the first that is told to the last.
     *
     * @param  list<string>  $figures
     */
    private static function course(Ask $ask, string $title, array $figures, ?Said $says = null): ?Course
    {
        $grain = self::grain($ask->days);
        $by = [];

        foreach (self::ask($ask, $figures, ['grain' => $grain, 'totals' => false])->rows as $one) {
            if ($one->bucket !== null) {
                $by[substr((string) $one->bucket, 0, 10)] = $one->metrics;
            }
        }

        if (count($by) < 2) {
            return null;
        }

        ksort($by);
        [$steps, $last] = [[], (string) array_key_last($by)];

        for ($day = CarbonImmutable::parse((string) array_key_first($by)); $day->toDateString() <= $last; $day = $day->add(1, $grain)) {
            $steps[] = $day->toDateString();
        }

        return new Course($title, self::say('blocks.'.$title), $grain, $steps, array_map(static fn (string $figure): array => [
            'key' => $figure, 'title' => self::say('tiles.'.$figure), 'values' => array_map(static fn (string $step): Metric => isset($by[$step]) ? self::shown($figure, $by[$step][$figure]) : Metric::unavailable(Unavailable::NO_ACTIVITY), $steps),
        ], $figures), says: $says);
    }

    /** A figure of the registry with its unit. */
    private static function shown(string $figure, Metric $value): Metric
    {
        return MetricRegistry::get($figure)->valueType === 'percent' ? self::percent($value) : $value;
    }

    /**
     * Rows of a grouping by its key, without the figures of all of them together unless `totals` asks for those.
     *
     * @param  string|list<string>  $by  one grouping, or several whose keys stand in one line
     * @param  list<string>  $figures
     * @param  array<string, mixed>  $more
     * @return array<string, ResultRow>
     */
    private static function by(Ask $ask, string|array $by, array $figures, array $more = [], ?DateRange $days = null): array
    {
        $found = [];

        foreach (self::ask($ask, $figures, ['dimensions' => (array) $by, 'totals' => false, ...$more], $days)->rows as $one) {
            $found[self::keyOf($one, (array) $by)] = $one;
        }

        return $found;
    }

    /** @param  list<string>  $by */
    private static function keyOf(ResultRow $one, array $by): string
    {
        return implode('|', array_map(static fn (string $of): string => (string) ($one->keys[$of] ?? ''), $by));
    }

    private static function whole(int $number): Metric
    {
        return Metric::ok($number);
    }

    /** Where a thing is told from all sides. */
    private static function toArticle(?int $article, ?int $company): ?string
    {
        return $article === null ? null : self::to(Product360::KEY, $company, ['product' => $article]);
    }

    /** Not named for whom who may not read profit. */
    private static function seesProfit(Ask $ask): bool
    {
        return $ask->has(P::FINANCE_VIEW_PROFIT);
    }

    /** By day up to a month, by week up to half a year, then by month. */
    private static function grain(DateRange $days): string
    {
        return match (true) {
            $days->days() <= 31 => 'day', $days->days() <= 184 => 'week', default => 'month',
        };
    }
}

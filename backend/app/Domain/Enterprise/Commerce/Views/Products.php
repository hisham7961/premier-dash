<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Bars;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Abc\AbcClass;
use App\Domain\Intelligence\Abc\AbcEngine;
use App\Domain\Intelligence\Abc\AbcEntry;
use App\Domain\Intelligence\Abc\AbcRanking;
use App\Domain\Intelligence\Abc\AbcThresholds;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Commerce\Basket;
use App\Domain\Intelligence\Commerce\BasketPair;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\ReadOnce;
use App\Models\User;

/** Each article over all stores as one thing, what few of them bring most, and what is bought together. */
final readonly class Products implements OffersItsOwn, View
{
    use OfCommerce;

    public const string KEY = 'commerce.products';

    private const array CLASSES = [AbcClass::A, AbcClass::B, AbcClass::C];

    /** Articles whose figures are asked for in one question. */
    private const int AT_ONCE = 200;

    public function __construct(private AbcEngine $abc, private Basket $basket) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'commerce', self::say('products.title'), self::say('products.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D04.04', 'D04.10', 'S7.1.3'], ['orders', 'listings'], [Filter::CHANNEL, Filter::STATE, Filter::SEARCH],
        );
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('products.class_'.$one)], self::CLASSES)];
    }

    public function answer(Ask $ask): Answer
    {
        return ReadOnce::during(function () use ($ask): Answer {
            $basket = null;
            $read = function () use (&$basket, $ask): array {
                return $basket ??= $this->basket->over(self::context($ask), self::stores($ask));
            };

            return Building::for($ask)
                ->add(self::say('blocks.at_a_glance'), fn (): Figures => $this->figures($ask, $read()))
                ->add(self::say('blocks.articles'), fn (): Table => $this->table($ask))
                ->add(self::say('blocks.together'), static fn (): Table => self::pairs($read(), $ask))
                ->add(self::say('blocks.basket_sizes'), static fn (): ?Bars => self::sizes($read()))
                ->add(self::say('blocks.ways'), static fn (): Leads => self::leads(['commerce.prices', 'commerce.catalogue', 'commerce.returns']))
                ->answer(self::coverage($ask), method: self::say('products.method'));
        });
    }

    /** By what is left of the sale after the goods, or by the sale where the reader may not see that. */
    private function ranking(Ask $ask): AbcRanking
    {
        return $this->ranked($ask)['ranking'];
    }

    /** @return array{ranking: AbcRanking, result: QueryResult} every article, however many there are, those sold for most first */
    private function ranked(Ask $ask): array
    {
        $context = self::context($ask);
        $stores = self::stores($ask);
        $query = AnalyticsQuery::fromArray(['metrics' => ['store_article_sales'], 'dimensions' => ['article'], 'limit' => AnalyticsQuery::MAX_LIMIT, 'filters' => $stores === null ? [] : ['source' => array_map(strval(...), $stores)]], $ask->reader, $context->range);

        return ReadOnce::of('the articles by their classes '.$context->range->key().json_encode([$context->entityIds, $context->reportingCurrency, $stores]), fn (): array => $this->abc->run($query, $context, AbcThresholds::default()));
    }

    private function figures(Ask $ask, array $basket): Figures
    {
        $ranking = $this->ranking($ask);
        $first = count(array_filter($ranking->entries, static fn (AbcEntry $one): bool => $one->class === AbcClass::A));
        $shown = ['store_article_sales', 'store_article_pieces', ...self::seesProfit($ask) ? ['store_article_profit', 'store_article_margin'] : []];
        [$now, $before] = [self::ask($ask, $shown), $ask->against === null ? null : self::ask($ask, $shown, days: $ask->against)];

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            ...array_map(static fn (string $one): Tile => self::tile($one, $now, $before), $shown),
            new Tile('articles', self::say('tiles.articles'), $ranking->available ? self::whole($ranking->totalEntities) : Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE)),
            new Tile('first_class', self::say('tiles.first_class'), $ranking->available ? self::whole($first) : Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), says: self::say('tiles.first_class_how')),
            new Tile('basket_pieces', self::say('tiles.basket_pieces'), $basket['orders'] === 0 ? Metric::unavailable(Unavailable::NO_ACTIVITY) : self::number($basket['pieces'])),
            new Tile('several', self::say('tiles.several'), $basket['orders'] === 0 ? Metric::unavailable(Unavailable::NO_ACTIVITY) : self::share(self::whole($basket['several']), self::whole($basket['orders'])), isMoreBetter: true),
        ]);
    }

    private function table(Ask $ask): Table
    {
        $ranking = $this->ranking($ask);
        $sees = self::seesProfit($ask);
        [$class, $search] = [$ask->only(Filter::STATE), $ask->only(Filter::SEARCH)];
        $classes = [];

        foreach ($ranking->entries as $one) {
            $classes[(string) ($one->keys['article'] ?? '')] = $one;
        }

        $all = [];

        foreach ($this->ranked($ask)['result']->rows as $one) {
            $key = (string) ($one->keys['article'] ?? '');

            if (($class === null || ($classes[$key]->class ?? null) === $class) && ($search === null || mb_stripos((string) $one->labels['article'], (string) $search) !== false)) {
                $all[$key] = $one;
            }
        }

        $shown = $this->figuresOf($ask, array_slice($all, ($ask->page - 1) * $ask->size, $ask->size, true), $sees);
        $all = count($all);

        return new Table('articles', self::say('blocks.articles'), [
            new Column('article', self::say('columns.article'), Column::WORDS, true), new Column('class', self::say('columns.class'), Column::STATE), new Column('sales', self::say('tiles.store_article_sales'), Column::FIGURE, true), new Column('part', self::say('columns.part_of_sales'), Column::FIGURE), new Column('pieces', self::say('tiles.store_article_pieces'), Column::FIGURE),
            ...$sees ? [new Column('profit', self::say('tiles.store_article_profit'), Column::FIGURE, true), new Column('margin', self::say('tiles.store_article_margin'), Column::FIGURE), new Column('known', self::say('columns.cost_known_for'), Column::FIGURE)] : [],
            new Column('back', self::say('tiles.store_article_back_rate'), Column::FIGURE),
        ], array_map(static fn (int|string $key, ResultRow $one): array => ['key' => 'article-'.($key === '' ? 'unnamed' : $key), 'link' => $key === '' ? null : self::toArticle((int) $key, $ask->isAboutOne() ? $ask->companies[0] : null), 'tone' => null, 'cells' => array_filter([
            'article' => $key === '' ? self::say('products.not_known') : (string) $one->labels['article'],
            'class' => in_array($classes[$key]->class ?? null, self::CLASSES, true) ? Column::state(self::say('products.short_'.$classes[$key]->class), ['a' => 'good', 'b' => 'watch', 'c' => 'unknown'][$classes[$key]->class]) : null,
            'sales' => $one->metrics['store_article_sales'], 'part' => isset($classes[$key]) && $classes[$key]->share !== null ? self::percent(self::number((string) $classes[$key]->share)) : null, 'pieces' => $one->metrics['store_article_pieces'], 'back' => self::percent($one->metrics['store_article_back_rate']),
            ...$sees ? ['profit' => $one->metrics['store_article_profit'], 'margin' => self::percent($one->metrics['store_article_margin']), 'known' => self::share($one->metrics['store_article_sales_with_cost'], $one->metrics['store_article_sales'])] : [],
        ], static fn (mixed $cell): bool => $cell !== null)], array_keys($shown), $shown), $ask->page, max(1, (int) ceil($all / $ask->size)), $all, says: self::say('products.how'));
    }

    /**
     * The figures of the articles of one page, in their order.
     *
     * @param  array<int|string, ResultRow>  $these
     * @return array<int|string, ResultRow>
     */
    private function figuresOf(Ask $ask, array $these, bool $sees): array
    {
        $shown = ['store_article_sales', 'store_article_pieces', 'store_article_back_rate', ...$sees ? ['store_article_sales_with_cost', 'store_article_profit', 'store_article_margin'] : []];
        $told = [];

        // What is not linked to an article has no number to be asked for by, and comes with the first of all.
        foreach (isset($these['']) ? [null] : array_chunk(array_keys($these), self::AT_ONCE) as $some) {
            $told += self::by($ask, 'article', $shown, $some === null ? [] : ['filters' => ['article' => array_map(strval(...), $some)]]);
        }

        foreach (isset($these['']) ? array_chunk(array_keys(array_diff_key($these, $told)), self::AT_ONCE) : [] as $some) {
            $told += self::by($ask, 'article', $shown, ['filters' => ['article' => array_map(strval(...), $some)]]);
        }

        return array_intersect_key(array_replace($these, $told), $these);
    }

    /** @param  array<string, mixed>  $basket */
    private static function pairs(array $basket, Ask $ask): Table
    {
        $company = $ask->isAboutOne() ? $ask->companies[0] : null;

        return new Table('together', self::say('blocks.together'), [
            new Column('one', self::say('columns.article'), Column::WORDS, true), new Column('other', self::say('columns.with'), Column::WORDS, true), new Column('both', self::say('columns.orders_with_both'), Column::FIGURE, true), new Column('support', self::say('columns.support'), Column::FIGURE),
            new Column('confidence', self::say('columns.confidence'), Column::FIGURE), new Column('lift', self::say('columns.lift'), Column::FIGURE), new Column('verdict', self::say('columns.says'), Column::STATE),
        ], array_map(static fn (BasketPair $one): array => ['key' => "pair-{$one->one}-{$one->other}", 'link' => self::toArticle($one->one, $company), 'tone' => null, 'cells' => [
            'one' => $one->oneName, 'other' => $one->otherName, 'both' => self::whole($one->both), 'support' => self::percent(self::number($one->support)), 'confidence' => self::percent(self::number($one->confidence)), 'lift' => Unit::on(self::number($one->lift), Unit::TIMES),
            'verdict' => match (true) {
                $one->isMore => Column::state(self::say('products.worth_a_look'), 'good'), $one->isEnough => Column::state(self::say('products.by_chance'), 'unknown'), default => Column::state(self::say('products.says_nothing'), 'unknown'),
            },
        ]], $basket['pairs']), all: count($basket['pairs']), says: self::say('products.together_how', ['orders' => Basket::LEAST['orders'], 'both' => Basket::LEAST['both']]));
    }

    /** @param  array<string, mixed>  $basket */
    private static function sizes(array $basket): ?Bars
    {
        return $basket['sizes'] === [] ? null : new Bars('basket_sizes', self::say('blocks.basket_sizes'), self::say('tiles.store_order_count'), array_map(static fn (array $one): array => [
            'key' => 'n'.$one['articles'], 'title' => self::say('products.size_'.$one['articles']), 'value' => self::whole($one['orders']), 'beside' => self::share(self::whole($one['orders']), self::whole($basket['orders'])), 'link' => null,
        ], $basket['sizes']), self::say('columns.part_of_orders'));
    }
}

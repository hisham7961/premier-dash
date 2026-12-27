<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Things\WordOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Bars;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Shares;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Commerce\GivenReasons;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Lang;

/** What came back and what was cancelled: why, how much money, and what became of the goods. */
final readonly class Returns implements View
{
    use OfCommerce;

    public const string KEY = 'commerce.returns';

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'commerce', self::say('returns.title'), self::say('returns.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D04.08'], ['returns', 'orders'], [Filter::CHANNEL],
        );
    }

    public function answer(Ask $ask): Answer
    {
        return ReadOnce::during(static fn (): Answer => Building::for($ask)
            ->add(self::say('blocks.at_a_glance'), static fn (): Figures => self::figures($ask))
            ->add(self::say('blocks.returns_over_time'), static fn (): ?Course => self::course($ask, 'returns_over_time', ['store_returns'], self::say('returns.by_their_day')))
            ->add(self::say('blocks.reasons'), static fn (): ?Table => self::reasons($ask))
            ->add(self::say('blocks.cancelled'), static fn (): ?Bars => self::cancelled($ask))
            ->add(self::say('blocks.stages'), static fn (): ?Shares => self::stages($ask))
            ->add(self::say('blocks.returned_articles'), static fn (): Table => self::articles($ask))
            ->answer(self::coverage($ask, ['returns', 'orders']), method: self::say('returns.method')));
    }

    private static function figures(Ask $ask): Figures
    {
        $shown = ['store_returns', 'store_refunded', 'store_return_rate', 'store_orders_cancelled', 'store_cancel_rate'];
        [$now, $before] = [self::ask($ask, $shown), $ask->against === null ? null : self::ask($ask, $shown, days: $ask->against)];
        $sold = self::sold($ask);

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            ...array_map(static fn (string $one): Tile => self::tile($one, $now, $before), $shown),
            self::tile('store_given_back_of_orders', $sold, says: self::say('returns.of_these_orders')),
            ...self::seesProfit($ask) ? [self::tile('store_way_back_cost', $sold)] : [],
        ]);
    }

    private static function reasons(Ask $ask): ?Table
    {
        $rows = GivenReasons::ofReturns(self::context($ask), self::stores($ask));
        $all = array_sum(array_column($rows, 'number'));

        return $rows === [] ? null : new Table('reasons', self::say('blocks.reasons'), [
            new Column('reason', self::say('columns.reason'), Column::WORDS, true), new Column('number', self::say('tiles.store_returns'), Column::FIGURE, true), new Column('share', self::say('columns.share'), Column::FIGURE, true), new Column('shelf', self::say('columns.on_the_shelf'), Column::FIGURE), new Column('gone', self::say('columns.not_on_the_shelf'), Column::FIGURE),
        ], array_map(static fn (array $one): array => ['key' => 'reason-'.($one['reason'] ?? 'none'), 'link' => null, 'tone' => null, 'cells' => [
            'reason' => self::reason($one['reason']), 'number' => self::whole($one['number']), 'share' => self::share(self::whole($one['number']), self::whole($all)), 'shelf' => self::whole($one['on_shelf']), 'gone' => self::whole($one['not_on_shelf']),
        ]], $rows), all: count($rows), says: self::say('returns.reasons_how'));
    }

    private static function reason(?string $told): Said
    {
        return $told === null || $told === '' ? self::say('not_told') : (Lang::has('enterprise_commerce.told_reasons.'.$told) ? self::say('told_reasons.'.$told) : self::named(str_replace('_', ' ', $told)));
    }

    private static function cancelled(Ask $ask): ?Bars
    {
        $rows = GivenReasons::ofCancelled(self::context($ask), self::stores($ask));

        return $rows === [] ? null : new Bars('cancelled', self::say('blocks.cancelled'), self::say('tiles.store_orders_cancelled'), array_map(static fn (array $one): array => [
            'key' => 'why-'.($one['reason'] ?? 'none'), 'title' => self::reason($one['reason']), 'value' => self::whole($one['number']), 'beside' => null, 'link' => null,
        ], array_slice($rows, 0, 10)));
    }

    private static function stages(Ask $ask): ?Shares
    {
        $rows = self::by($ask, 'told_state', ['store_returns'], ['totals' => true]);
        $all = self::ask($ask, ['store_returns'], ['dimensions' => ['told_state'], 'totals' => true])->totals['store_returns'];

        return $rows === [] ? null : new Shares('stages', self::say('blocks.stages'), $all, array_map(static fn (int|string $stage, ResultRow $one): array => [
            'key' => (string) $stage ?: 'unknown', 'title' => WordOf::of('returns', 'stage', (string) $stage ?: 'unknown'), 'value' => $one->metrics['store_returns'], 'share' => self::share($one->metrics['store_returns'], $all)->decimal(), 'link' => null,
        ], array_keys($rows), $rows));
    }

    private static function articles(Ask $ask): Table
    {
        $rows = array_filter(self::by($ask, 'article', ['store_article_pieces_back', 'store_article_pieces', 'store_article_back_rate', 'store_article_sales']), static fn (ResultRow $one): bool => $one->metrics['store_article_pieces_back']->isAvailable() && BigDecimal::of($one->metrics['store_article_pieces_back']->decimal())->isPositive());
        uasort($rows, static fn (ResultRow $one, ResultRow $other): int => BigDecimal::of($other->metrics['store_article_pieces_back']->decimal())->compareTo($one->metrics['store_article_pieces_back']->decimal()));
        $shown = array_slice($rows, ($ask->page - 1) * $ask->size, $ask->size, true);

        return new Table('returned_articles', self::say('blocks.returned_articles'), [
            new Column('article', self::say('columns.article'), Column::WORDS, true), new Column('back', self::say('tiles.store_article_pieces_back'), Column::FIGURE, true), new Column('pieces', self::say('tiles.store_article_pieces'), Column::FIGURE), new Column('rate', self::say('tiles.store_article_back_rate'), Column::FIGURE, true),
        ], array_map(static fn (int|string $key, ResultRow $one): array => ['key' => 'article-'.($key === '' ? 'unnamed' : $key), 'link' => $key === '' ? null : self::toArticle((int) $key, $ask->isAboutOne() ? $ask->companies[0] : null), 'tone' => null, 'cells' => [
            'article' => $key === '' ? self::say('products.not_known') : (string) $one->labels['article'], 'back' => $one->metrics['store_article_pieces_back'], 'pieces' => $one->metrics['store_article_pieces'], 'rate' => self::percent($one->metrics['store_article_back_rate']),
        ]], array_keys($shown), $shown), $ask->page, max(1, (int) ceil(count($rows) / $ask->size)), count($rows), says: self::say('returns.articles_how'));
    }
}

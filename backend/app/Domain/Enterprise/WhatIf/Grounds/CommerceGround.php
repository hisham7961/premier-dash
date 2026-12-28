<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Grounds;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Domain\Enterprise\WhatIf\FiguresOfTheGround;
use App\Domain\Enterprise\WhatIf\GroundTold;
use App\Domain\Enterprise\WhatIf\TellsAGround;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\WhatIf\Models\CommerceSale;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Strategy\Said;

/** What the shops sold, of one article or of all, at which price on average and with which costs. */
final readonly class CommerceGround implements TellsAGround
{
    private const int ARTICLES = 30;

    public function model(): string
    {
        return CommerceSale::KEY;
    }

    public function permissions(): array
    {
        return [P::ENTERPRISE_VIEW_COMMERCE];
    }

    public function takesSeveral(): bool
    {
        return true;
    }

    public function tellsWhatCame(): bool
    {
        return true;
    }

    public function of(Asked $ask): GroundTold
    {
        $figures = new FiguresOfTheGround($ask);
        $rows = array_values(array_filter($figures->figures->rows(['store_article_sales'], ['article'], most: self::ARTICLES), static fn (ResultRow $one): bool => ($one->keys['article'] ?? '') !== ''));
        $article = array_find($rows, static fn (ResultRow $one): bool => (string) $one->keys['article'] === ($ask->of['article'] ?? null));
        $only = $article === null ? [] : ['article' => [(string) $article->keys['article']]];
        $its = $figures->totals(['store_article_sales', 'store_article_pieces', 'store_article_sales_with_cost', 'store_article_cost', 'store_article_pieces_given_back'], $only);
        $all = $figures->totals(['store_sales_net', 'store_items_sold', 'store_marketplace_fees', 'store_payment_fees', 'store_delivery_cost', 'ad_spend']);
        // What was given back is out of the sales already, and the model takes the pieces sent back off by themselves.
        $price = Pooled::pieceKept($its['store_article_sales'], $its['store_article_pieces'], $its['store_article_pieces_given_back']);
        // The cost of a piece is known for the pieces that have one: as much of the price as their cost is of their sales.
        $cost = $price->isAvailable() && $its['store_article_cost']->isAvailable() ? Pooled::ratio($its['store_article_cost'], $its['store_article_sales_with_cost'], 1) : $its['store_article_cost'];
        $cost = $cost->isAvailable() && $price->money() !== null ? Metric::ok($price->money()->multipliedBy((string) $cost->decimal()))->asSureAs($price, $cost) : $cost;

        return new GroundTold(array_filter([
            'price' => $figures->present($price, Unit::MONEY, 'store_article_sales', 'store_article_pieces', 'store_article_pieces_given_back'), 'pieces' => $figures->present($its['store_article_pieces'], Unit::NUMBER, 'store_article_pieces'),
            'piece_cost' => $figures->present($cost, Unit::MONEY, 'store_article_cost', 'store_article_sales_with_cost'), 'returns' => $figures->present(Pooled::ratio($its['store_article_pieces_given_back'], $its['store_article_pieces'], 100), Unit::PERCENT, 'store_article_pieces_given_back', 'store_article_pieces'),
            // Fees and parcels are told by order: of one article they are what a piece bears on average in these shops.
            'delivery' => $figures->present(Pooled::ratio($all['store_delivery_cost'], $all['store_items_sold']), Unit::MONEY, 'store_delivery_cost', 'store_items_sold'),
            'commission' => $figures->present(Pooled::ratio($all['store_marketplace_fees'], $all['store_sales_net'], 100), Unit::PERCENT, 'store_marketplace_fees', 'store_sales_net'),
            'payment' => $figures->present(Pooled::ratio($all['store_payment_fees'], $all['store_sales_net'], 100), Unit::PERCENT, 'store_payment_fees', 'store_sales_net'),
            // Nobody says which article an advertisement sold.
            'ads' => $article === null ? $figures->present($all['ad_spend'], Unit::MONEY, 'ad_spend') : null,
        ]), notes: [Said::of('enterprise_whatif.ground.commerce'), ...($article === null ? [] : [Said::of('enterprise_whatif.ground.one_article')])], choices: [[
            'key' => 'article', 'value' => $article === null ? null : (string) $article->keys['article'],
            'options' => array_map(static fn (ResultRow $one): array => ['value' => (string) $one->keys['article'], 'title' => (string) $one->labels['article']], $rows),
        ]]);
    }
}

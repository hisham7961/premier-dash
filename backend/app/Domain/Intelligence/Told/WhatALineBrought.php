<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/**
 * What each line of the orders of stores brought and what its goods cost, two rows for a line: `sold` and `cost`.
 *
 * It rests on {@see WhatAnOrderLeaves}: an order of which nothing was kept brought nothing by any of its lines. A
 * reduction on the whole order is shared out by what each line comes to. A refund that names no piece stays on the order,
 * for nobody knows which article it was for.
 */
final class WhatALineBrought
{
    public const string SOLD = 'sold';

    public const string COST = 'cost';

    /** @param  string  $companies  their numbers, or 0 */
    public static function from(string $companies, string $from, string $to): string
    {
        return WorkedOut::rows("what lines of {$companies} brought from {$from} to {$to}", static fn (): string => self::statement($companies, $from, $to));
    }

    /** Columns: those of a line, and kind, currency, amount, pieces, pieces_back, assumed, untaxed, costed, and beside a cost what one piece costs and how many were sold of it. */
    private static function statement(string $companies, string $from, string $to): string
    {
        [$article, $book] = WhatAnOrderLeaves::article();
        $left = WhatAnOrderLeaves::from($companies, $from, $to);

        return <<<SQL
            with whole as materialized (
                select l.parent_id, bool_or(l.untaxed) as untaxed, sum(l.amount) filter (where l.kind = 'sale') = 0 and count(*) filter (where l.kind = 'given_back') > 0 as is_all_back,
                    coalesce(sum(l.amount) filter (where l.kind = 'goods') = 0, false) as is_in_stock
                from {$left} as l where l.kind in ('sale', 'given_back', 'goods') group by l.parent_id
            ), back as materialized (
                select f.id, sum(rl.quantity) as pieces, sum(rl.quantity) filter (where rl.condition = 'sellable' or r.is_restocked and rl.condition is distinct from 'damaged') as in_stock
                from whole w join fabric_orders o on o.id = w.parent_id join fabric_returns r on r.legal_entity_id = o.legal_entity_id and r.connect_source_id = o.connect_source_id and r.order_key = o.key join fabric_return_lines rl on rl.parent_id = r.id
                join fabric_order_lines f on f.parent_id = o.id and (rl.line_key = f.key or rl.line_key is null and rl.sku = f.sku)
                where r.gone_at is null and r.kind in ('return', 'exchange') and r.stage in ('received', 'refunded') group by f.id
            ), lines as materialized (
                select f.*, h.currency, w.untaxed, w.is_all_back, coalesce(f.total - case when h.is_tax_inside then coalesce(f.tax, 0) else 0 end, case when f.is_gift then 0 end) as net,
                    case when w.is_all_back then f.quantity else least(f.quantity, greatest(coalesce(f.returned_quantity, 0), coalesce(back.pieces, 0))) end as pieces_back,
                    case when w.is_all_back and w.is_in_stock then f.quantity else coalesce(back.in_stock, 0) end as in_stock,
                    h.total - coalesce(h.shipping, 0) - coalesce(h.other_charges, 0) - case when h.is_tax_inside then 0 else coalesce(h.tax, 0) end as of_goods,
                    sum(f.total) over (partition by f.parent_id) as of_lines, coalesce(f.cost, b.cost) as piece_cost, f.cost is null as is_of_books, case when f.cost is null then b.currency else h.currency end as cost_currency
                from whole w join fabric_orders h on h.id = w.parent_id join fabric_order_lines f on f.parent_id = h.id left join back on back.id = f.id {$article}
                left join lateral (select nullif(p.standard_price, 0) as cost, p.currency_code as currency from products p where f.cost is null and p.id = {$book} and p.currency_code is not null) as b on true
            ), told as (
                select l.id, l.legal_entity_id, l.connect_source_id, l.parent_id, l.key, l.product_key, l.variant_key, l.sku, l.barcode, l.name, l.category, l.is_gift, l.quantity as pieces, l.pieces_back, l.untaxed, l.piece_cost is not null as costed,
                    l.currency, l.net * case when l.of_lines > 0 and l.of_goods >= 0 and l.of_goods < l.of_lines then l.of_goods / l.of_lines else 1 end * case when l.quantity > 0 then (l.quantity - l.pieces_back) / l.quantity when l.is_all_back then 0 else 1 end as sold,
                    coalesce(l.cost_currency, l.currency) as cost_currency, l.piece_cost * greatest(l.quantity - l.in_stock, 0) as cost, l.is_of_books, l.piece_cost, l.quantity
                from lines l
            )
            select id, legal_entity_id, connect_source_id, parent_id, key, product_key, variant_key, sku, barcode, name, category, is_gift, 'sold' as kind, currency, sold as amount, pieces, pieces_back, false as assumed, untaxed, costed, null::numeric as piece_cost, null::numeric as costed_pieces from told
            union all
            select id, legal_entity_id, connect_source_id, parent_id, key, product_key, variant_key, sku, barcode, name, category, is_gift, 'cost', cost_currency, cost, null, null, is_of_books and cost is not null, untaxed, costed, piece_cost, quantity from told
            SQL;
    }
}

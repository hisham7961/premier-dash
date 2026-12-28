<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/**
 * What each line of the orders of stores brought and what its goods cost, two rows for a line: `sold` and `cost`.
 *
 * It rests on {@see WhatAnOrderLeaves}: an order of which nothing was kept brought nothing by any of its lines. A
 * reduction on the whole order is shared out by what each line comes to, and so is its tax among the lines that say none.
 * A piece that came back is off its line once its money is given back, as on the order. A refund that names no piece stays
 * on the order, for nobody knows which article it was for.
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

    /** Columns: those of a line, and kind, currency, amount, pieces, pieces_back, pieces_out (those whose money is out of the sale), assumed, untaxed, costed, and beside a cost what one piece costs and how many were sold of it. */
    private static function statement(string $companies, string $from, string $to): string
    {
        [$article, $book] = WhatAnOrderLeaves::article();
        [$left, $back, $own] = [WhatAnOrderLeaves::from($companies, $from, $to), WhatAnOrderLeaves::cameBack('taken_out'), WhatAnOrderLeaves::ownCost()];

        return <<<SQL
            with whole as materialized (
                select l.parent_id, l.legal_entity_id, bool_or(l.untaxed) as untaxed, sum(l.amount) filter (where l.kind = 'given_back') as given, sum(l.amount) filter (where l.kind = 'sale') = 0 and count(*) filter (where l.kind = 'given_back') > 0 as is_all_back,
                    coalesce(sum(l.amount) filter (where l.kind = 'goods') = 0, false) as is_in_stock
                from {$left} as l where l.kind in ('sale', 'given_back', 'goods') group by l.parent_id, l.legal_entity_id
            ), taken_out as materialized (
                select w.parent_id, round(coalesce(w.given, 0) * case when h.total > coalesce(h.tax, 0) then h.total / (h.total - coalesce(h.tax, 0)) else 1 end, 6) as given from whole w join fabric_orders h on h.id = w.parent_id and h.legal_entity_id = w.legal_entity_id
            ), {$back}, taxed as materialized (
                select f.id, case when h.is_tax_inside and f.tax is null and h.tax > 0 then f.total * least(h.tax / nullif(h.total, 0), greatest(h.tax - coalesce(sum(f.tax) over its, 0), 0) / nullif(sum(f.total) filter (where f.tax is null) over its, 0)) end as part
                from whole w join fabric_orders h on h.id = w.parent_id and h.legal_entity_id = w.legal_entity_id join fabric_order_lines f on f.parent_id = h.id window its as (partition by f.parent_id)
            ), lines as materialized (
                select f.*, h.currency, w.untaxed or h.is_tax_inside is null and coalesce(h.tax, 0) <> 0 as untaxed, taxed.part is not null as is_tax_shared, w.is_all_back, coalesce(f.total - case when h.is_tax_inside then coalesce(f.tax, taxed.part, 0) else 0 end, case when f.is_gift then 0 end) as net,
                    case when w.is_all_back then f.quantity else least(f.quantity, greatest(coalesce(f.returned_quantity, 0), coalesce(back.pieces, 0))) end as pieces_back, coalesce(back.out, 0) as pieces_out,
                    case when w.is_all_back and w.is_in_stock then f.quantity else coalesce(back.in_stock, 0) end as in_stock,
                    h.total - coalesce(h.shipping, 0) - coalesce(h.other_charges, 0) - case when h.is_tax_inside then 0 else coalesce(h.tax, 0) end as of_goods,
                    sum(f.total) over (partition by f.parent_id) as of_lines, coalesce({$own}, b.cost) as piece_cost, {$own} is null as is_of_books, case when {$own} is null then b.currency else h.currency end as cost_currency
                from whole w join fabric_orders h on h.id = w.parent_id and h.legal_entity_id = w.legal_entity_id join fabric_order_lines f on f.parent_id = h.id join taxed on taxed.id = f.id left join back on back.id = f.id {$article}
                left join lateral (select nullif(p.standard_price, 0) as cost, p.currency_code as currency from products p where {$own} is null and p.id = {$book} and p.currency_code is not null) as b on true
            ), told as (
                select l.id, l.legal_entity_id, l.connect_source_id, l.parent_id, l.key, l.product_key, l.variant_key, l.sku, l.barcode, l.name, l.category, l.is_gift, l.quantity as pieces, l.pieces_back, case when l.is_all_back then l.quantity else l.pieces_out end as pieces_out, l.untaxed, l.piece_cost is not null as costed,
                    l.currency, l.net * case when l.of_lines > 0 and l.of_goods >= 0 and l.of_goods < l.of_lines then l.of_goods / l.of_lines else 1 end * case when l.is_all_back then 0 when l.quantity > 0 then (l.quantity - l.pieces_out) / l.quantity else 1 end as sold, l.is_tax_shared,
                    coalesce(l.cost_currency, l.currency) as cost_currency, l.piece_cost * greatest(l.quantity - l.in_stock, 0) as cost, l.is_of_books, l.piece_cost, l.quantity
                from lines l
            )
            select id, legal_entity_id, connect_source_id, parent_id, key, product_key, variant_key, sku, barcode, name, category, is_gift, 'sold' as kind, currency, sold as amount, pieces, pieces_back, pieces_out, is_tax_shared as assumed, untaxed, costed, null::numeric as piece_cost, null::numeric as costed_pieces from told
            union all
            select id, legal_entity_id, connect_source_id, parent_id, key, product_key, variant_key, sku, barcode, name, category, is_gift, 'cost', cost_currency, cost, null, null, null, is_of_books and cost is not null, untaxed, costed, piece_cost, quantity from told
            SQL;
    }
}

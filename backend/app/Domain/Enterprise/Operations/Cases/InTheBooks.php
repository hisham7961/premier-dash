<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

/**
 * The goods and the bills of an order in Odoo, of a customer or at a supplier. An invoice belongs to the order it names as
 * its origin there, and is paid on the day its last part was matched. The goods moved when all of them had: while a part is
 * still to come, or is still to be billed, the order is neither through nor paid.
 */
trait InTheBooks
{
    /** Said beside {@see goodsAndBills()}. */
    private const IS_GOING_ON = "(goods.is_open or coalesce(o.invoice_status, '') = 'to invoice' or billed.is_open)";

    private static function goodsAndBills(string $order, string $way, string $bill): string
    {
        return "left join lateral (
                select case when bool_and(s.state = 'done') then max(s.date_done) end as at, coalesce(bool_or(s.state <> 'done'), false) as is_open
                from shipments s where s.odoo_connection_id = o.odoo_connection_id and s.{$order} = o.odoo_id and s.picking_type_code = '{$way}' and s.state <> 'cancel' and s.removed_at is null
            ) goods on true
            left join lateral (
                select min(i.invoice_date) as day, coalesce(bool_or(i.payment_state not in ('paid', 'in_payment', 'reversed')), false) as is_open, case when bool_and(i.payment_state in ('paid', 'in_payment')) filter (where i.payment_state is distinct from 'reversed') and coalesce(o.invoice_status, '') <> 'to invoice' then max((select max(r.max_date) from accounting_entry_lines l join accounting_reconciliations r on r.odoo_connection_id = l.odoo_connection_id and r.removed_at is null and (r.debit_move_line_odoo_id = l.odoo_id or r.credit_move_line_odoo_id = l.odoo_id)
                    where l.odoo_connection_id = i.odoo_connection_id and l.move_odoo_id = i.odoo_id)) end as paid_on
                from invoices i where i.odoo_connection_id = o.odoo_connection_id and i.company_id = o.company_id and i.invoice_origin = o.name and i.move_type = '{$bill}' and i.state = 'posted' and i.removed_at is null
            ) billed on true";
    }

    /**
     * What moved is looked for from the goods and the bills that did, once for all orders.
     *
     * @return array{moved: string, open: string}
     */
    private static function olderInTheBooks(int $company, string $from, string $order, string $way, string $bill): array
    {
        $books = self::books($company);
        $goods = "(f.odoo_connection_id, f.odoo_id) in (select s.odoo_connection_id, s.{$order} from shipments s where s.company_id in ({$books}) and s.picking_type_code = '{$way}' and s.removed_at is null and s.{$order} is not null and";
        $its = "i.company_id in ({$books}) and i.move_type = '{$bill}' and i.state = 'posted' and i.removed_at is null";
        $bills = '(f.odoo_connection_id, f.company_id, f.name) in (select i.odoo_connection_id, i.company_id, i.invoice_origin from';

        return [
            'moved' => "{$goods} s.state = 'done' and s.date_done >= {$from}) or {$bills} invoices i where {$its} and i.invoice_date >= {$from})
                or {$bills} accounting_reconciliations r join accounting_entry_lines l on l.odoo_connection_id = r.odoo_connection_id and l.odoo_id in (r.debit_move_line_odoo_id, r.credit_move_line_odoo_id) join invoices i on i.odoo_connection_id = l.odoo_connection_id and i.odoo_id = l.move_odoo_id where r.max_date >= {$from} and r.removed_at is null and {$its})",
            'open' => "f.invoice_status = 'to invoice' or {$goods} s.state not in ('done', 'cancel')) or {$bills} invoices i where {$its} and i.payment_state not in ('paid', 'in_payment', 'reversed'))
                or f.invoice_status is distinct from 'invoiced' and not exists (select 1 from invoices i where i.odoo_connection_id = f.odoo_connection_id and i.invoice_origin = f.name and {$its})",
        ];
    }

    /** Whether goods are moved in these books at all: a company that serves has no store. */
    private static function isMoving(int $company, string $way): string
    {
        return 'exists (select 1 from shipments s where s.company_id in ('.self::books($company).") and s.picking_type_code = '{$way}' and s.removed_at is null)";
    }
}

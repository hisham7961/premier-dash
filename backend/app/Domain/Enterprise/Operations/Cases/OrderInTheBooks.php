<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Process\Template;

/**
 * From an order in Odoo to its payment there. One that is linked to an order of a shop is a case of `order_to_cash` and
 * stands there alone. What the books know of delivery is when the goods left the store.
 */
final class OrderInTheBooks extends FromRecords
{
    public function key(): string
    {
        return 'order_in_the_books';
    }

    public function template(): Template
    {
        return new Template($this->key(), ['ordered', 'shipped', 'invoiced', 'paid'], ['ordered'], [['shipped', 'paid'], ['invoiced', 'paid']], loose: ['invoiced', 'paid'], optional: ['shipped']);
    }

    public function needs(): array
    {
        return [P::SALES_VIEW, P::FINANCE_VIEW];
    }

    public function datasets(): array
    {
        return ['odoo:sales', 'odoo:ledger'];
    }

    protected function its(int $company, string $from, string $until): string
    {
        return 'select f.id from sales_orders f where f.company_id in ('.self::books($company).") and f.date_order >= {$from} and f.date_order < {$until} and f.state in ('sale', 'done') and f.removed_at is null
            and not exists (select 1 from fabric_entity_links l join fabric_entity_links shop on shop.fabric_entity_id = l.fabric_entity_id and shop.legal_entity_id = l.legal_entity_id and shop.origin like 'source:%' and shop.state = 'linked' and shop.valid_to is null
                where l.legal_entity_id = {$company} and l.kind = 'order' and l.origin = 'odoo:' || f.odoo_connection_id and l.key = f.odoo_id::text and l.state = 'linked' and l.valid_to is null)";
    }

    protected function lines(int $company, string $from, string $until): string
    {
        $steps = self::values(['ordered' => ['o.date_order'], 'shipped' => ['sent.at'], 'invoiced' => [null, 'billed.day'], 'paid' => [null, 'billed.paid_on']]);

        // An invoice belongs to the order it names as its origin in Odoo, and is paid on the day its last part was matched there.
        return "select 'odoo:' || o.id as c, step.*, ".self::traits(['team' => 'o.team_odoo_id'])." as traits
            from ({$this->its($company, $from, $until)}) its join sales_orders o on o.id = its.id
            left join lateral (select max(s.date_done) as at from shipments s where s.odoo_connection_id = o.odoo_connection_id and s.sale_order_odoo_id = o.odoo_id and s.picking_type_code = 'outgoing' and s.state = 'done' and s.removed_at is null) sent on true
            left join lateral (
                select min(i.invoice_date) as day, case when bool_and(i.payment_state in ('paid', 'in_payment')) then max((select max(r.max_date) from accounting_entry_lines l join accounting_reconciliations r on r.odoo_connection_id = l.odoo_connection_id and r.removed_at is null and (r.debit_move_line_odoo_id = l.odoo_id or r.credit_move_line_odoo_id = l.odoo_id)
                    where l.odoo_connection_id = i.odoo_connection_id and l.move_odoo_id = i.odoo_id and i.payment_state in ('paid', 'in_payment'))) end as paid_on
                from invoices i where i.odoo_connection_id = o.odoo_connection_id and i.company_id = o.company_id and i.invoice_origin = o.name and i.move_type = 'out_invoice' and i.state = 'posted' and i.removed_at is null
            ) billed on true
            cross join lateral {$steps}";
    }
}

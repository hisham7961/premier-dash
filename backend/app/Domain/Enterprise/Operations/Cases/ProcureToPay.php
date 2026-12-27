<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Process\Template;

/**
 * From asking a supplier in Odoo to paying the bill. A purchase that was cancelled has no day of it there and is left out.
 */
final class ProcureToPay extends FromRecords
{
    public function key(): string
    {
        return 'procure_to_pay';
    }

    public function template(): Template
    {
        return new Template($this->key(), ['asked', 'approved', 'received', 'billed', 'paid'], ['asked'], [['received', 'paid'], ['billed', 'paid']], loose: ['billed', 'paid'], optional: ['received']);
    }

    public function needs(): array
    {
        return [P::PURCHASES_VIEW, P::FINANCE_VIEW_PAYABLES];
    }

    public function datasets(): array
    {
        return ['odoo:purchases', 'odoo:ledger'];
    }

    protected function its(int $company, string $from, string $until): string
    {
        return 'select f.id from purchase_orders f where f.company_id in ('.self::books($company).") and f.date_order >= {$from} and f.date_order < {$until} and f.state in ('purchase', 'done') and f.removed_at is null";
    }

    protected function lines(int $company, string $from, string $until): string
    {
        $steps = self::values(['asked' => ['o.date_order'], 'approved' => ['o.date_approve'], 'received' => ['came.at'], 'billed' => [null, 'billed.day'], 'paid' => [null, 'billed.paid_on']]);

        return "select 'odoo:' || o.id as c, step.*, null::text[] as traits
            from ({$this->its($company, $from, $until)}) its join purchase_orders o on o.id = its.id
            left join lateral (select max(s.date_done) as at from shipments s where s.odoo_connection_id = o.odoo_connection_id and s.purchase_order_odoo_id = o.odoo_id and s.picking_type_code = 'incoming' and s.state = 'done' and s.removed_at is null) came on true
            left join lateral (
                select min(i.invoice_date) as day, case when bool_and(i.payment_state in ('paid', 'in_payment')) then max((select max(r.max_date) from accounting_entry_lines l join accounting_reconciliations r on r.odoo_connection_id = l.odoo_connection_id and r.removed_at is null and (r.debit_move_line_odoo_id = l.odoo_id or r.credit_move_line_odoo_id = l.odoo_id)
                    where l.odoo_connection_id = i.odoo_connection_id and l.move_odoo_id = i.odoo_id and i.payment_state in ('paid', 'in_payment'))) end as paid_on
                from invoices i where i.odoo_connection_id = o.odoo_connection_id and i.company_id = o.company_id and i.invoice_origin = o.name and i.move_type = 'in_invoice' and i.state = 'posted' and i.removed_at is null
            ) billed on true
            cross join lateral {$steps}";
    }
}

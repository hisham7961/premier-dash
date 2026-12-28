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
    use InTheBooks;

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

    protected function began(): string
    {
        return 'f.date_order';
    }

    protected function olderOnes(int $company, string $from): array
    {
        return self::olderInTheBooks($company, $from, 'purchase_order_odoo_id', 'incoming', 'in_invoice');
    }

    protected function tells(int $company): array
    {
        return ['asked' => true, 'approved' => true, 'received' => self::isMoving($company, 'incoming'), 'billed' => true, 'paid' => true];
    }

    protected function its(int $company): string
    {
        return 'select f.id from purchase_orders f where f.company_id in ('.self::books($company).") and f.state in ('purchase', 'done') and f.removed_at is null";
    }

    protected function lines(int $company, string $its): string
    {
        return "select 'odoo:' || o.id as c, step.*, null::text[] as traits, ".self::IS_GOING_ON.' as still_going
            from ('.$its.') its join purchase_orders o on o.id = its.id '.self::goodsAndBills('purchase_order_odoo_id', 'incoming', 'in_invoice').' cross join lateral '
            .self::values(['asked' => ['o.date_order'], 'approved' => ['o.date_approve'], 'received' => ['goods.at'], 'billed' => [null, 'billed.day'], 'paid' => [null, 'billed.paid_on']]);
    }
}

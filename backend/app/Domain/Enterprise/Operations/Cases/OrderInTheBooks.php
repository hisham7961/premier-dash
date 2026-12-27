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
    use InTheBooks;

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

    protected function began(): string
    {
        return 'f.date_order';
    }

    protected function olderOnes(int $company, string $from): array
    {
        return self::olderInTheBooks($company, $from, 'sale_order_odoo_id', 'outgoing', 'out_invoice');
    }

    protected function tells(int $company): array
    {
        return ['ordered' => true, 'shipped' => self::isMoving($company, 'outgoing'), 'invoiced' => true, 'paid' => true];
    }

    protected function its(int $company): string
    {
        return 'select f.id from sales_orders f where f.company_id in ('.self::books($company).") and f.state in ('sale', 'done') and f.removed_at is null
            and not exists (select 1 from fabric_entity_links l join fabric_entity_links shop on shop.fabric_entity_id = l.fabric_entity_id and shop.legal_entity_id = l.legal_entity_id and shop.origin like 'source:%' and shop.state = 'linked' and shop.valid_to is null
                where l.legal_entity_id = {$company} and l.kind = 'order' and l.origin = 'odoo:' || f.odoo_connection_id and l.key = f.odoo_id::text and l.state = 'linked' and l.valid_to is null)";
    }

    protected function lines(int $company, string $its): string
    {
        return "select 'odoo:' || o.id as c, step.*, null::text[] as traits, ".self::IS_GOING_ON.' as still_going
            from ('.$its.') its join sales_orders o on o.id = its.id '.self::goodsAndBills('sale_order_odoo_id', 'outgoing', 'out_invoice').' cross join lateral '
            .self::values(['ordered' => ['o.date_order'], 'shipped' => ['goods.at'], 'invoiced' => [null, 'billed.day'], 'paid' => [null, 'billed.paid_on']]);
    }
}

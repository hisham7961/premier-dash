<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Process\Template;

/**
 * From an order at a supplier to the goods, where a supplier, a store or a file tells of it. Only days are told.
 */
final class SupplierOrders extends FromRecords
{
    public function key(): string
    {
        return 'supplier_orders';
    }

    public function template(): Template
    {
        return new Template($this->key(), ['ordered', 'received'], ['ordered'], [['received']]);
    }

    public function needs(): array
    {
        return [P::ENTERPRISE_VIEW_SUPPLY];
    }

    public function datasets(): array
    {
        return ['supplies'];
    }

    protected function its(int $company, string $from, string $until): string
    {
        return "select f.id from fabric_supplies f where f.legal_entity_id = {$company} and f.ordered_on >= {$from} and f.ordered_on < {$until} and f.gone_at is null and f.state not in ('asked', 'cancelled')";
    }

    protected function lines(int $company, string $from, string $until): string
    {
        return "select o.connect_source_id || ':' || o.key as c, step.*, ".self::traits(['supplier' => 'o.supplier_key'])." as traits
            from ({$this->its($company, $from, $until)}) its join fabric_supplies o on o.id = its.id cross join lateral ".self::values(['ordered' => [null, 'o.ordered_on'], 'received' => [null, 'o.received_on']]);
    }
}

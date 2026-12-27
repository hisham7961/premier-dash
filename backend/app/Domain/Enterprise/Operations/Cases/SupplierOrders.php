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

    protected function began(): string
    {
        return 'f.ordered_on';
    }

    protected function olderOnes(int $company, string $from): array
    {
        return ['moved' => "f.received_on >= {$from}", 'open' => "f.received_on is null and f.state <> 'received' or f.state = 'partly_received'"];
    }

    protected function tells(int $company): array
    {
        return ['ordered' => true, 'received' => self::isTelling($company, 'fabric_supplies', "received_on is not null and state <> 'partly_received'", "state = 'received'")];
    }

    protected function its(int $company): string
    {
        return "select f.id from fabric_supplies f where f.legal_entity_id = {$company} and f.gone_at is null and f.state not in ('asked', 'cancelled')";
    }

    protected function lines(int $company, string $its): string
    {
        // A part of it is not the goods.
        return "select o.connect_source_id || ':' || o.key as c, step.*, ".self::traits(['supplier' => 'o.supplier_key'])." as traits
            from ({$its}) its join fabric_supplies o on o.id = its.id cross join lateral ".self::values(['ordered' => [null, 'o.ordered_on'], 'received' => [null, "case when o.state <> 'partly_received' then o.received_on end"]]);
    }
}

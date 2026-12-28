<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Process\Template;

/**
 * From a booked freight to goods in the store. Only days are told.
 */
final class ImportToStock extends FromRecords
{
    public function key(): string
    {
        return 'import_to_stock';
    }

    public function template(): Template
    {
        return new Template($this->key(), ['booked', 'left', 'arrived', 'cleared', 'received'], ['booked'], [['received']]);
    }

    public function needs(): array
    {
        return [P::ENTERPRISE_VIEW_SUPPLY];
    }

    public function datasets(): array
    {
        return ['freights'];
    }

    protected function began(): string
    {
        return 'f.booked_on';
    }

    protected function olderOnes(int $company, string $from): array
    {
        return ['moved' => "f.received_on >= {$from}", 'open' => "f.received_on is null and f.state <> 'received'"];
    }

    protected function tells(int $company): array
    {
        return [
            'booked' => true, 'left' => self::isTelling($company, 'fabric_freights', 'left_on is not null', 'arrived_on is not null or cleared_on is not null or received_on is not null'),
            'arrived' => self::isTelling($company, 'fabric_freights', 'arrived_on is not null', 'cleared_on is not null or received_on is not null'),
            'cleared' => self::isTelling($company, 'fabric_freights', 'cleared_on is not null', 'received_on is not null'),
            'received' => self::isTelling($company, 'fabric_freights', 'received_on is not null', "state = 'received'"),
        ];
    }

    protected function its(int $company): string
    {
        return "select f.id from fabric_freights f where f.legal_entity_id = {$company} and f.gone_at is null and f.state <> 'cancelled'";
    }

    protected function lines(int $company, string $its): string
    {
        $steps = self::values(['booked' => [null, 'o.booked_on'], 'left' => [null, 'o.left_on'], 'arrived' => [null, 'o.arrived_on'], 'cleared' => [null, 'o.cleared_on'], 'received' => [null, 'o.received_on']]);

        return "select o.connect_source_id || ':' || o.key as c, step.*, ".self::traits(['mode' => 'o.mode', 'carrier' => 'o.carrier', 'from' => 'o.origin'])." as traits from ({$its}) its join fabric_freights o on o.id = its.id cross join lateral {$steps}";
    }
}

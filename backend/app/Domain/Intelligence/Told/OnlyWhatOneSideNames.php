<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use Illuminate\Database\Query\Builder;

/**
 * The plain answer until orders are tied to one another: an order is the same sale as another only where that other one
 * names it as its number at a marketplace, and only where one order alone carries this number in the company. An equal
 * number by itself says nothing: two stores both have an order 1001.
 */
final readonly class OnlyWhatOneSideNames implements CountsASaleOnce
{
    public function leaveOutTheSame(Builder $query, string $order, array $sources): void
    {
        if (count($sources) < 2) {
            return;
        }

        $counted = implode(',', array_map(intval(...), $sources));

        $query->whereRaw(<<<SQL
            not exists (
                select 1 from fabric_orders as named_by
                where named_by.legal_entity_id = {$order}.legal_entity_id
                    and named_by.connect_source_id <> {$order}.connect_source_id
                    and named_by.connect_source_id in ({$counted})
                    and named_by.refs ->> 'marketplace' = {$order}.key
                    and named_by.gone_at is null
                    and named_by.is_test is not true
                    and (
                        select count(*) from fabric_orders as twin
                        where twin.legal_entity_id = {$order}.legal_entity_id
                            and twin.connect_source_id <> named_by.connect_source_id
                            and twin.key = {$order}.key
                            and twin.gone_at is null
                    ) = 1
            )
        SQL);
    }
}

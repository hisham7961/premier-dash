<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/**
 * The plain answer until orders are tied to one another: an order is the same sale as another only where that other one
 * names it as its number at a marketplace, and only where one order alone carries this number in the company. An equal
 * number by itself says nothing: two stores both have an order 1001.
 *
 * The one that names stays. Where both name each other it is that of the source that was there first, and where one of
 * them was cancelled or failed it is the other.
 */
final readonly class OnlyWhatOneSideNames implements CountsASaleOnce
{
    public function before(string $order, string $twin, Heard $heard): array
    {
        if (! $heard->hasTwoOfACompany()) {
            return [];
        }

        $elsewhere = "from fabric_orders as {$twin} where {$twin}.legal_entity_id = {$order}.legal_entity_id and {$twin}.connect_source_id <> {$order}.connect_source_id and ".$heard->isAnOrder($twin);
        [$its, $theirs] = [self::unsold($order), self::unsold($twin)];

        return [
            "{$elsewhere} and ".self::names($twin, $order)." and {$theirs} <= {$its}
                and not coalesce(".self::names($order, $twin)." and ({$theirs}, {$twin}.connect_source_id) > ({$its}, {$order}.connect_source_id), false)",
            "{$elsewhere} and ".self::names($order, $twin)." and {$theirs} < {$its}",
        ];
    }

    /** SQL: nought for an order that was sold, and more the less there is of it. */
    public static function unsold(string $order): string
    {
        return "(case {$order}.state when 'failed' then 2 when 'cancelled' then 1 else 0 end)";
    }

    /** One source with this number is one, also where it was given back and is there again. */
    private static function names(string $one, string $other): string
    {
        return "({$one}.refs ->> 'marketplace' = {$other}.key and (
            select count(distinct (its.connect_account_id, its.key)) from connect_sources as its
            inner join fabric_orders as same_number on same_number.connect_source_id = its.id and same_number.key = {$other}.key and same_number.gone_at is null
            where its.legal_entity_id = {$other}.legal_entity_id and its.id <> {$one}.connect_source_id
        ) = 1)";
    }
}

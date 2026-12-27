<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

/**
 * A parcel that a shop and a carrier both tell of is one. They are the same where both hang on the same order, by the same
 * carrier as far as each names one, and are the first, the second and so on of it at their source. An equal key says
 * nothing: it is only unique at its own source.
 */
final class OneParcel
{
    /** SQL that leaves out the parcel `$of` where another source tells the same one better: the one that tells its steps, else its tries, else its end. */
    public static function once(int $company, string $of): string
    {
        $tie = "legal_entity_id = {$company} and %1\$s.from_kind = 'order' and %1\$s.to_kind = 'parcel' and %1\$s.state = 'tied' and %1\$s.valid_to is null";
        $is = static fn (string $one): string => sprintf($tie, $one);
        $better = static fn (string $one): string => "(exists (select 1 from fabric_parcel_events e where e.parent_id = {$one}.id), {$one}.tries is not null, {$one}.delivered_at is not null, -{$one}.connect_source_id)";
        // How many of its order, its source and its carrier stand before it.
        $place = static fn (string $one): string => "(select count(*) from fabric_ties b join fabric_parcels p on p.connect_source_id = b.to_source_id and p.key = b.to_key and p.legal_entity_id = {$company} and p.gone_at is null and p.direction = 'out' and p.state <> 'cancelled'
                where b.{$is('b')} and b.from_origin = mine.from_origin and b.from_key = mine.from_key and b.to_source_id = {$one}.connect_source_id and coalesce(lower(p.carrier), '') = coalesce(lower({$one}.carrier), '') and (p.made_at, p.key) < ({$one}.made_at, {$one}.key))";

        return " and not exists (select 1 from fabric_ties mine
            join fabric_ties its on its.{$is('its')} and its.from_origin = mine.from_origin and its.from_key = mine.from_key and its.to_source_id <> mine.to_source_id
            join fabric_parcels same on same.connect_source_id = its.to_source_id and same.key = its.to_key and same.legal_entity_id = {$company} and same.gone_at is null and same.direction = 'out' and same.state <> 'cancelled'
            where mine.{$is('mine')} and mine.to_origin = 'source:' || {$of}.connect_source_id and mine.to_key = {$of}.key
                and (same.carrier is null or {$of}.carrier is null or lower(same.carrier) = lower({$of}.carrier)) and {$better('same')} > {$better($of)} and {$place('same')} = {$place($of)})";
    }

    /** How many of the parcels `$its` may be told a second time by another source, where nothing ties the two that would decide it. */
    public static function maybeTwice(int $company, string $its): string
    {
        $order = static fn (string $one): string => "coalesce({$one}.order_number, {$one}.order_key)";

        return "select count(*) from ({$its}) its join fabric_parcels f on f.id = its.id where exists (select 1 from fabric_parcels twin where twin.legal_entity_id = {$company} and twin.key = f.key and twin.connect_source_id < f.connect_source_id and twin.direction = 'out' and twin.gone_at is null
            and ({$order('twin')} is null or {$order('f')} is null))";
    }
}

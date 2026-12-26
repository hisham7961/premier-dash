<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Intelligence\Told\CountsASaleOnce;
use App\Domain\Intelligence\Told\OnlyWhatOneSideNames;
use Illuminate\Database\Query\Builder;

/**
 * Orders of two sources that were found to be one, by a rule or a person, are one sale. The one that is named as the
 * number of the other steps back, as a marketplace does behind the shop that carries its orders; otherwise the source
 * that was there first is counted. So there is always exactly one that stays.
 *
 * Whatever is only asked about, and not decided, stays two.
 */
final readonly class OneSaleIsLinked implements CountsASaleOnce
{
    public function __construct(private OnlyWhatOneSideNames $named) {}

    public function leaveOutTheSame(Builder $query, string $order, array $sources): void
    {
        if (count($sources) < 2) {
            return;
        }

        $this->named->leaveOutTheSame($query, $order, $sources);
        $counted = implode(',', array_map(intval(...), $sources));
        $isNamed = static fn (string $one): string => <<<SQL
            (exists (select 1 from fabric_orders as naming where naming.legal_entity_id = {$one}.legal_entity_id and naming.connect_source_id <> {$one}.connect_source_id
                and naming.connect_source_id in ({$counted}) and naming.refs ->> 'marketplace' = {$one}.key and naming.gone_at is null))
        SQL;

        $query->whereRaw(<<<SQL
            not exists (
                select 1 from fabric_entity_links as this_sale
                join fabric_entity_links as same_sale on same_sale.fabric_entity_id = this_sale.fabric_entity_id and same_sale.legal_entity_id = this_sale.legal_entity_id
                    and same_sale.kind = 'order' and same_sale.state = 'linked' and same_sale.valid_to is null
                join fabric_orders as twin on twin.legal_entity_id = same_sale.legal_entity_id and twin.connect_source_id = same_sale.connect_source_id and twin.key = same_sale.key
                where this_sale.legal_entity_id = {$order}.legal_entity_id and this_sale.kind = 'order' and this_sale.origin = 'source:' || {$order}.connect_source_id
                    and this_sale.key = {$order}.key and this_sale.state = 'linked' and this_sale.valid_to is null
                    and twin.connect_source_id <> {$order}.connect_source_id and twin.connect_source_id in ({$counted})
                    and twin.gone_at is null and twin.is_test is not true
                    and ({$isNamed('twin')}, twin.connect_source_id) < ({$isNamed($order)}, {$order}.connect_source_id)
            )
        SQL);
    }
}

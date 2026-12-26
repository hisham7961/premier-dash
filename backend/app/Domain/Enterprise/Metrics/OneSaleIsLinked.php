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
        $isNamed = static fn (string $one): string => str_replace('the_one', $one, <<<'SQL'
            (exists (select 1 from fabric_orders as naming where naming.legal_entity_id = the_one.legal_entity_id and naming.connect_source_id <> the_one.connect_source_id
                and naming.connect_source_id in (the_counted) and naming.refs ->> 'marketplace' = the_one.key and naming.gone_at is null))
        SQL);
        $isTwice = <<<'SQL'
            not exists (
                select 1 from fabric_entity_links as this_sale
                join fabric_entity_links as same_sale on same_sale.fabric_entity_id = this_sale.fabric_entity_id and same_sale.legal_entity_id = this_sale.legal_entity_id
                    and same_sale.kind = 'order' and same_sale.state = 'linked' and same_sale.valid_to is null
                join fabric_orders as twin on twin.legal_entity_id = same_sale.legal_entity_id and twin.connect_source_id = same_sale.connect_source_id and twin.key = same_sale.key
                where this_sale.legal_entity_id = the_order.legal_entity_id and this_sale.kind = 'order' and this_sale.origin = 'source:' || the_order.connect_source_id
                    and this_sale.key = the_order.key and this_sale.state = 'linked' and this_sale.valid_to is null
                    and twin.connect_source_id <> the_order.connect_source_id and twin.connect_source_id in (the_counted)
                    and twin.gone_at is null and twin.is_test is not true
                    and (twin_is_named, twin.connect_source_id) < (order_is_named, the_order.connect_source_id)
            )
        SQL;

        $query->whereRaw(strtr($isTwice, [
            'twin_is_named' => strtr($isNamed('twin'), ['the_counted' => self::numbers($sources)]), 'order_is_named' => strtr($isNamed($order), ['the_counted' => self::numbers($sources)]),
            'the_counted' => self::numbers($sources), 'the_order' => $order,
        ]));
    }

    /** @param  list<int>  $sources */
    private static function numbers(array $sources): string
    {
        return implode(',', array_map(intval(...), $sources));
    }
}

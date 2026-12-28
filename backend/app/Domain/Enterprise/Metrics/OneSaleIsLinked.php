<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Intelligence\Told\CountsASaleOnce;
use App\Domain\Intelligence\Told\Heard;
use App\Domain\Intelligence\Told\OnlyWhatOneSideNames;

/**
 * Orders of two sources that were found to be one, by a rule or a person, are one sale. The one that is named as the
 * number of the other steps back, as a marketplace does behind the shop that carries its orders; otherwise the source
 * that was there first is counted, and before all of that one that was sold before one that was cancelled or failed. So there
 * is always exactly one that stays.
 *
 * Whatever is only asked about, and not decided, stays two.
 */
final readonly class OneSaleIsLinked implements CountsASaleOnce
{
    public function __construct(private OnlyWhatOneSideNames $named) {}

    public function before(string $order, string $twin, Heard $heard): array
    {
        if (! $heard->hasTwoOfACompany()) {
            return [];
        }

        $named = $this->named->before($order, $twin, $heard);
        // One that is named and so steps back itself stands before nobody that was sold as much as it was.
        $isNamed = '(exists (select 1 '.implode(') or exists (select 1 ', $this->named->before($twin, 'naming', $heard)).'))';
        [$its, $theirs] = [OnlyWhatOneSideNames::unsold($order), OnlyWhatOneSideNames::unsold($twin)];

        return [...$named, <<<SQL
            from fabric_entity_links as this_sale
            join fabric_entity_links as same_sale on same_sale.fabric_entity_id = this_sale.fabric_entity_id and same_sale.legal_entity_id = this_sale.legal_entity_id
                and same_sale.kind = 'order' and same_sale.state = 'linked' and same_sale.valid_to is null
            join fabric_orders as {$twin} on {$twin}.legal_entity_id = same_sale.legal_entity_id and {$twin}.connect_source_id = same_sale.connect_source_id and {$twin}.key = same_sale.key
            where this_sale.legal_entity_id = {$order}.legal_entity_id and this_sale.kind = 'order' and this_sale.origin = 'source:' || {$order}.connect_source_id
                and this_sale.key = {$order}.key and this_sale.state = 'linked' and this_sale.valid_to is null
                and {$twin}.connect_source_id <> {$order}.connect_source_id and {$heard->isAnOrder($twin)}
                and ({$theirs}, {$isNamed}, {$twin}.connect_source_id) < ({$its}, false, {$order}.connect_source_id)
            SQL];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Process\Template;

/**
 * A parcel from its making to the door. A try that failed is work that has to be done again. Where a shop and a carrier
 * both tell of one parcel it is one case, and the carrier knows how it stands, see {@see OneParcel}.
 */
final class Fulfilment extends FromRecords
{
    public function key(): string
    {
        return 'fulfilment';
    }

    public function template(): Template
    {
        return new Template($this->key(), ['made', 'picked_up', 'failed_try', 'delivered', 'returned', 'lost', 'cancelled'], ['made'], [['delivered']], ['returned', 'lost', 'cancelled'], optional: ['picked_up'], fails: ['failed_try']);
    }

    public function needs(): array
    {
        return [P::ENTERPRISE_VIEW_SUPPLY];
    }

    public function datasets(): array
    {
        return ['parcels'];
    }

    protected function began(): string
    {
        return 'f.on_day';
    }

    protected function olderOnes(int $company, string $from): array
    {
        return ['moved' => "f.delivered_at >= {$from} or f.closed_at >= {$from}", 'open' => "f.delivered_at is null and f.closed_at is null and f.state not in ('delivered', 'returned', 'lost', 'cancelled')"];
    }

    protected function tells(int $company): array
    {
        return [
            'made' => true, 'picked_up' => self::isTelling($company, 'fabric_parcels', 'picked_at is not null', "delivered_at is not null or state in ('picked_up', 'in_transit', 'out_for_delivery', 'delivered')"),
            'delivered' => self::isTelling($company, 'fabric_parcels', 'delivered_at is not null', "state = 'delivered'"),
        ];
    }

    protected function besides(int $company, string $its): array
    {
        return ['may_be_one' => OneParcel::maybeTwice($company, $its)];
    }

    protected function its(int $company): string
    {
        return "select f.id from fabric_parcels f where f.legal_entity_id = {$company} and f.gone_at is null and f.direction = 'out'".OneParcel::once($company, 'f');
    }

    protected function lines(int $company, string $its): string
    {
        $steps = self::values([
            'made' => ['o.made_at', null, 'o.price', 'o.currency'], 'picked_up' => ['o.picked_at'], 'delivered' => ['o.delivered_at'],
            'returned' => ["case when o.state = 'returned' then o.closed_at end"], 'lost' => ["case when o.state = 'lost' then o.closed_at end"], 'cancelled' => ["case when o.state = 'cancelled' then o.closed_at end"],
        ]);
        $traits = self::traits(['carrier' => 'o.carrier', 'service' => 'o.service', 'country' => 'o.country', 'zone' => 'o.zone']);
        $its = "({$its}) its join fabric_parcels o on o.id = its.id";
        // A source that never tells of tries says nothing by its silence. A reason beside a parcel is no try: it can be the customs.
        $tells = "o.connect_source_id in (select s.id from connect_sources s where s.legal_entity_id = {$company} and exists (select 1 from fabric_parcels p where p.connect_source_id = s.id and (p.tries is not null or exists (select 1 from fabric_parcel_events e where e.parent_id = p.id))))";
        $failed = 'null::date, null::numeric, null::text, null::text[], true';

        return "select o.connect_source_id || ':' || o.key as c, step.*, {$traits} as traits, {$tells} as shows_again from {$its} cross join lateral {$steps}
            union all select o.connect_source_id || ':' || o.key, 'failed_try', e.at, {$failed} from {$its} join fabric_parcel_events e on e.parent_id = o.id and e.state = 'failed'
            union all select o.connect_source_id || ':' || o.key, 'failed_try', case when o.first_try_at is distinct from o.delivered_at then o.first_try_at end, {$failed} from {$its}
                where (o.tries > 1 or o.state = 'failed') and not exists (select 1 from fabric_parcel_events e where e.parent_id = o.id and e.state = 'failed')";
    }
}

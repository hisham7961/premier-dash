<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Process\Template;

/**
 * A parcel from its making to the door. A try that failed is work that has to be done again. Where a shop and a carrier
 * both tell of one parcel it is one case, and the carrier knows how it stands.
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

    protected function its(int $company, string $from, string $until): string
    {
        // Of two sources with one number of a parcel the one that tells its steps stands, and else the first.
        return "select f.id from fabric_parcels f where f.legal_entity_id = {$company} and f.on_day >= {$from} and f.on_day < {$until} and f.gone_at is null and f.direction = 'out'
            and not exists (select 1 from fabric_parcels twin where twin.legal_entity_id = f.legal_entity_id and twin.key = f.key and twin.direction = 'out' and twin.gone_at is null and twin.connect_source_id <> f.connect_source_id
                and (exists (select 1 from fabric_parcel_events e where e.parent_id = twin.id), f.connect_source_id) > (exists (select 1 from fabric_parcel_events e where e.parent_id = f.id), twin.connect_source_id))";
    }

    protected function lines(int $company, string $from, string $until): string
    {
        $steps = self::values([
            'made' => ['o.made_at', null, 'o.price', 'o.currency'], 'picked_up' => ['o.picked_at'], 'delivered' => ['o.delivered_at'],
            'returned' => ["case when o.state = 'returned' then o.closed_at end"], 'lost' => ["case when o.state = 'lost' then o.closed_at end"], 'cancelled' => ["case when o.state = 'cancelled' then o.closed_at end"],
        ]);
        $traits = self::traits(['carrier' => 'o.carrier', 'service' => 'o.service', 'country' => 'o.country', 'zone' => 'o.zone']);
        $its = "({$this->its($company, $from, $until)}) its join fabric_parcels o on o.id = its.id";

        return "select o.connect_source_id || ':' || o.key as c, step.*, {$traits} as traits from {$its} cross join lateral {$steps}
            union all select o.connect_source_id || ':' || o.key, 'failed_try', e.at, null::date, null::numeric, null::text, null::text[] from {$its} join fabric_parcel_events e on e.parent_id = o.id and e.state = 'failed'";
    }
}

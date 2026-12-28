<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;

/** Somebody else is believed, something contradicts or was decided, or a source tells its data differently: figures are lowered or raised, so an answer is worked out anew. */
final class TrustMoved implements SaysWhatMoved
{
    public function mark(array $companies, array $datasets): array
    {
        $mark = static fn (string $table, string $when): string => "(select concat(count(*), ':', extract(epoch from max({$when}))) from {$table} t where t.legal_entity_id = c.id)";

        return [['select string_agg(concat('.implode(", '/', ", [$mark('fabric_authorities', 'updated_at'), $mark('fabric_trust_targets', 'updated_at'), $mark('fabric_conflicts', 'updated_at'), $mark('fabric_drifts', 'updated_at')])."), ' ' order by c.id) from unnest(?::bigint[]) c (id)", ['{'.implode(',', $companies).'}']]];
    }
}

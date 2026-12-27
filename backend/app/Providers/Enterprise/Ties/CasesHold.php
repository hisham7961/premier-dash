<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Ties;

use App\Domain\Fabric\Contracts\HoldsFacts;
use Illuminate\Support\Facades\DB;

/** What a person tied or let stand, and what a case that is not closed is about, stays as long as that does. */
final readonly class CasesHold implements HoldsFacts
{
    private const KINDS = ['orders' => 'order', 'bills' => 'invoice', 'charges' => 'charge', 'refunds' => 'refund', 'disputes' => 'dispute', 'payouts' => 'payout', 'movements' => 'movement', 'parcels' => 'parcel', 'returns' => 'return', 'supplies' => 'supply', 'freights' => 'freight'];

    public function why(): string
    {
        return 'reconciled';
    }

    public function among(int $company, string $dataset, array $facts): array
    {
        $kind = self::KINDS[$dataset] ?? null;

        if ($kind === null || $facts === []) {
            return [];
        }

        return array_map(static fn (object $one): int => (int) $one->id, DB::select(<<<'SQL'
            select f.id from jsonb_to_recordset(:facts::jsonb) f (id bigint, source bigint, key text, day date) where
                exists (select 1 from fabric_ties t where t.legal_entity_id = :c and t.valid_to is null and t.decided_by is not null and t.from_kind = :kind and t.from_origin = 'source:' || f.source and t.from_key = f.key)
                or exists (select 1 from fabric_ties t where t.legal_entity_id = :c and t.valid_to is null and t.decided_by is not null and t.to_kind = :kind and t.to_origin = 'source:' || f.source and t.to_key = f.key)
                or exists (select 1 from fabric_cases x where x.legal_entity_id = :c and x.state <> 'settled' and x.about_kind = :kind and x.about_origin = 'source:' || f.source and x.about_key in (f.key, 'day:' || f.day))
            SQL, ['facts' => json_encode($facts, JSON_THROW_ON_ERROR), 'c' => $company, 'kind' => $kind]));
    }
}

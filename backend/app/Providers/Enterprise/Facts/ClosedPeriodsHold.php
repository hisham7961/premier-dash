<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Facts;

use App\Domain\Fabric\Contracts\HoldsFacts;
use App\Domain\Legal\Closing\ClosingLifecycle;
use Illuminate\Support\Facades\DB;

/** A period that was closed and approved can be asked about again, so what was told of its days stays. */
final readonly class ClosedPeriodsHold implements HoldsFacts
{
    public function why(): string
    {
        return 'closed_period';
    }

    public function among(int $company, string $dataset, array $facts): array
    {
        $periods = DB::select(<<<'SQL'
            select p.period_start::text as from_day, p.period_end::text as to_day from legal_closing_periods p
            where p.status = ? and (p.legal_entity_id = ? or p.company_id in (select c.company_id from legal_entity_companies c where c.legal_entity_id = ? and c.link_state = 'verified'))
            SQL, [ClosingLifecycle::APPROVED, $company, $company]);

        return array_values(array_map(
            static fn (array $fact): int => $fact['id'],
            array_filter($facts, static fn (array $fact): bool => array_any($periods, static fn (object $period): bool => $fact['day'] >= $period->from_day && $fact['day'] <= $period->to_day)),
        ));
    }
}

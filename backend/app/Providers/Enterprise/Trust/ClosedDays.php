<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Trust;

use App\Domain\Fabric\Contracts\SaysWhatIsClosed;
use App\Domain\Legal\Closing\ClosingLifecycle;
use Illuminate\Support\Facades\DB;

/** The closed and approved periods of a company, as the law keeps them. */
final class ClosedDays implements SaysWhatIsClosed
{
    public function among(int $company, string $from, ?string $to): array
    {
        return array_map(static fn (object $one): array => ['from' => (string) $one->from_day, 'to' => (string) $one->to_day], DB::select(<<<'SQL'
            select p.period_start::text as from_day, p.period_end::text as to_day from legal_closing_periods p
            where p.status = ? and (p.legal_entity_id = ? or p.company_id in (select c.company_id from legal_entity_companies c where c.legal_entity_id = ? and c.link_state = 'verified'))
                and p.period_end >= ?::date and (?::date is null or p.period_start <= ?::date)
            order by p.period_start, p.id
            SQL, [ClosingLifecycle::APPROVED, $company, $company, $from, $to, $to]));
    }
}

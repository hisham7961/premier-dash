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
        return array_map(static fn (object $one): array => ['from' => (string) $one->from_day, 'to' => (string) $one->to_day, 'at' => (string) $one->closed_at], DB::select(<<<'SQL'
            select p.period_start::text as from_day, p.period_end::text as to_day,
                to_char(coalesce((select max(v.approved_at) from legal_closing_versions v where v.closing_period_id = p.id and v.ended_at is null), p.updated_at, p.opened_at) at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS.US') as closed_at
            from legal_closing_periods p
            where p.status = ? and (p.legal_entity_id = ? or p.company_id in (select c.company_id from legal_entity_companies c where c.legal_entity_id = ? and c.link_state = 'verified'))
                and p.period_end >= ?::date and (?::date is null or p.period_start <= ?::date)
            order by p.period_start, p.id
            SQL, [ClosingLifecycle::APPROVED, $company, $company, $from, $to, $to]));
    }
}

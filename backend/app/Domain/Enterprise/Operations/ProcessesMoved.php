<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;

/**
 * What the pages of processes rest on beside the facts: a log that was read to its end, a request that was answered, a month
 * that was closed, something the guardians found.
 */
final readonly class ProcessesMoved implements SaysWhatMoved
{
    /** Only the pages of processes rest on a log and on something else. The cases of one process never do, so an answer is not old by being kept. */
    public function mark(array $companies, array $datasets): array
    {
        if (count($datasets) < 2 || $datasets[0] !== 'case_events') {
            return [];
        }

        $ours = '{'.implode(',', $companies).'}';
        $books = '{'.implode(',', array_merge(...array_map(CompanyAuthority::companiesBehind(...), $companies))).'}';

        return [
            ["select concat(count(*), ':', max(told_at)) from enterprise_process_looks where legal_entity_id = any(?::bigint[])", [$ours]],
            ["select concat(count(*), ':', max(updated_at)) from approvals where legal_entity_id = any(?::bigint[]) or company_id = any(?::bigint[])", [$ours, $books]],
            ["select concat(count(*), ':', max(updated_at)) from legal_closing_periods where legal_entity_id = any(?::bigint[]) or company_id = any(?::bigint[])", [$ours, $books]],
            ["select concat(count(*), ':', max(last_changed_at)) from strategy_incidents where legal_entity_id = any(?::bigint[]) and closed_at is null", [$ours]],
        ];
    }
}

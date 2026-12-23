<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation;

use App\Domain\Access\MissingPermission;
use App\Models\ReconciliationRun;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * V3 §31's exportable discrepancy report, as CSV.
 *
 * > *"Allow exporting a discrepancy report."*
 *
 * One row per comparison: the measure, the company, the currency, the period, what Odoo reported,
 * what the mirror reported, the difference, the tolerance and the status. Every figure is written
 * as the decimal string it is stored as — no rounding on the way out, because an export of a
 * reconciliation is the artefact somebody takes to an accountant, and a figure rounded for
 * readability is a figure that will not tie out when they add the column up.
 *
 * The export is scoped by the caller, not here: it receives the company ids the reader is entitled
 * to and will not write a row outside them, so an export cannot become the way round the company
 * boundary (§27 lists export files among the routes that must not leak).
 */
final class DiscrepancyReport
{
    public const COLUMNS = [
        'measure', 'measure_label', 'connection', 'company', 'currency', 'period_start',
        'period_end', 'status', 'odoo_value', 'mirror_value', 'difference', 'tolerance',
        'odoo_records', 'mirror_records', 'note',
    ];

    /**
     * @param  list<int>  $companyIds
     * @param  (Closure(string, int): ?string)|null  $lacks  the permission a reader lacks for the amounts of a
     *                                                       measure in a company, {@see FinancialMeasure::lacks()}:
     *                                                       the row says so in place of the amounts
     * @return iterable<list<string>> the header row, then one row per comparison
     */
    public static function rows(ReconciliationRun $run, array $companyIds, ?Closure $lacks = null): iterable
    {
        yield self::COLUMNS;

        if ($companyIds === []) {
            return;
        }

        $measures = FinancialMeasure::all();

        $rows = DB::table('reconciliation_checks as r')
            ->leftJoin('companies as c', 'c.id', '=', 'r.company_id')
            ->leftJoin('odoo_connections as o', 'o.id', '=', 'r.odoo_connection_id')
            ->where('r.batch_id', $run->batch_id)
            ->whereIn('r.company_id', $companyIds)
            ->orderBy('r.measure')
            ->orderBy('r.company_id')
            ->orderBy('r.period_start')
            ->orderBy('r.currency_code')
            ->select([
                'r.measure', 'r.company_id', 'r.currency_code', 'r.period_start', 'r.period_end', 'r.status',
                'r.source_value', 'r.local_value', 'r.difference', 'r.tolerance',
                'r.source_records', 'r.local_records', 'r.note',
                'c.name as company_name', 'o.name as connection_name',
            ])
            ->cursor();

        foreach ($rows as $row) {
            $needs = $lacks === null ? null : $lacks((string) $row->measure, (int) $row->company_id);
            $withheld = $needs === null ? null : MissingPermission::leftOut($needs, 'amounts_left_out')[0];
            $amount = static fn (mixed $value): string => $withheld !== null || $value === null ? '' : (string) $value;

            yield [
                (string) $row->measure,
                (string) ($measures[$row->measure]['label'] ?? $row->measure),
                (string) ($row->connection_name ?? ''),
                (string) ($row->company_name ?? ''),
                (string) ($row->currency_code ?? ''),
                (string) $row->period_start,
                (string) $row->period_end,
                (string) $row->status,
                $amount($row->source_value),
                $amount($row->local_value),
                $amount($row->difference),
                $row->tolerance === null ? '' : (string) $row->tolerance,
                $row->source_records === null ? '' : (string) $row->source_records,
                $row->local_records === null ? '' : (string) $row->local_records,
                $withheld ?? (string) ($row->note ?? ''),
            ];
        }
    }

    /** The whole report as one CSV string, for a response small enough to hold in memory. */
    public static function csv(ReconciliationRun $run, array $companyIds): string
    {
        $handle = fopen('php://temp', 'r+');

        foreach (self::rows($run, $companyIds) as $row) {
            fputcsv($handle, $row, escape: '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}

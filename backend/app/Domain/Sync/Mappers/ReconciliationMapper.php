<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

/**
 * account.partial.reconcile.
 *
 * max_date is the field that makes historical ageing correct: it says WHEN a settlement
 * took effect, so "what was outstanding on 31 March" reflects that date rather than today.
 *
 * It is `optional` in the registry, because an instance that does not serve it must not stop
 * the step. What that must NEVER mean is `now()`: an absent settlement date silently dated
 * today makes every historical receivables figure and every ageing report overstate what was
 * outstanding, by the whole of every settlement, with nothing anywhere saying the date was
 * assumed. The two ledger lines the reconciliation joins carry dates of their own, so the
 * later of those is used instead, and a reconciliation whose lines have not been mirrored yet
 * is declined — the next pass writes it once they have, which is what every other mapper does
 * with a parent that has not landed.
 */
final class ReconciliationMapper extends BaseMapper
{
    public function model(): string
    {
        return 'account.partial.reconcile';
    }

    public function table(): string
    {
        return 'accounting_reconciliations';
    }

    /** @var array<int, string> ledger-line odoo id => its date */
    private array $lineDates = [];

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));

        $lineIds = array_values(array_unique([
            ...$this->idsOf($records, 'debit_move_id'),
            ...$this->idsOf($records, 'credit_move_id'),
        ]));

        if ($lineIds === []) {
            return;
        }

        foreach (array_chunk($lineIds, 1000) as $chunk) {
            $rows = DB::table('accounting_entry_lines')
                ->where('odoo_connection_id', $resolver->connectionId())
                ->whereIn('odoo_id', $chunk)
                ->whereNotNull('date')
                ->pluck('date', 'odoo_id');

            foreach ($rows as $odooId => $date) {
                $this->lineDates[(int) $odooId] = (string) $date;
            }
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $debit = OdooValue::id($record['debit_move_id'] ?? null);
        $credit = OdooValue::id($record['credit_move_id'] ?? null);

        if ($companyId === null || $debit === null || $credit === null) {
            return null;
        }

        $maxDate = OdooValue::date($record['max_date'] ?? null) ?? $this->dateFromLines($debit, $credit);

        if ($maxDate === null) {
            // Odoo gave no settlement date and neither of its two lines is mirrored yet.
            // Declined rather than dated today: it is reported in records_skipped and the next
            // pass writes it once the ledger has landed.
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'debit_move_line_odoo_id' => $debit,
            'credit_move_line_odoo_id' => $credit,
            'amount' => OdooValue::decimal($record['amount'] ?? null),
            'debit_amount_currency' => OdooValue::nullableDecimal($record['debit_amount_currency'] ?? null),
            'credit_amount_currency' => OdooValue::nullableDecimal($record['credit_amount_currency'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['credit_currency_id'] ?? null),
            'max_date' => $maxDate,
            'full_reconcile_odoo_id' => OdooValue::id($record['full_reconcile_id'] ?? null),
        ];
    }

    /**
     * The later of the two reconciled lines' dates, which is what Odoo's own stored computed
     * `max_date` is: `max(debit_move_id.date, credit_move_id.date)`.
     */
    private function dateFromLines(int $debit, int $credit): ?string
    {
        $dates = array_values(array_filter([
            $this->lineDates[$debit] ?? null,
            $this->lineDates[$credit] ?? null,
        ]));

        if ($dates === []) {
            return null;
        }

        return substr((string) max($dates), 0, 10);
    }
}

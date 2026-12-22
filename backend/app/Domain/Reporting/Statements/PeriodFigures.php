<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use Illuminate\Support\Facades\DB;

/**
 * Every total a closing check reads over one company and one span, as text.
 *
 * This is what a signature is taken against. The outcome of a check is not enough: seven clean
 * checks stay seven clean checks when another balanced invoice is posted into the month, and the
 * month is no longer the one somebody signed. So the figures themselves are here, account by
 * account, with what each account carried in from before the span.
 *
 * Only figures that belong to the span. What a customer has paid since, what today's date is and
 * which currency somebody reads in all change on their own, and none of them changes November.
 *
 * Text and whole numbers throughout, so the same books always produce the same bytes.
 */
final class PeriodFigures
{
    public function __construct(private readonly LedgerBalances $ledger) {}

    /**
     * @return array{
     *     company_id: int, from: string, to: string,
     *     accounts: list<array<string, mixed>>,
     *     documents: list<array<string, mixed>>,
     *     taxes: list<array<string, mixed>>
     * }
     */
    public function of(int $companyId, string $from, string $to): array
    {
        $accounts = [];

        foreach ($this->ledger->accounts($companyId, $from, $to) as $account) {
            if ($account->isEmpty()) {
                continue;
            }

            $accounts[] = [
                'account' => $account->accountOdooId,
                'code' => $account->code,
                'type' => $account->type,
                'currency' => $account->currency,
                'opening' => (string) $account->opening,
                'debit' => (string) $account->debit,
                'credit' => (string) $account->credit,
                'closing' => (string) $account->closing,
                'lines' => $account->lines,
            ];
        }

        return [
            'company_id' => $companyId,
            'from' => $from,
            'to' => $to,
            'accounts' => $accounts,
            'documents' => $this->documents($companyId, $from, $to),
            'taxes' => $this->taxes($companyId, $from, $to),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function documents(int $companyId, string $from, string $to): array
    {
        return DB::table('invoices')
            ->where('company_id', $companyId)
            ->where('state', 'posted')
            ->whereNull('removed_at')
            ->whereBetween('invoice_date', [$from, $to])
            ->groupBy('move_type', 'currency_code')
            ->orderBy('move_type')
            ->orderBy('currency_code')
            ->selectRaw('move_type, currency_code, count(*) as documents')
            ->selectRaw('sum(amount_untaxed) as untaxed, sum(amount_tax) as tax, sum(amount_total) as total')
            ->get()
            ->map(static fn (object $row): array => [
                'type' => (string) $row->move_type,
                'currency' => (string) $row->currency_code,
                'documents' => (int) $row->documents,
                'untaxed' => (string) $row->untaxed,
                'tax' => (string) $row->tax,
                'total' => (string) $row->total,
            ])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function taxes(int $companyId, string $from, string $to): array
    {
        return DB::table('invoice_taxes')
            ->where('company_id', $companyId)
            ->where('move_state', 'posted')
            ->whereNull('removed_at')
            ->whereBetween('invoice_date', [$from, $to])
            ->groupBy('tax_odoo_id', 'move_type', 'company_currency_code')
            ->orderByRaw('tax_odoo_id nulls last')
            ->orderBy('move_type')
            ->orderBy('company_currency_code')
            ->selectRaw('tax_odoo_id, move_type, company_currency_code, count(*) as lines')
            ->selectRaw('sum(base_amount_company * sign) as base, sum(tax_amount_company * sign) as tax')
            ->get()
            ->map(static fn (object $row): array => [
                'tax' => $row->tax_odoo_id === null ? null : (int) $row->tax_odoo_id,
                'type' => (string) $row->move_type,
                'currency' => (string) $row->company_currency_code,
                'lines' => (int) $row->lines,
                'base' => (string) $row->base,
                'amount' => (string) $row->tax,
            ])
            ->values()
            ->all();
    }
}

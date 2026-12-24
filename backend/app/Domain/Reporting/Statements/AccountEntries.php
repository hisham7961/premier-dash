<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Models\AccountingEntryLine;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The posted lines behind one balance: one account of one company, over the days the balance is of.
 *
 * Read by the same conditions as the balance itself, so the lines come to what is stated. Whoever asks
 * has already established that the reader may see that company's ledger.
 */
final class AccountEntries
{
    /**
     * @param  string|null  $code  as the balance has it: one account may have had two in its time
     * @param  string|null  $type  likewise
     * @param  string|null  $from  the first day, or null for everything up to `$to`
     * @return array{rows: list<array<string, mixed>>, total: int, net: string}
     */
    public function of(int $companyId, int $accountOdooId, ?string $code, ?string $type, ?string $from, string $to, int $page, int $perPage): array
    {
        $lines = static fn (): Builder => DB::table('accounting_entry_lines as l')
            ->where('l.company_id', $companyId)
            ->where('l.account_odoo_id', $accountOdooId)
            ->where('l.move_state', 'posted')
            ->whereNull('l.removed_at')
            ->whereRaw("coalesce(l.account_code, '') = ?", [(string) $code])
            ->whereRaw(AccountingEntryLine::kindSql('l').' is not distinct from ?', [$type])
            ->where('l.date', '<=', $to)
            ->when($from !== null, static fn (Builder $one): Builder => $one->where('l.date', '>=', $from));

        $all = $lines()->selectRaw('count(*) as total')->selectRaw('coalesce(sum(l.debit - l.credit), 0) as net')->first();

        return [
            'rows' => $lines()
                ->leftJoin('partners as p', 'p.id', '=', 'l.partner_id')
                ->orderByDesc('l.date')->orderByDesc('l.id')
                ->forPage($page, $perPage)
                ->get(['l.id', 'l.move_name', 'l.name', 'l.debit', 'l.credit', 'l.company_currency_code', 'l.invoice_id', 'p.name as partner', DB::raw('l.date::text as on_day')])
                ->map(static fn (object $one): array => [
                    'id' => (int) $one->id,
                    'on' => (string) $one->on_day,
                    'entry' => $one->move_name,
                    'label' => $one->name,
                    'partner' => $one->partner,
                    'debit' => (string) $one->debit,
                    'credit' => (string) $one->credit,
                    'currency' => strtoupper((string) $one->company_currency_code),
                    'invoice_id' => $one->invoice_id === null ? null : (int) $one->invoice_id,
                ])
                ->values()->all(),
            'total' => (int) $all->total,
            'net' => (string) $all->net,
        ];
    }
}

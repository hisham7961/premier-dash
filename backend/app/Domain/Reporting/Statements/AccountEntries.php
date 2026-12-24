<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Models\AccountingEntryLine;
use DateTimeInterface;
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
    /** What a line was taken for at a moment: what Odoo says, or what was approved here and on its lines by then. */
    private const KIND_AT = "coalesce(l.account_type, (
        select nullif(k.kind, 'not_known') from expense_kind_classifications as k
         where k.company_id = l.company_id and k.accounting_account_id = l.accounting_account_id and l.internal_group = 'expense'
           and l.date >= k.valid_from and (k.valid_to is null or l.date <= k.valid_to)
           and k.applied_at <= ? and k.state in ('approved', 'replaced') and (k.replaced_at is null or k.replaced_at > ?)
         order by k.id limit 1))";

    /**
     * @param  string|null  $code  as the balance has it: one account may have had two in its time
     * @param  string|null  $type  likewise
     * @param  string|null  $from  the first day, or null for everything up to `$to`
     * @param  DateTimeInterface|null  $asKnownAt  when the balance was taken. The kind of an expense may
     *                                             have been approved or taken back here since, and the lines
     *                                             of that balance are then found by what stood at the time
     * @return array{rows: list<array<string, mixed>>, total: int, net: string}
     */
    public function of(int $companyId, int $accountOdooId, ?string $code, ?string $type, ?string $from, string $to, int $page, int $perPage, ?DateTimeInterface $asKnownAt = null): array
    {
        [$kind, $known] = $asKnownAt === null ? [AccountingEntryLine::kindSql('l'), []] : [self::KIND_AT, array_fill(0, 2, $asKnownAt->format('Y-m-d H:i:s.uP'))];

        $lines = static fn (): Builder => DB::table('accounting_entry_lines as l')
            ->where('l.company_id', $companyId)
            ->where('l.account_odoo_id', $accountOdooId)
            ->where('l.move_state', 'posted')
            ->whereNull('l.removed_at')
            ->whereRaw("coalesce(l.account_code, '') = ?", [(string) $code])
            ->whereRaw("{$kind} is not distinct from ?", [...$known, $type])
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

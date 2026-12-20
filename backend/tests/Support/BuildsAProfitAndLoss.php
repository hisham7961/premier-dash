<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AccountingAccount;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use Brick\Math\BigDecimal;

/**
 * The profit chain the what-if tests read, small enough to add up by hand.
 *
 * ```
 *   revenue              100,000.000     income credited          2026-05-10
 *   cost of sales         60,000.000     cost of revenue debited  2026-05-10
 *                      ──────────────
 *   gross profit          40,000.000     margin 40.00%
 *   operating expenses    25,000.000     administrative, debited  2026-05-11
 *                      ──────────────
 *   net profit            15,000.000
 * ```
 *
 * and break-even, at that margin, is 25,000 ÷ 0.40 = 62,500.000 — 37,500.000 below what the month
 * actually sold. June is deliberately left empty, so a test can save a scenario about a month that
 * traded and another about a month that did not, and the comparison has something true to say about
 * the difference.
 *
 * Shared by every test of V3 §36 so that the arithmetic in one file's assertions can be checked
 * against the narrative in another's.
 */
trait BuildsAProfitAndLoss
{
    protected int $connectionId;

    protected int $companyId;

    protected function seedProfitAndLoss(): void
    {
        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        foreach ([
            [5001, '4000', 'Sales of goods', 'income'],
            [5002, '5000', 'Cost of goods sold', 'expense_direct_cost'],
            [5003, '6000', 'Administrative expenses', 'expense'],
        ] as [$odooId, $code, $name, $type]) {
            AccountingAccount::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $odooId,
                'company_id' => $this->companyId,
                'code' => $code,
                'name' => $name,
                'account_type' => $type,
                'synced_at' => now(),
            ]);
        }

        $this->journal(8001, '2026-05-10', [
            ['Sales of goods', 'income', '0', '100000.000'],
            ['Cost of goods sold', 'expense_direct_cost', '60000.000', '0'],
        ]);

        $this->journal(8002, '2026-05-11', [
            ['Administrative expenses', 'expense', '25000.000', '0'],
        ]);
    }

    /** @param array<int, array{0: string, 1: string, 2: string, 3: string}> $lines */
    protected function journal(int $odooId, string $date, array $lines, ?int $companyId = null): void
    {
        $companyId ??= $this->companyId;

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'JE/'.$odooId,
            'date' => $date,
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as $index => [$label, $accountType, $debit, $credit]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $odooId * 100 + $index,
                'company_id' => $companyId,
                'move_odoo_id' => $odooId,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => 'posted',
                'account_code' => str_starts_with($accountType, 'income') ? '4000' : ($accountType === 'expense_direct_cost' ? '5000' : '6000'),
                'account_type' => $accountType,
                'internal_group' => str_starts_with($accountType, 'income') ? 'income' : 'expense',
                'journal_type' => 'general',
                'date' => $date,
                'name' => $label,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => (string) BigDecimal::of($debit)->minus($credit)->toScale(3),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_residual' => '0',
                'reconciled' => false,
                'synced_at' => now(),
            ]);
        }
    }
}

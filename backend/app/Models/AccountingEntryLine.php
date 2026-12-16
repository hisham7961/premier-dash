<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * THE LEDGER — every account.move.line of every move.
 *
 * All balance-sheet and profit-and-loss figures come from here, using each company's own
 * account classification. Nothing in this table is ever summed together with invoice_items
 * or sales_order_items.
 *
 * debit/credit/balance are in COMPANY currency (Odoo's convention). amount_currency carries
 * the foreign-currency amount when the line has one.
 */
class AccountingEntryLine extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    /** Odoo account_type values that make up liquidity (bank + cash). */
    public const LIQUIDITY_TYPES = ['asset_cash'];

    public const RECEIVABLE_TYPE = 'asset_receivable';

    public const PAYABLE_TYPE = 'liability_payable';

    /** Cost-of-revenue account types used for the anglo-saxon COGS basis. */
    public const COGS_TYPES = ['expense_direct_cost'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'date_maturity' => 'date',
            'debit' => 'decimal:6',
            'credit' => 'decimal:6',
            'balance' => 'decimal:6',
            'amount_currency' => 'decimal:6',
            'amount_residual' => 'decimal:6',
            'amount_residual_currency' => 'decimal:6',
            'reconciled' => 'boolean',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(AccountingAccount::class, 'accounting_account_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(AccountingEntry::class, 'accounting_entry_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** Only posted lines are real. Draft and cancelled moves never reach a figure. */
    public function scopePosted(Builder $query): Builder
    {
        return $query->where('move_state', 'posted');
    }

    public function scopeIncome(Builder $query): Builder
    {
        return $query->where('internal_group', 'income');
    }

    public function scopeExpense(Builder $query): Builder
    {
        return $query->where('internal_group', 'expense');
    }

    public function scopeReceivable(Builder $query): Builder
    {
        return $query->where('account_type', self::RECEIVABLE_TYPE);
    }

    public function scopePayable(Builder $query): Builder
    {
        return $query->where('account_type', self::PAYABLE_TYPE);
    }

    public function scopeLiquidity(Builder $query): Builder
    {
        return $query->whereIn('journal_type', ['bank', 'cash'])
            ->whereIn('account_type', self::LIQUIDITY_TYPES);
    }

    /**
     * Money that came from outside, rather than money moved between our own accounts.
     *
     * A customer receipt posts a liquidity debit against a receivable credit. An internal
     * transfer — bank to cash, cash to bank — posts a liquidity debit against a liquidity
     * credit and nothing else: no counterparty, no income, no expense. Summing every
     * liquidity debit therefore counts a transfer as a collection, and the money is counted
     * again when it is moved back. The demo generator's own comment calls this "the classic
     * double-count trap", and the application fell into it.
     *
     * The test is structural rather than a flag, because a transfer need not be an
     * `account.payment` at all: a bookkeeper can post one straight into a bank journal. A
     * move every one of whose lines sits in a liquidity account has moved nothing in or out.
     */
    public function scopeFromOutside(Builder $query): Builder
    {
        return $query->whereExists(function ($sub): void {
            $sub->selectRaw('1')
                ->from('accounting_entry_lines as counterpart')
                ->whereColumn('counterpart.move_odoo_id', 'accounting_entry_lines.move_odoo_id')
                ->whereColumn('counterpart.odoo_connection_id', 'accounting_entry_lines.odoo_connection_id')
                ->whereColumn('counterpart.company_id', 'accounting_entry_lines.company_id')
                ->whereNotIn('counterpart.account_type', self::LIQUIDITY_TYPES);
        });
    }

    public function scopeCogs(Builder $query): Builder
    {
        return $query->whereIn('account_type', self::COGS_TYPES);
    }

    public function scopeAsOf(Builder $query, \DateTimeInterface $date): Builder
    {
        return $query->whereDate('date', '<=', $date);
    }

    /**
     * Reconciled amount applied to a line on or before a given date.
     *
     * A receivable line is reduced by reconciliations in which it is the DEBIT side
     * (an invoice being settled) and increased by those in which it is the CREDIT side.
     * Only reconciliations whose max_date falls on or before the as-of date count, which is
     * what makes a historical residual reflect what was genuinely outstanding then.
     *
     * Three predicates narrow the match, and two of them are easy to leave out:
     *
     * - `removed_at IS NULL`. When Odoo un-reconciles — a payment reversed, a matching undone
     *   — the mirror marks the row removed rather than deleting it, so the next sync can tell
     *   "gone" from "never arrived". Every Eloquent read of this model drops those rows
     *   through `PresentInOdooScope`; raw SQL bypasses the scope entirely, so it has to say
     *   so itself. Without it a reversed payment keeps settling its invoice for good: the
     *   invoice reads as paid, and the receivable it represents disappears from the ageing.
     * - The connection. A reconciliation belongs to the Odoo account that recorded it, and
     *   `odoo_id` is only unique within one. The company predicate below happens to imply
     *   this, because a company belongs to exactly one connection — but it implies it only
     *   while both sides have a company, so the connection is named rather than inferred.
     *
     * `Tests\Feature\Analytics\ReceivablesAgeingTest` holds the removal case.
     *
     * Returns a raw SQL expression usable in a select or a having clause.
     */
    public static function reconciledAmountAsOfSql(string $asOfParam = '?'): string
    {
        return <<<SQL
            COALESCE((
                SELECT SUM(
                    CASE
                        WHEN r.debit_move_line_odoo_id = accounting_entry_lines.odoo_id THEN r.amount
                        ELSE -r.amount
                    END
                )
                FROM accounting_reconciliations r
                WHERE (
                        r.debit_move_line_odoo_id = accounting_entry_lines.odoo_id
                     OR r.credit_move_line_odoo_id = accounting_entry_lines.odoo_id
                    )
                  AND r.company_id = accounting_entry_lines.company_id
                  AND r.odoo_connection_id = accounting_entry_lines.odoo_connection_id
                  AND r.removed_at IS NULL
                  AND r.max_date <= {$asOfParam}
            ), 0)
            SQL;
    }

    /**
     * The residual of a line as of a date: its original balance less whatever had been
     * reconciled against it by then.
     *
     * NOTE: the TOTAL receivable or payable balance does not need this — summing `balance`
     * over all posted lines of the account type up to the date already nets invoices
     * against their payments, because a payment posts its own credit line to the same
     * account. This expression exists for AGEING, where we need to know how much of each
     * individual invoice was still open.
     */
    public static function residualAsOfSql(string $asOfParam = '?'): string
    {
        return '(accounting_entry_lines.balance - '.self::reconciledAmountAsOfSql($asOfParam).')';
    }
}

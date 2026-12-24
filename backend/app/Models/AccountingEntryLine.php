<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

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

    /**
     * The join alias the pre-aggregated reconciliation total is given.
     *
     * Named once so a query cannot join it under one name and read it under another, and
     * distinctive enough that it cannot collide with a mirror table.
     */
    public const RECONCILED_ALIAS = 'line_reconciliation';

    public const RECEIVABLE_TYPE = 'asset_receivable';

    public const PAYABLE_TYPE = 'liability_payable';

    /** Cost-of-revenue account types used for the anglo-saxon COGS basis. */
    public const COGS_TYPES = ['expense_direct_cost'];

    /** The charge for what was bought before: an expense in the books and never a payment. */
    public const DEPRECIATION_TYPE = 'expense_depreciation';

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

    /**
     * What running the business cost: every expense known to be something else than the cost of what
     * was sold.
     *
     * An expense whose kind is not known is not one of them. It stands beside them, as
     * {@see scopeOfUnknownKind()} has it, and `ExpenseBasis` says so.
     */
    public function scopeOperatingExpense(Builder $query): Builder
    {
        return $query->expense()->whereRaw(self::kindSql().' not in ('.implode(', ', array_fill(0, count(self::COGS_TYPES), '?')).')', self::COGS_TYPES);
    }

    /** Every expense but what is known to be the cost of what was sold, those of no known kind among them. */
    public function scopeExpenseBesideCostOfSales(Builder $query): Builder
    {
        return self::whereKindIsNot($query->expense(), self::COGS_TYPES);
    }

    /** An expense whose kind neither Odoo nor anybody here has said. */
    public function scopeOfUnknownKind(Builder $query): Builder
    {
        return $query->expense()->whereNull('account_type')->whereNull('classified_kind');
    }

    /**
     * The kind of a line's account: what Odoo says, and where it says nothing what was approved here
     * for the day of the line. The one way to ask for the kind of an expense in SQL.
     */
    public static function kindSql(string $alias = ''): string
    {
        $at = $alias === '' ? '' : $alias.'.';

        return "coalesce({$at}account_type, {$at}classified_kind)";
    }

    /** What Odoo says, or what was approved here for this line's day. */
    public function kind(): ?string
    {
        return $this->account_type ?? $this->classified_kind;
    }

    /**
     * Keep the lines whose account is not of these kinds, those of no known kind among them.
     *
     * A bare `NOT IN` drops a line without a kind: it is neither on the list nor off it.
     *
     * @template TQuery of Builder|\Illuminate\Database\Query\Builder
     *
     * @param  TQuery  $query
     * @param  list<string>  $kinds
     * @param  string  $alias  what the table of lines is called in the query
     * @return TQuery
     */
    public static function whereKindIsNot($query, array $kinds, string $alias = '')
    {
        $kind = DB::raw(self::kindSql($alias));

        return $query->where(static fn ($either) => $either->whereNull($kind)->orWhereNotIn($kind, $kinds));
    }

    public function scopeReceivable(Builder $query): Builder
    {
        return $query->where('account_type', self::RECEIVABLE_TYPE);
    }

    public function scopePayable(Builder $query): Builder
    {
        return $query->where('account_type', self::PAYABLE_TYPE);
    }

    /**
     * Money moving through a bank or a cash journal. What an account holds is another question, and
     * that one asks {@see scopeOnMoneyAccounts()}.
     */
    public function scopeLiquidity(Builder $query): Builder
    {
        return $query->whereIn('journal_type', ['bank', 'cash'])
            ->whereIn('account_type', self::LIQUIDITY_TYPES);
    }

    /**
     * Every line on a bank or cash account, whatever journal it was entered in.
     *
     * What such an account holds is the sum of all of them. An opening balance or a correction is
     * usually entered in a general journal, and the money it states is in the account all the same.
     */
    public function scopeOnMoneyAccounts(Builder $query): Builder
    {
        return $query->whereIn('account_type', self::LIQUIDITY_TYPES);
    }

    /**
     * Money a customer paid us, rather than any other money arriving in a bank account.
     *
     * A customer receipt posts a liquidity debit against a receivable credit: what the customer
     * owed goes down by what arrived. That counterpart is the ledger's equivalent of the payment
     * register's `partner_type = customer`, and it is what this scope tests.
     *
     * It replaces `fromOutside()`, which asked the opposite question — "is there a counterpart
     * that is NOT liquidity?" — and so stood for "not a transfer between our own accounts"
     * instead of "from a customer". That excluded the bank-to-cash transfer it was written for,
     * which the demo generator's own comment calls "the classic double-count trap", and admitted
     * everything else: a drawdown on the overdraft facility (liquidity debit against
     * `liability_non_current`), a shareholder's capital injection (against `equity`) and the
     * bank leg of a receipt routed through an outstanding-receipts account (against
     * `asset_current`) each read as cash collected from customers. Asking for the receivable
     * directly excludes all four shapes, including the two transfer shapes, so nothing the old
     * scope caught is let through.
     *
     * The test stays structural rather than reading a flag, because a receipt need not be an
     * `account.payment` at all: a bookkeeper can post one straight into a bank journal, and the
     * reason this figure is read from the ledger instead of from `payments` is to count it.
     *
     * Known limit, in the open: the counterpart is matched over the whole move, so a single move
     * that batched a customer receipt together with a financing inflow would count both of its
     * liquidity debits. Odoo posts one move per payment and one per bank-statement line, so that
     * shape is not one the mirror produces; a fixture can build it.
     *
     * Second limit, and the one an owner could actually reach — now answered one layer up. The
     * counterpart is matched within one move, one company and one account, so money the owner
     * moves between two of their OWN companies — two moves, one per company, through an
     * intercompany control account — is judged here one leg at a time. Where the receiving
     * company types that control account as a receivable, the sister company is a debtor on its
     * books, the bank leg does settle a receivable, and this scope counts it. Where it types it
     * as a payable, neither leg is counted. Nothing in THIS scope can tell the two apart,
     * because the discriminator is not in the move: it is that the counterparty is another
     * company in the same reading, which only the reading knows.
     *
     * So the pair is detected where the scope is known, not here:
     * `App\Domain\Analytics\Kpi\IntercompanyTransfers` matches a liquidity debit in one in-scope
     * company against a liquidity credit of the same amount, currency and date in another
     * in-scope company of the same Odoo connection, and `FinanceMetrics` drops both legs from
     * `collections` and the control-account side from receivables, payables and the ageing. The
     * owner took that decision on 2026-12-19, having been shown the alternative, which was to go
     * on disclosing it. A single-company reading is still counted and still correct: from the
     * receiving company's own books that receipt is real, and the elimination is defined over
     * the companies in scope precisely so that it stays that way.
     * `Tests\Feature\Analytics\FinancialAccuracyTest` holds both shapes and both scopes.
     *
     * The subquery names its own `removed_at` predicate because raw SQL does not carry
     * `PresentInOdooScope`: a receivable line Odoo no longer has must not qualify an inflow as
     * collected, for the same reason it no longer counts as a receivable.
     */
    public function scopeFromCustomer(Builder $query): Builder
    {
        return $query->whereExists(function ($sub): void {
            $sub->selectRaw('1')
                ->from('accounting_entry_lines as counterpart')
                ->whereColumn('counterpart.move_odoo_id', 'accounting_entry_lines.move_odoo_id')
                ->whereColumn('counterpart.odoo_connection_id', 'accounting_entry_lines.odoo_connection_id')
                ->whereColumn('counterpart.company_id', 'accounting_entry_lines.company_id')
                ->where('counterpart.account_type', self::RECEIVABLE_TYPE)
                ->whereNull('counterpart.removed_at');
        });
    }

    /** The cost of what was sold. In two halves, because each has an index of its own. */
    public function scopeCogs(Builder $query): Builder
    {
        return $query->where(static fn (Builder $either): Builder => $either
            ->whereIn('account_type', self::COGS_TYPES)
            ->orWhere(static fn (Builder $said): Builder => $said->expense()->whereNull('account_type')->whereIn('classified_kind', self::COGS_TYPES)));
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
    public static function reconciledAmountAsOfSql(string $asOfParam = '?', ?string $alias = null): string
    {
        // The joined form. One pre-aggregated pass over the reconciliations instead of one
        // correlated pass per ledger line — see reconciledUpToSql() for why that matters.
        if ($alias !== null) {
            return 'COALESCE('.$alias.'.reconciled, 0)';
        }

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
     * The same figure, for every line at once: one row per reconciled ledger line.
     *
     * WHY THIS EXISTS
     * ---------------
     * `reconciledAmountAsOfSql()` is correlated — it runs once per row of the outer query. On a
     * development database that is free. On a production-sized ledger it is not: measured on the
     * §48 benchmark (790,848 ledger lines, 58,036 reconciliations, four companies across two Odoo
     * connections), a single `/analytics/cash-flow` request spent **14 seconds** in four
     * executions of it, and the §39 cash-shortage detector made the insights panel take eleven.
     * Both indexes it needs exist; the cost is not a missing index but 790,848 index lookups.
     *
     * Pre-aggregating turns that into one scan of the smaller table. The `OR` over the two sides
     * becomes a `UNION ALL`, which is also what lets each half use its own index.
     *
     * SIGNS
     * -----
     * A receivable line is REDUCED by reconciliations in which it is the debit side — the invoice
     * being settled — and increased by those in which it is the credit side. That is the sign the
     * correlated form gives, and the union keeps it: `+amount` on the debit side, `-amount` on the
     * credit side.
     *
     * The one case where the two forms could disagree is a reconciliation naming the SAME line on
     * both sides, where the correlated `CASE` stops at the debit branch and returns `+amount`
     * while a naive union would return zero. Odoo does not produce such a row, but the guard is
     * cheap and its absence would be a silent difference rather than an error.
     *
     * Three predicates narrow the match, and two of them are easy to leave out — the removal
     * marker and the connection. The long note on `reconciledAmountAsOfSql()` says why; this
     * carries the same three.
     *
     * @param  string  $asOfLiteral  A SQL date literal, e.g. `'2026-01-31'::date`. NOT a bound
     *                               parameter: the aggregator interpolates this expression into
     *                               a GROUP BY of its own, where bindings cannot travel. Callers
     *                               pass a parsed date, never request text.
     * @param  list<int>  $companyIds  Optional scope narrowing; see the note in the body.
     */
    public static function reconciledUpToSql(string $asOfLiteral, array $companyIds = []): string
    {
        // The join below already requires company equality, so narrowing the aggregate to the same
        // companies cannot change a single figure — it only stops the database folding every other
        // company's reconciliations first and discarding them afterwards. On the §48 benchmark the
        // unfiltered aggregate builds 232,144 groups and spills to disk; with one company in scope
        // it builds a quarter of that and stays in memory. The ids come from the resolved scope,
        // never from request text, and are cast before they reach the string.
        $scope = $companyIds === []
            ? ''
            : ' AND company_id IN ('.implode(', ', array_map(static fn (int $id): int => $id, $companyIds)).')';

        return <<<SQL
            (
                SELECT
                    sides.odoo_connection_id AS reconciled_connection_id,
                    sides.company_id AS reconciled_company_id,
                    sides.move_line_odoo_id AS reconciled_line_odoo_id,
                    SUM(sides.signed_amount) AS reconciled
                FROM (
                    SELECT
                        odoo_connection_id,
                        company_id,
                        debit_move_line_odoo_id AS move_line_odoo_id,
                        amount AS signed_amount
                    FROM accounting_reconciliations
                    WHERE removed_at IS NULL
                      AND max_date <= {$asOfLiteral}
                      AND debit_move_line_odoo_id IS NOT NULL{$scope}

                    UNION ALL

                    SELECT
                        odoo_connection_id,
                        company_id,
                        credit_move_line_odoo_id AS move_line_odoo_id,
                        -amount AS signed_amount
                    FROM accounting_reconciliations
                    WHERE removed_at IS NULL
                      AND max_date <= {$asOfLiteral}
                      AND credit_move_line_odoo_id IS NOT NULL
                      AND (
                            debit_move_line_odoo_id IS NULL
                         OR credit_move_line_odoo_id <> debit_move_line_odoo_id
                      ){$scope}
                ) AS sides
                GROUP BY sides.odoo_connection_id, sides.company_id, sides.move_line_odoo_id
            )
            SQL;
    }

    /**
     * Attach that aggregate to a ledger query, so `residualAsOfSql($asOf, $alias)` can read it.
     *
     * A LEFT join: a line with nothing reconciled against it has no row here, and its residual is
     * its whole balance. All three key columns, because `odoo_id` is unique within one Odoo
     * account and not across them — two connections can each hold a move line 41.
     *
     * The joined columns are prefixed `reconciled_` rather than named after the ledger's own
     * columns. The aggregator interpolates expressions that reference `company_id`, `date` and
     * `odoo_connection_id` UNQUALIFIED, so a subquery exposing `company_id` makes every one of
     * them ambiguous and the query fails to parse. Prefixing is what keeps this join invisible
     * to the callers that only want the residual.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|\Illuminate\Database\Query\Builder  $query
     * @param  list<int>  $companyIds  The scope's companies, to narrow the aggregate. Optional:
     *                                 leaving it out is correct, only slower.
     */
    public static function joinReconciledUpTo(
        Builder|\Illuminate\Database\Query\Builder $query,
        string $asOfLiteral,
        string $alias = self::RECONCILED_ALIAS,
        array $companyIds = [],
    ): Builder|\Illuminate\Database\Query\Builder {
        return $query->leftJoinSub(
            self::reconciledUpToSql($asOfLiteral, $companyIds),
            $alias,
            static function ($join) use ($alias): void {
                $join->on($alias.'.reconciled_connection_id', '=', 'accounting_entry_lines.odoo_connection_id')
                    ->on($alias.'.reconciled_company_id', '=', 'accounting_entry_lines.company_id')
                    ->on($alias.'.reconciled_line_odoo_id', '=', 'accounting_entry_lines.odoo_id');
            },
        );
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
    public static function residualAsOfSql(string $asOfParam = '?', ?string $alias = null): string
    {
        return '(accounting_entry_lines.balance - '.self::reconciledAmountAsOfSql($asOfParam, $alias).')';
    }
}

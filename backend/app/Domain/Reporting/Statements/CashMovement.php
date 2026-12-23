<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Models\AccountingEntryLine;
use App\Models\Company;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Where one company's money came from and went over a span that is over.
 *
 * From posted entries alone: what bank and cash accounts held on the first day, what the other side
 * of every entry that touched them was, and what they held on the last. It says what happened. The
 * forecast that walks today's balance through what is owed is a different thing and shares nothing
 * with this.
 *
 * A movement between two of the company's own bank or cash accounts has no other side, so it is not
 * here, which is right: nothing came in and nothing went out.
 */
final class CashMovement
{
    public const COLUMNS = ['amount'];

    /**
     * What the other side of a movement was, by Odoo's type for it.
     *
     * @var array<string, array{0: string, 1: string, 2: string}> type => [section, label, label in Arabic]
     */
    private const OTHER_SIDE = [
        'asset_receivable' => ['operating', 'Received from customers', 'مقبوضات من العملاء'],
        'liability_payable' => ['operating', 'Paid to suppliers', 'مدفوعات للموردين'],
        'income' => ['operating', 'Income received directly', 'إيرادات مقبوضة مباشرة'],
        'income_other' => ['operating', 'Other income received directly', 'إيرادات أخرى مقبوضة مباشرة'],
        'expense_direct_cost' => ['operating', 'Cost of sales paid directly', 'تكلفة مبيعات مدفوعة مباشرة'],
        'expense' => ['operating', 'Expenses paid directly', 'مصروفات مدفوعة مباشرة'],
        'expense_other' => ['operating', 'Other expenses paid directly', 'مصروفات أخرى مدفوعة مباشرة'],
        'expense_depreciation' => ['operating', 'Posted against depreciation', 'مقيَّدة مقابل الإهلاك'],
        'asset_prepayments' => ['operating', 'Prepayments', 'مصروفات مدفوعة مقدماً'],
        'asset_current' => ['operating', 'Clearing accounts and other current assets', 'حسابات وسيطة وأصول متداولة أخرى'],
        'liability_current' => ['operating', 'Taxes and other current liabilities', 'ضرائب والتزامات متداولة أخرى'],
        'liability_credit_card' => ['operating', 'Credit cards', 'بطاقات الائتمان'],
        'asset_fixed' => ['investing', 'Fixed assets', 'أصول ثابتة'],
        'asset_non_current' => ['investing', 'Other non-current assets', 'أصول غير متداولة أخرى'],
        'liability_non_current' => ['financing', 'Loans and other non-current liabilities', 'قروض والتزامات غير متداولة أخرى'],
        'equity' => ['financing', 'Capital and reserves', 'رأس المال والاحتياطيات'],
        'equity_retained' => ['financing', 'Retained earnings', 'أرباح محتجزة'],
        'equity_unaffected' => ['financing', 'Undistributed profit account', 'حساب الأرباح غير الموزعة'],
    ];

    private const OPENING = ['Bank and cash at the start of the period', 'النقد لدى البنوك وفي الصندوق في بداية الفترة'];

    private const NET = ['Net movement', 'صافي الحركة'];

    private const CLOSING = ['Bank and cash at the end of the period', 'النقد لدى البنوك وفي الصندوق في نهاية الفترة'];

    public function __construct(private readonly LedgerBalances $ledger) {}

    /**
     * The lines it can have whatever the company, in the order they are printed and by the key each
     * is found under. What could not be placed is not one of them: nobody asks for it by name.
     *
     * @return array<string, array{0: string, 1: string}> key => [label, label in Arabic]
     */
    public static function lines(): array
    {
        $lines = ['opening' => self::OPENING];

        foreach (array_diff_key(self::sections(), ['unplaced' => true]) as $section => [, , $label, $labelAr]) {
            foreach (self::OTHER_SIDE as $type => [$of, $name, $nameAr]) {
                if ($of === $section) {
                    $lines['from:'.$type] = [$name, $nameAr];
                }
            }

            $lines['total:'.$section] = [$label, $labelAr];
        }

        return $lines + ['net' => self::NET, 'closing' => self::CLOSING];
    }

    public function for(Company $company, string $from, string $to): Statement
    {
        $books = StatementBooks::of($company, $from, $to, balances: true);

        if ($books->problem !== null) {
            return $books->withheld('cash_flow_statement', $from, $to, self::COLUMNS);
        }

        $opening = BigDecimal::zero();
        $closing = BigDecimal::zero();

        foreach ($this->ledger->accounts((int) $company->id, $from, $to) as $account) {
            if (in_array($account->type, AccountingEntryLine::LIQUIDITY_TYPES, true)) {
                $opening = $opening->plus($account->opening);
                $closing = $closing->plus($account->closing);
            }
        }

        $movements = $this->otherSides((int) $company->id, $from, $to);

        $lines = [new StatementLine('opening', StatementLine::TOTAL, ...self::OPENING, amounts: ['amount' => $opening])];
        $net = BigDecimal::zero();

        foreach (self::sections() as $section => [$heading, $headingAr, $label, $labelAr]) {
            $lines[] = new StatementLine($section, StatementLine::HEADING, $heading, $headingAr);
            $subtotal = BigDecimal::zero();

            foreach ($movements as [$type, $amount]) {
                [$of, $name, $nameAr] = self::OTHER_SIDE[$type] ?? ['unplaced', null, null];

                if ($of !== $section) {
                    continue;
                }

                $clearing = $type === 'asset_current';
                $subtotal = $subtotal->plus($amount);
                $lines[] = new StatementLine(
                    'from:'.($type ?? 'none'), StatementLine::ACCOUNT,
                    $name ?? ($type === null ? 'Accounts with no type in Odoo' : 'Accounts of type "'.$type.'"'),
                    $nameAr ?? ($type === null ? 'حسابات بلا نوع في أودو' : 'حسابات من نوع «'.$type.'»'),
                    ['amount' => $amount],
                    note: $clearing ? 'Includes receipts and payments that passed through a clearing account before the bank.' : null,
                    noteAr: $clearing ? 'تشمل مقبوضات ومدفوعات مرّت بحساب وسيط قبل وصولها إلى البنك.' : null,
                );
            }

            if ($section === 'unplaced' && $subtotal->isZero()) {
                array_pop($lines);

                continue;
            }

            $lines[] = new StatementLine('total:'.$section, StatementLine::TOTAL, $label, $labelAr, ['amount' => $subtotal]);
            $net = $net->plus($subtotal);
        }

        $lines[] = new StatementLine('net', StatementLine::TOTAL, ...self::NET, amounts: ['amount' => $net]);

        // Zero in books that balance. Stated rather than folded into a section where it is not.
        $unexplained = $closing->minus($opening)->minus($net);

        if (! $unexplained->isZero()) {
            $lines[] = new StatementLine(
                'unexplained', StatementLine::TOTAL, 'Movement with no other side', 'حركة بلا طرف مقابل', ['amount' => $unexplained],
                note: 'Entries that touch a bank or cash account and do not balance. The ledger checks name them.',
                noteAr: 'قيود تمسّ حساب بنك أو صندوق وهي غير متوازنة، وتسمّيها فحوص دفتر الأستاذ.',
            );
        }

        $lines[] = new StatementLine(
            'closing', StatementLine::TOTAL, ...self::CLOSING, amounts: ['amount' => $closing],
            note: 'As recorded in the ledger. It is not a bank statement balance.',
            noteAr: 'كما هو مسجَّل في دفتر الأستاذ، وليس رصيد كشف حساب بنكي.',
        );

        return $books->drawn('cash_flow_statement', $from, $to, self::COLUMNS, $lines);
    }

    /**
     * What the other lines of every entry that touched a bank or cash account came to, by type.
     *
     * Credit less debit, so money in reads positive.
     *
     * @return list<array{0: ?string, 1: BigDecimal}>
     */
    private function otherSides(int $companyId, string $from, string $to): array
    {
        $touching = DB::table('accounting_entry_lines as c')
            ->select('c.move_odoo_id')
            ->where('c.company_id', $companyId)
            ->where('c.move_state', 'posted')
            ->whereNull('c.removed_at')
            ->whereIn('c.account_type', AccountingEntryLine::LIQUIDITY_TYPES)
            ->whereBetween('c.date', [$from, $to]);

        return DB::table('accounting_entry_lines as l')
            ->where('l.company_id', $companyId)
            ->where('l.move_state', 'posted')
            ->whereNull('l.removed_at')
            ->whereBetween('l.date', [$from, $to])
            // A null type is not a bank account, and `not in` alone would drop it.
            ->where(static fn ($q) => $q->whereNull('l.account_type')->orWhereNotIn('l.account_type', AccountingEntryLine::LIQUIDITY_TYPES))
            ->whereIn('l.move_odoo_id', $touching)
            ->selectRaw(AccountingEntryLine::kindSql('l').' as account_type, sum(l.credit - l.debit) as amount')
            ->groupByRaw('1')
            ->orderByRaw('1 nulls last')
            ->get()
            ->map(static fn (object $row): array => [
                $row->account_type === null ? null : (string) $row->account_type,
                BigDecimal::of((string) $row->amount),
            ])
            ->values()
            ->all();
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> */
    private static function sections(): array
    {
        return [
            'operating' => ['Operating', 'التشغيل', 'Net from operating', 'صافي التشغيل'],
            'investing' => ['Investing', 'الاستثمار', 'Net from investing', 'صافي الاستثمار'],
            'financing' => ['Financing', 'التمويل', 'Net from financing', 'صافي التمويل'],
            'unplaced' => ['Not classified', 'غير مصنَّفة', 'Net not classified', 'صافي غير المصنَّفة'],
        ];
    }
}

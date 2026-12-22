<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\FigureTable;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\AccountingEntryLine;
use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;

/**
 * Tax as Odoo recorded it: charged on sales, charged by suppliers, and settled from the bank.
 *
 * Recorded amounts only. What the tax should have been is another question with another answer,
 * worked out from the approved rates, and the two never share a column.
 */
final class TaxCollectedAndPaid extends CompanyCheck
{
    public function key(): string
    {
        return 'tax_collected_and_paid';
    }

    public function title(): array
    {
        return self::said('Tax collected and paid', 'الضريبة المحصَّلة والمدفوعة');
    }

    public function method(): array
    {
        return self::said(
            'For each month, the tax Odoo recorded on sales and on purchases is added up after credit notes, and the net is the first less the second. The accounts those taxes were posted to are then read for what moved outside a document: paid or received through the bank, or carried to income or cost by an entry typed by hand. A document that posts to such an account without naming a tax is reported too. Nothing here is an estimate of what was due.',
            'تُجمَع لكل شهر الضريبة التي سجّلها أودو على المبيعات وعلى المشتريات بعد إشعارات الدائن، والصافي هو الأولى مطروحاً منها الثانية. ثم تُقرأ الحسابات التي رُحِّلت إليها تلك الضرائب بحثاً عمّا تحرّك فيها خارج المستندات: ما دُفع أو استُلم عبر البنك، وما نُقل إلى الإيرادات أو التكاليف بقيد يدوي. ويُذكَر كذلك المستند الذي يرحّل إلى حساب منها دون أن يسمّي ضريبة. ولا يُقدَّر هنا ما كان مستحقاً.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::WARNING;
    }

    public function remediation(): array
    {
        return self::said(
            'Ask why tax was carried to income or cost, and keep the answer with the entry. On a document that posts to the tax account by hand, choose the tax on the line in Odoo instead, so that the tax return counts it.',
            'اسأل عن سبب نقل الضريبة إلى الإيرادات أو التكاليف واحفظ الجواب مع القيد. وفي المستند الذي يرحّل إلى حساب الضريبة يدوياً اختر الضريبة على السطر في أودو بدلاً من ذلك ليحتسبها الإقرار الضريبي.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_TAX;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('invoice_taxes', 'invoices', 'ledger_lines')) {
            return self::unread(
                'Recorded taxes, documents and the ledger are all needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى الضرائب المسجَّلة والمستندات ودفتر الأستاذ معاً، ولم يُزامَن أحدها قط.',
            );
        }

        $accounts = $this->taxAccounts($books);
        $months = $this->byMonth($books, $accounts);
        $entries = $this->outsideDocuments($books, $accounts);
        $examined = array_sum(array_column($months, 'documents')) + (clone $entries)->distinct()->count('l.move_odoo_id');

        if ($examined === 0) {
            return self::nothing('No tax was recorded in this period.', 'لم تُسجَّل أي ضريبة في هذه الفترة.');
        }

        $total = static fn (string $column): string => (string) array_reduce(
            $months,
            static fn (BigDecimal $sum, array $month): BigDecimal => $sum->plus($month[$column] ?? '0'),
            BigDecimal::zero(),
        );

        return (new Suspects($books))
            ->add('tax_carried_to_income_or_cost', 'entry', self::said(
                'This entry was typed by hand and carries recorded tax to income or to a cost.',
                'أُدخل هذا القيد يدوياً ونقل ضريبة مسجَّلة إلى الإيرادات أو إلى تكلفة.',
            ), self::net((clone $entries)
                ->whereNotExists(self::leg($books, 'b')->where('b.account_type', AccountingEntryLine::LIQUIDITY_TYPES[0]))
                ->whereExists(self::leg($books, 'p')->whereIn('p.internal_group', ['income', 'expense'])),
            ), self::describe())
            ->add('posted_to_a_tax_account_without_a_tax', 'invoice', self::said(
                'This document posts an amount to a tax account without naming a tax, so it is in none of the figures above.',
                'يرحّل هذا المستند مبلغاً إلى حساب ضريبة دون أن يسمّي ضريبة، فلا يدخل في أي من الأرقام أعلاه.',
            ), self::net($books->during($books->table('accounting_entry_lines', 'l'), 'l.date')
                ->where('l.move_state', 'posted')
                ->whereIn('l.accounting_account_id', $accounts)
                ->whereIn('l.move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES])
                ->whereNotExists($books->table('invoice_taxes', 'x')->selectRaw('1')->whereColumn('x.odoo_id', 'l.odoo_id')),
            ), self::describe())
            ->result($examined, [
                'documents_examined' => array_sum(array_column($months, 'documents')),
                'tax_on_sales' => $total('on_sales'),
                'tax_on_purchases' => $total('on_purchases'),
                'net_tax' => $total('net'),
                'currency' => $books->currency,
                ...FigureTable::of('Each month, as recorded', 'كل شهر كما سُجِّل', $books->currency, [
                    FigureTable::month(),
                    ['on_sales', 'Tax on sales', 'الضريبة على المبيعات'],
                    ['on_purchases', 'Tax on purchases', 'الضريبة على المشتريات'],
                    ['net', 'Net of the two', 'صافيهما'],
                    ['settled', 'Settled through the bank', 'المسدَّد عبر البنك'],
                ], array_values($months)),
            ]);
    }

    /**
     * Where this company's taxes are posted: the accounts of the ledger lines that are tax lines.
     *
     * Read from the postings and not from a name or a type, and limited to the balance sheet. Tax a
     * business cannot recover is posted to the cost it belongs to, and that account is not a tax
     * account because of it.
     *
     * @return list<int>
     */
    private function taxAccounts(CompanyBooks $books): array
    {
        return $books->table('accounting_entry_lines', 'l')
            ->join('invoice_taxes as x', static fn ($join) => $join
                ->on('x.odoo_connection_id', '=', 'l.odoo_connection_id')
                ->on('x.odoo_id', '=', 'l.odoo_id'))
            ->whereNull('x.removed_at')
            ->whereNotNull('l.accounting_account_id')
            ->whereIn('l.internal_group', ['asset', 'liability'])
            ->distinct()
            ->orderBy('l.accounting_account_id')
            ->pluck('l.accounting_account_id')->map(intval(...))->all();
    }

    /**
     * @param  list<int>  $accounts
     * @return array<string, array{month: string, documents: int, on_sales: string, on_purchases: string, net: string, settled: ?string}>
     */
    private function byMonth(CompanyBooks $books, array $accounts): array
    {
        // A tax line faces its own document, and `sign` turns a credit note against the period.
        $side = static fn (array $types): string => "coalesce(sum(t.tax_amount_company::numeric * t.sign) filter (where t.move_type in ('".implode("', '", $types)."')), 0)";

        $recorded = $books->during($books->table('invoice_taxes', 't'), 't.invoice_date')
            ->where('t.move_state', 'posted')
            ->groupByRaw('1')
            ->selectRaw("to_char(t.invoice_date, 'YYYY-MM') as month, count(distinct t.move_odoo_id) as documents")
            ->selectRaw($side(Invoice::CUSTOMER_TYPES).' as on_sales, '.$side(Invoice::SUPPLIER_TYPES).' as on_purchases')
            ->get()->keyBy('month');

        // Money out of the bank debits the tax account, so what was paid to the authority is
        // positive here and a refund from it is negative.
        $settled = $this->outsideDocuments($books, $accounts)
            ->whereExists(self::leg($books, 'b')->where('b.account_type', AccountingEntryLine::LIQUIDITY_TYPES[0]))
            ->groupByRaw('1')
            ->selectRaw("to_char(l.date, 'YYYY-MM') as month, sum(l.balance::numeric) as settled")
            ->pluck('settled', 'month');

        $months = [];

        foreach ($recorded->keys()->merge($settled->keys())->unique()->sort() as $month) {
            $row = $recorded->get($month);
            $sales = (string) ($row->on_sales ?? '0');
            $purchases = (string) ($row->on_purchases ?? '0');
            $months[$month] = [
                'month' => (string) $month,
                'documents' => (int) ($row->documents ?? 0),
                'on_sales' => $sales,
                'on_purchases' => $purchases,
                'net' => (string) BigDecimal::of($sales)->minus($purchases),
                'settled' => $settled->get($month),
            ];
        }

        return $months;
    }

    /** Posted lines on the tax accounts that no invoice, bill or credit note wrote. @param list<int> $accounts */
    private function outsideDocuments(CompanyBooks $books, array $accounts): Builder
    {
        return $books->during($books->table('accounting_entry_lines', 'l'), 'l.date')
            ->where('l.move_state', 'posted')
            ->whereIn('l.accounting_account_id', $accounts)
            ->whereRaw("coalesce(l.move_type, 'entry') = 'entry'");
    }

    /** Another line of the same entry. */
    private static function leg(CompanyBooks $books, string $as): Builder
    {
        return $books->table('accounting_entry_lines', $as)
            ->selectRaw('1')
            ->whereColumn($as.'.move_odoo_id', 'l.move_odoo_id');
    }

    private static function net(Builder $lines): Builder
    {
        return $lines->groupBy('l.move_odoo_id', 'l.company_currency_code')
            ->havingRaw('sum(l.balance::numeric) <> 0')
            ->selectRaw("l.move_odoo_id as odoo_id, max(l.invoice_id) as invoice_id, coalesce(max(l.move_name), '') as reference")
            ->selectRaw("max(l.date) as on_date, sum(l.balance::numeric) as amount, l.company_currency_code as currency, string_agg(distinct l.account_code, ', ') as accounts");
    }

    private static function describe(): \Closure
    {
        return static fn (object $row): array => [
            'values' => [Fact::text('Tax account', 'حساب الضريبة', $row->accounts)],
            'link' => Link::invoice($row->invoice_id),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\FigureTable;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Revenue in the ledger beside the sales that were invoiced.
 *
 * Neither side is called right. The two differ for good reasons, a deferral or an accrual among
 * them, and the difference splits exactly into what other entries posted to revenue and what
 * invoices posted elsewhere, so both halves are shown and the reader can tell which it is.
 */
final class LedgerRevenueAgreement extends CompanyCheck
{
    private const REVENUE = 'income';

    /** Sales documents, receipts included: every kind Odoo credits revenue with. */
    private const SALES = ['out_invoice', 'out_refund', 'out_receipt'];

    public function key(): string
    {
        return 'ledger_revenue_agreement';
    }

    public function title(): array
    {
        return self::said('Revenue in the ledger agrees with sales invoiced', 'اتفاق إيرادات دفتر الأستاذ مع المبيعات المفوترة');
    }

    public function method(): array
    {
        return self::said(
            'For each month, postings to accounts Odoo types as income are compared with posted sales invoices less credit notes, before tax, in the company\'s currency and by accounting date. A month that differs by more than one unit of the smallest coin is reported with both figures and what makes up the difference.',
            'تُقارَن في كل شهر الترحيلات إلى الحسابات التي يصنّفها أودو إيراداتٍ بفواتير البيع المُرحَّلة مطروحاً منها الإشعارات الدائنة، قبل الضريبة وبعملة الشركة وحسب التاريخ المحاسبي. ويُذكَر الشهر الذي يزيد فرقه على وحدة واحدة من أصغر فئة نقدية، مع الرقمين ومكوّنات الفرق.',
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
            'Read the journal entries of that month on the revenue accounts in Odoo. A deferral or an accrual explains itself; an entry without a document needs one, and an invoice posted to the wrong account needs correcting there.',
            'اقرأ قيود ذلك الشهر على حسابات الإيرادات في أودو. فالتأجيل أو الاستحقاق يفسر نفسه، والقيد الذي لا مستند له يحتاج إلى مستند، والفاتورة المُرحَّلة إلى حساب خاطئ تُصحَّح هناك.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_PROFIT;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('ledger_lines', 'invoices')) {
            return self::unread(
                'The ledger and the invoices are both needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى دفتر الأستاذ والفواتير معاً، ولم يُزامَن أحدهما قط.',
            );
        }

        $months = $this->months($books);

        if ($months === []) {
            return self::nothing(
                'No sale was invoiced and no revenue was posted in this period.',
                'لم تُفوتَر أي مبيعات ولم تُرحَّل أي إيرادات في هذه الفترة.',
            );
        }

        $unit = $books->smallestUnit();
        $ledger = $invoiced = BigDecimal::zero();
        $apart = [];

        foreach ($months as $month) {
            $ledger = $ledger->plus($month->ledger);
            $invoiced = $invoiced->plus($month->invoiced);
            $difference = BigDecimal::of($month->ledger)->minus($month->invoiced);
            $month->difference = (string) $difference;

            if ($difference->abs()->isGreaterThan($unit)) {
                $apart[] = $month;
            }
        }

        return (new Suspects($books))
            ->addListed('revenue_differs_from_sales', 'month', self::said(
                'Revenue in the ledger and sales invoiced differ for this month.',
                'تختلف إيرادات دفتر الأستاذ عن المبيعات المفوترة في هذا الشهر.',
            ), array_map(static fn (object $month): object => (object) [
                'reference' => $month->month,
                'on_date' => $month->last_day,
                'amount' => $month->difference,
                'currency' => $books->currency,
                'found' => $month,
            ], $apart), static fn (object $row): array => ['values' => [
                Fact::money('Revenue in the ledger', 'الإيرادات في دفتر الأستاذ', $row->found->ledger, $books->currency),
                Fact::money('Sales invoiced', 'المبيعات المفوترة', $row->found->invoiced, $books->currency),
                Fact::money('Difference', 'الفرق', $row->found->difference, $books->currency),
                Fact::money('Posted to revenue by entries that are not invoices', 'رُحِّل إلى الإيرادات بقيود ليست فواتير', $row->found->by_entries, $books->currency),
                Fact::money('Invoiced to accounts that are not revenue', 'فُوتِر على حسابات ليست إيرادات', $row->found->elsewhere, $books->currency),
            ]])
            ->result(count($months), [
                'months_compared' => count($months),
                'ledger_revenue' => (string) $ledger,
                'invoiced_sales' => (string) $invoiced,
                'difference' => (string) $ledger->minus($invoiced),
                'currency' => $books->currency,
                ...FigureTable::of('Each month', 'كل شهر', $books->currency, [
                    FigureTable::month(),
                    ['ledger', 'Revenue in the ledger', 'الإيرادات في دفتر الأستاذ'],
                    ['invoiced', 'Sales invoiced', 'المبيعات المفوترة'],
                    ['difference', 'Difference', 'الفرق'],
                ], array_map(static fn (object $month): array => (array) $month, $months)),
            ]);
    }

    /** @return list<object> every month with a figure on either side */
    private function months(CompanyBooks $books): array
    {
        $sales = "'".implode("', '", self::SALES)."'";

        $ledger = $books->during($books->table('accounting_entry_lines', 'l'), 'l.date')
            ->where('l.move_state', 'posted')
            ->where('l.account_type', self::REVENUE)
            ->groupByRaw('1')
            ->selectRaw("to_char(l.date, 'YYYY-MM') as month, -sum(l.balance::numeric) as ledger")
            ->selectRaw("-coalesce(sum(l.balance::numeric) filter (where coalesce(l.move_type, 'entry') not in ({$sales})), 0) as by_entries");

        $invoiced = $books->during($books->table('invoices', 'i'), 'i.date')
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', self::SALES)
            ->groupByRaw('1')
            ->selectRaw("to_char(i.date, 'YYYY-MM') as month, sum(i.amount_untaxed_signed::numeric) as invoiced");

        return DB::query()->fromSub($ledger, 'g')
            ->joinSub($invoiced, 's', 's.month', '=', 'g.month', 'full')
            ->selectRaw('coalesce(g.month, s.month) as month, coalesce(g.ledger, 0) as ledger, coalesce(s.invoiced, 0) as invoiced')
            ->selectRaw('coalesce(g.by_entries, 0) as by_entries, coalesce(s.invoiced, 0) - (coalesce(g.ledger, 0) - coalesce(g.by_entries, 0)) as elsewhere')
            ->selectRaw("(to_date(coalesce(g.month, s.month), 'YYYY-MM') + interval '1 month' - interval '1 day')::date as last_day")
            ->orderByRaw('1')
            ->get()->all();
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Business\AccountRoles;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use Brick\Math\BigDecimal;

/**
 * The value of the goods in the warehouse beside the value the ledger carries for them.
 *
 * The stock table is a photograph of today, taken again at every synchronisation, so the question
 * can be asked about today and about no other day. A period that has ended gets no answer.
 */
final class StockAgainstBooks extends CompanyCheck
{
    public function key(): string
    {
        return 'stock_against_books';
    }

    public function title(): array
    {
        return self::said('Stock agrees with the ledger', 'اتفاق المخزون مع دفتر الأستاذ');
    }

    public function method(): array
    {
        return self::said(
            'The value Odoo records on the goods held now, added up over the company\'s own locations, is compared with the balance of the accounts the company has named as stock valuation on the same day. One unit of the smallest coin is allowed for each stock line. Only today can be compared, because no earlier count is kept.',
            'تُقارَن القيمة التي يسجّلها أودو على البضاعة الموجودة الآن، مجموعةً على مواقع الشركة نفسها، برصيد الحسابات التي سمّتها الشركة لتقييم المخزون في اليوم نفسه. ويُسمَح لكل سطر مخزون بوحدة واحدة من أصغر فئة نقدية. ولا تمكن المقارنة إلا لليوم لأن أي جرد سابق غير محفوظ.',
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
            'Run the inventory valuation report in Odoo for today and compare it with the stock account line by line. Entries typed into that account by hand, and products whose valuation is not automatic, are the usual causes.',
            'شغّل تقرير تقييم المخزون في أودو لليوم وقارنه بحساب المخزون سطراً سطراً. وأكثر الأسباب شيوعاً قيود أُدخلت في ذلك الحساب يدوياً، ومنتجات تقييمها غير آلي.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::INVENTORY_VIEW_VALUATION;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('quants', 'ledger_lines')) {
            return self::unread(
                'Stock and the ledger are both needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى المخزون ودفتر الأستاذ معاً، ولم يُزامَن أحدهما قط.',
            );
        }

        if (! $books->hasAccountsFor(AccountRoles::STOCK_VALUATION)) {
            return CheckResult::notChecked(self::said(
                'No account has been named as the stock valuation account, so there is no balance to compare the stock with.',
                'لم يُسمَّ أي حساب على أنه لتقييم المخزون، فلا يوجد رصيد يُقارَن به المخزون.',
            ), CheckResult::ACCOUNTS_NOT_NAMED);
        }

        $held = $books->table('inventory_balances', 'q')
            ->whereIn('q.location_usage', ['internal', 'transit'])
            ->whereRaw('q.quantity::numeric <> 0');
        $stock = (clone $held)
            ->selectRaw('count(*) as lines, count(*) filter (where q.value is null) as unvalued')
            ->selectRaw('coalesce(sum(q.value::numeric), 0) as value, count(distinct q.currency_code) as currencies')
            ->selectRaw('max('.BusinessTime::localDate('q.synced_at').') as counted_on')
            ->first();

        if ((int) $stock->lines === 0) {
            return self::nothing('The company holds no stock.', 'لا تحمل الشركة أي مخزون.');
        }

        if ($books->to() < (string) $stock->counted_on) {
            return CheckResult::notChecked(self::said(
                'This copy holds the stock as it is now and no earlier count, so a period that has ended cannot be compared with its books.',
                'تحمل هذه النسخة المخزون كما هو الآن ولا تحمل جرداً أسبق، فلا يمكن مقارنة فترة انتهت بدفاترها.',
            ), CheckResult::OUTSIDE_COVERAGE);
        }

        if ((int) $stock->unvalued > 0) {
            return CheckResult::notChecked(self::said(
                'Odoo gave no value for some of the stock lines, so what the rest add up to is not the value of the stock.',
                'لم يعطِ أودو قيمة لبعض سطور المخزون، فمجموع الباقي ليس قيمة المخزون.',
            ), CheckResult::SOURCE_NOT_HELD, ['stock_lines' => (int) $stock->lines, 'stock_lines_without_a_value' => (int) $stock->unvalued]);
        }

        $ledger = (string) $books->linesOn(AccountRoles::STOCK_VALUATION)
            ->where('l.date', '<=', (string) $stock->counted_on)
            ->selectRaw('coalesce(sum(l.balance::numeric), 0) as balance')
            ->value('balance');
        $difference = BigDecimal::of((string) $stock->value)->minus($ledger);
        $allowed = BigDecimal::of($books->smallestUnit())->multipliedBy((int) $stock->lines);
        $apart = $difference->abs()->isGreaterThan($allowed);

        return (new Suspects($books))
            ->addListed('stock_differs_from_ledger', 'company', self::said(
                'The goods held and the stock account do not come to the same value.',
                'لا تتفق قيمة البضاعة الموجودة مع حساب المخزون.',
            ), $apart ? [(object) [
                'reference' => 'company',
                'on_date' => (string) $stock->counted_on,
                'amount' => (string) $difference,
                'currency' => $books->currency,
            ]] : [], static fn (): array => [
                'reference' => '',
                'values' => [
                    Fact::money('Value of the goods held', 'قيمة البضاعة الموجودة', (string) $stock->value, $books->currency),
                    Fact::money('Balance of the stock account', 'رصيد حساب المخزون', $ledger, $books->currency),
                    Fact::money('Difference', 'الفرق', (string) $difference, $books->currency),
                ],
            ])
            ->result((int) $stock->lines, [
                'stock_lines_examined' => (int) $stock->lines,
                'stock_value' => (string) $stock->value,
                'ledger_balance' => $ledger,
                'difference' => (string) $difference,
                'currency' => $books->currency,
            ]);
    }
}

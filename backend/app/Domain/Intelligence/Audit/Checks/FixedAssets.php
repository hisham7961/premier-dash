<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Business\AccountRoles;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\AccountingEntryLine;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Fixed assets: is there paper behind what was added, and is any of it wearing out in the books?
 *
 * Odoo types both kinds of account itself, so nothing here waits for a classification. The register
 * of the assets one by one is not copied, so useful lives and rates are not judged at all.
 */
final class FixedAssets extends CompanyCheck
{
    private const YEAR = 12;

    public function key(): string
    {
        return 'fixed_assets';
    }

    public function title(): array
    {
        return self::said('Fixed assets and their depreciation', 'الأصول الثابتة وإهلاكها');
    }

    public function method(): array
    {
        return self::said(
            'Accounts Odoo types as fixed assets are read with the depreciation posted beside them. An amount added by a journal entry instead of a supplier\'s bill is reported. So is a company that has carried fixed assets for more than '.self::YEAR.' months without any depreciation in the last '.self::YEAR.', and one that posts depreciation while it carries no asset.',
            'تُقرأ الحسابات التي يصنّفها أودو أصولاً ثابتة مع الإهلاك المُرحَّل بجوارها. ويُذكَر كل مبلغ أضيف بقيد لا بفاتورة مورّد. وتُذكَر كذلك الشركة التي تحمل أصولاً ثابتة منذ أكثر من '.self::YEAR.' شهراً دون أي إهلاك في آخر '.self::YEAR.' شهراً، والشركة التي ترحّل إهلاكاً وهي لا تحمل أصلاً.',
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
            'Keep the purchase document with every addition. Post the depreciation that is missing from the asset itself in Odoo, unless what is carried does not wear out, such as land, in which case note that beside it.',
            'احفظ مستند الشراء مع كل إضافة. ورحِّل الإهلاك الناقص من الأصل نفسه في أودو، ما لم يكن المحمول مما لا يَبلى كالأرض، فدوِّن ذلك بجواره.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_PROFIT;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('ledger_lines', 'accounts')) {
            return self::unread(
                'The ledger or its chart of accounts has never been synchronised, so fixed assets cannot be read.',
                'لم يُزامَن دفتر الأستاذ أو دليل حساباته قط، فلا يمكن قراءة الأصول الثابتة.',
            );
        }

        $assets = $books->table('accounting_entry_lines', 'l')->where('l.move_state', 'posted')
            ->where('l.account_type', 'asset_fixed')->where('l.date', '<=', $books->to());
        $wear = $books->table('accounting_entry_lines', 'l')->where('l.move_state', 'posted')
            ->whereRaw(AccountingEntryLine::kindSql('l').' = ?', [AccountingEntryLine::DEPRECIATION_TYPE])->where('l.date', '<=', $books->to());

        $carried = (clone $assets)->selectRaw('count(*) as lines, coalesce(sum(l.balance::numeric), 0) as balance, min(l.date) as since')->first();
        $yearAgo = CarbonImmutable::parse($books->to())->subMonthsNoOverflow(self::YEAR)->toDateString();
        $worn = (clone $wear)->where('l.date', '>', $yearAgo)->exists();
        $posted = $books->during(clone $wear, 'l.date')
            ->selectRaw('count(*) as lines, coalesce(sum(l.balance::numeric), 0) as total, max(l.date) as last')->first();

        if ((int) $carried->lines === 0 && (int) $posted->lines === 0) {
            return self::nothing(
                'The books carry no fixed asset and no depreciation up to the end of this period.',
                'لا تحمل الدفاتر أصلاً ثابتاً ولا إهلاكاً حتى نهاية هذه الفترة.',
            );
        }

        $additions = $books->during(clone $assets, 'l.date')
            ->whereRaw('l.debit::numeric > 0')
            ->whereNotExists(static fn (Builder $query): Builder => $query->selectRaw('1')
                ->from('account_roles as given')
                ->whereColumn('given.accounting_account_id', 'l.accounting_account_id')
                ->where('given.role', AccountRoles::ACCUMULATED_DEPRECIATION));
        $undepreciated = ! $worn && BigDecimal::of($carried->balance)->isPositive() && (string) $carried->since <= $yearAgo;
        $unexplained = (int) $posted->lines > 0 && ! BigDecimal::of($carried->balance)->isPositive();
        $whole = static fn (string $amount, string $date): object => (object) [
            'reference' => 'company', 'on_date' => $date, 'amount' => $amount, 'currency' => $books->currency,
        ];

        return (new Suspects($books))
            ->add('added_without_a_bill', 'entry', self::said(
                'This entry adds to fixed assets and is not a supplier\'s bill.',
                'يضيف هذا القيد إلى الأصول الثابتة وهو ليس فاتورة مورّد.',
            ), (clone $additions)->whereRaw("coalesce(l.move_type, 'entry') = 'entry'")
                ->groupBy('l.move_odoo_id', 'l.company_currency_code')
                ->selectRaw("l.move_odoo_id as odoo_id, coalesce(max(l.move_name), '') as reference, max(l.date) as on_date")
                ->selectRaw("sum(l.debit::numeric) as amount, l.company_currency_code as currency, string_agg(distinct l.account_code, ', ') as accounts"),
                static fn (object $row): array => ['values' => [Fact::text('Account', 'الحساب', $row->accounts)]])
            ->addListed('carried_without_depreciation', 'company', self::said(
                'Fixed assets are carried and nothing has been depreciated in '.self::YEAR.' months.',
                'تُحمَل أصول ثابتة ولم يُسجَّل أي إهلاك منذ '.self::YEAR.' شهراً.',
            ), $undepreciated ? [$whole((string) $carried->balance, $books->to())] : [], static fn (object $row): array => [
                'reference' => '',
                'values' => [
                    Fact::money('Carried at', 'القيمة المحمولة', $row->amount, $books->currency),
                    Fact::date('Since', 'منذ', $carried->since),
                ],
            ])
            ->addListed('depreciation_without_an_asset', 'company', self::said(
                'Depreciation was posted and the books carry no fixed asset for it.',
                'رُحِّل إهلاك ولا تحمل الدفاتر أصلاً ثابتاً يقابله.',
            ), $unexplained ? [$whole((string) $posted->total, (string) $posted->last)] : [], static fn (object $row): array => [
                'reference' => '',
                'values' => [Fact::money('Depreciation posted', 'الإهلاك المُرحَّل', $row->amount, $books->currency)],
            ])
            ->result((int) $carried->lines + (int) $posted->lines, [
                'asset_lines_examined' => (int) $carried->lines,
                'depreciation_lines_examined' => (int) $posted->lines,
            ], [self::leftOut(
                true,
                'The list of assets one by one is not copied from Odoo, so the useful life and the rate of each are not judged.',
                'لا تُنسَخ قائمة الأصول أصلاً أصلاً من أودو، فلا يُحكَم على العمر الإنتاجي لكل منها ولا على نسبة إهلاكه.',
            )]);
    }
}

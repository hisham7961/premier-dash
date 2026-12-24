<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Business\AccountRoles;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\NamesSensitiveEntries;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use Illuminate\Database\Query\Builder;

/**
 * Money that went between the business and the people who own it.
 *
 * Nothing here is wrong by itself. The movements are listed because a year later nobody remembers
 * which transfer was a salary, a loan or a private purchase, and the tax treatment of each differs.
 */
final class OwnerMovements extends CompanyCheck implements NamesSensitiveEntries
{
    public function key(): string
    {
        return 'owner_movements';
    }

    public function title(): array
    {
        return self::said('Movements with owners and partners', 'حركات مع الملّاك والشركاء');
    }

    public function method(): array
    {
        return self::said(
            'Postings of the period to the accounts the company has named as owners\' capital, current accounts and drawings are listed one entry at a time, as money that came into the business or went out of it. An entry between two such accounts moves nothing and is left out. Postings to equity accounts nobody has named are listed apart.',
            'تُسرَد ترحيلات المدة إلى الحسابات التي سمّتها الشركة رأسَ مال للملّاك أو حسابات جارية لهم أو مسحوبات، قيداً قيداً، على أنها مال دخل الشركة أو خرج منها. ويُستبعد القيد بين حسابين منها لأنه لا ينقل شيئاً. وتُسرَد على حدة الترحيلات إلى حسابات حقوق ملكية لم يسمّها أحد.',
        );
    }

    public function severity(): string
    {
        return Insight::INFORMATIONAL;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Keep with each movement what it was: capital, a loan, a repayment, a salary or a private expense. Where the entry names nobody, add the owner or partner to it in Odoo.',
            'احفظ مع كل حركة ما كانت عليه: رأس مال أو قرضاً أو سداداً أو راتباً أو مصروفاً خاصاً. وحيث لا يسمّي القيد أحداً فأضف إليه المالك أو الشريك في أودو.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::LEGAL_VIEW_SENSITIVE_PARTIES;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('ledger_lines', 'accounts')) {
            return self::unread(
                'The ledger or its chart of accounts has never been synchronised, so movements with owners cannot be read.',
                'لم يُزامَن دفتر الأستاذ أو دليل حساباته قط، فلا يمكن قراءة الحركات مع الملّاك.',
            );
        }

        $named = $books->hasAccountsFor(...AccountRoles::OF_OWNERS);
        $equity = $books->during($books->table('accounting_entry_lines', 'l'), 'l.date')
            ->where('l.move_state', 'posted')
            ->where('l.account_type', 'equity')
            ->whereNotExists(static fn (Builder $query): Builder => $query->selectRaw('1')
                ->from('account_roles as given')->whereColumn('given.accounting_account_id', 'l.accounting_account_id'));
        $unnamed = (clone $equity)->distinct()->count('l.move_odoo_id');

        if (! $named && $unnamed === 0) {
            return CheckResult::notChecked(self::said(
                'No account has been named as an owner\'s or a partner\'s, so a movement with one of them cannot be told from any other posting.',
                'لم يُسمَّ أي حساب على أنه لمالك أو شريك، فلا يمكن تمييز الحركة معهم من أي ترحيل آخر.',
            ), CheckResult::ACCOUNTS_NOT_NAMED);
        }

        $lines = $books->during($books->linesOn(...AccountRoles::OF_OWNERS), 'l.date');
        $examined = (clone $lines)->distinct()->count('l.move_odoo_id') + $unnamed;
        $entries = self::byEntry($lines);

        if ($examined === 0) {
            return self::nothing(
                'Nothing was posted to the owners\' and partners\' accounts in this period.',
                'لم يُرحَّل شيء إلى حسابات الملّاك والشركاء في هذه الفترة.',
            );
        }

        return (new Suspects($books))
            ->add('received_from_owners', 'entry', self::said(
                'This entry brought money or value into the business from an owner or a partner.',
                'أدخل هذا القيد إلى الشركة مالاً أو قيمة من مالك أو شريك.',
            ), self::rows((clone $entries)->havingRaw('sum(l.balance::numeric) < 0'), $books), self::describe())
            ->add('paid_to_owners', 'entry', self::said(
                'This entry took money or value out of the business to an owner or a partner.',
                'أخرج هذا القيد من الشركة مالاً أو قيمة إلى مالك أو شريك.',
            ), self::rows((clone $entries)->havingRaw('sum(l.balance::numeric) > 0'), $books), self::describe())
            ->add('equity_account_without_a_role', 'entry', self::said(
                'This entry changes equity through an account nobody has said the purpose of.',
                'يغيّر هذا القيد حقوق الملكية عبر حساب لم يبيّن أحد غرضه.',
            ), self::rows(self::byEntry($equity)->havingRaw('sum(l.balance::numeric) <> 0'), $books), self::describe())
            ->result($examined, ['entries_examined' => $examined], [
                self::leftOut(
                    ! $named,
                    'No account has been named as an owner\'s or a partner\'s, so only equity accounts were read.',
                    'لم يُسمَّ أي حساب على أنه لمالك أو شريك، فلم تُقرأ إلا حسابات حقوق الملكية.',
                ),
            ]);
    }

    /** One row per entry: it may touch the same owner's account twice, and only the net moved. */
    public static function byEntry(Builder $lines): Builder
    {
        return $lines->groupBy('l.move_odoo_id', 'l.company_currency_code');
    }

    /** The names a condition reads, with the document or payment behind the entry where there is one. */
    public static function rows(Builder $entries, CompanyBooks $books): Builder
    {
        return $entries
            ->selectRaw('l.move_odoo_id as odoo_id, max(l.invoice_id) as invoice_id, coalesce(max(l.move_name), \'\') as reference, max(l.date) as on_date')
            ->selectRaw('sum(l.balance::numeric) as amount, l.company_currency_code as currency')
            ->selectRaw('case when count(distinct l.partner_odoo_id) = 1 then max(l.partner_odoo_id) end as party_odoo_id')
            ->selectRaw("string_agg(distinct l.account_code, ', ') as accounts")
            ->selectSub($books->table('payments', 'p')->whereColumn('p.move_odoo_id', 'l.move_odoo_id')->selectRaw('min(p.id)'), 'payment_id');
    }

    public static function describe(): \Closure
    {
        return static fn (object $row): array => [
            'values' => [
                Fact::text('Account', 'الحساب', $row->accounts),
                // Who it was is resolved for a reader who may see it. That nobody is named is a fact
                // about the entry, and the one worth acting on.
                ...($row->party_odoo_id !== null ? [] : [
                    Fact::words('Party on the entry', 'الطرف في القيد', 'None, or more than one', 'لا يوجد، أو أكثر من طرف'),
                ]),
            ],
            'link' => $row->payment_id !== null ? Link::payment($row->payment_id) : Link::invoice($row->invoice_id),
        ];
    }
}

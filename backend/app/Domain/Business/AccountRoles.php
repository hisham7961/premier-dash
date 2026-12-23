<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Models\AccountingAccount;
use App\Models\AccountRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;

/**
 * Which accounts belong to the owners, the lenders, next year and the warehouse.
 *
 * Every other classification in this application starts from the account type Odoo gives. These
 * have none: a partner's current account and a bank loan are both a current liability. So nothing
 * is discovered and nothing is suggested from a name; an account has a role once a person gives it
 * one, and until then a question that depends on it goes unanswered rather than answered wrongly.
 */
final class AccountRoles
{
    public const OWNER_CAPITAL = 'owner_capital';

    public const OWNER_CURRENT_ACCOUNT = 'owner_current_account';

    public const OWNER_DRAWINGS = 'owner_drawings';

    public const DIVIDENDS = 'dividends';

    public const LOAN_RECEIVED = 'loan_received';

    public const LOAN_GIVEN = 'loan_given';

    public const LOAN_INTEREST = 'loan_interest';

    public const DEFERRED_REVENUE = 'deferred_revenue';

    public const STOCK_VALUATION = 'stock_valuation';

    public const ACCUMULATED_DEPRECIATION = 'accumulated_depreciation';

    /** @var list<string> */
    public const OF_OWNERS = [self::OWNER_CAPITAL, self::OWNER_CURRENT_ACCOUNT, self::OWNER_DRAWINGS];

    /** @var list<string> */
    public const OF_LOANS_AND_DISTRIBUTIONS = [self::LOAN_RECEIVED, self::LOAN_GIVEN, self::LOAN_INTEREST, self::DIVIDENDS];

    /** What Odoo's own type already names: trade debtors, trade creditors, cash. No role is any of them. */
    private const ALREADY_SAID = ['asset_receivable', 'asset_cash', 'liability_payable'];

    /**
     * `groups` are the parts of the chart the role can sit in, in Odoo's own words. A loan received
     * on an income account is a slip of the hand, and it is refused instead of recorded.
     *
     * @return array<string, array{label: string, label_ar: string, description: string, description_ar: string, groups: list<string>}>
     */
    public static function catalogue(): array
    {
        return [
            self::OWNER_CAPITAL => [
                'label' => 'Owners\' capital', 'label_ar' => 'رأس مال الملّاك',
                'description' => 'What the owners have paid in as capital.',
                'description_ar' => 'ما دفعه الملّاك رأسَ مال للشركة.',
                'groups' => ['equity'],
            ],
            self::OWNER_CURRENT_ACCOUNT => [
                'label' => 'Owner or partner current account', 'label_ar' => 'الحساب الجاري لمالك أو شريك',
                'description' => 'What the company and one of its owners or partners owe each other from day to day.',
                'description_ar' => 'ما بين الشركة وأحد ملّاكها أو شركائها من مبالغ متبادلة في التعامل اليومي.',
                'groups' => ['asset', 'liability', 'equity'],
            ],
            self::OWNER_DRAWINGS => [
                'label' => 'Owner drawings', 'label_ar' => 'مسحوبات المالك',
                'description' => 'What an owner has taken out for private use.',
                'description_ar' => 'ما سحبه المالك لاستعماله الخاص.',
                'groups' => ['asset', 'equity'],
            ],
            self::DIVIDENDS => [
                'label' => 'Dividends', 'label_ar' => 'توزيعات الأرباح',
                'description' => 'Profit distributed, or declared and not yet paid.',
                'description_ar' => 'أرباح وُزّعت، أو أُعلن توزيعها ولم تُدفع بعد.',
                'groups' => ['liability', 'equity'],
            ],
            self::LOAN_RECEIVED => [
                'label' => 'Loan received', 'label_ar' => 'قرض مستلَم',
                'description' => 'What the company owes a bank or another lender.',
                'description_ar' => 'ما على الشركة لبنك أو لمُقرض آخر.',
                'groups' => ['liability'],
            ],
            self::LOAN_GIVEN => [
                'label' => 'Loan given', 'label_ar' => 'قرض ممنوح',
                'description' => 'What the company has lent, to staff or to another business.',
                'description_ar' => 'ما أقرضته الشركة لموظف أو لمنشأة أخرى.',
                'groups' => ['asset'],
            ],
            self::LOAN_INTEREST => [
                'label' => 'Loan interest', 'label_ar' => 'فوائد القروض',
                'description' => 'Interest paid or earned on a loan.',
                'description_ar' => 'الفوائد المدفوعة أو المكتسبة عن قرض.',
                'groups' => ['expense', 'income'],
            ],
            self::DEFERRED_REVENUE => [
                'label' => 'Deferred revenue', 'label_ar' => 'إيرادات مؤجلة',
                'description' => 'Invoiced or collected for work that is still to be done.',
                'description_ar' => 'ما فُوتِر أو حُصِّل عن عمل لم يُنجَز بعد.',
                'groups' => ['liability'],
            ],
            self::STOCK_VALUATION => [
                'label' => 'Stock valuation', 'label_ar' => 'تقييم المخزون',
                'description' => 'The value of the goods in the warehouse.',
                'description_ar' => 'قيمة البضاعة الموجودة في المستودع.',
                'groups' => ['asset'],
            ],
            self::ACCUMULATED_DEPRECIATION => [
                'label' => 'Accumulated depreciation', 'label_ar' => 'مجمع الإهلاك',
                'description' => 'Depreciation recorded so far, held against the assets themselves.',
                'description_ar' => 'ما سُجِّل من إهلاك حتى الآن مقابل الأصول نفسها.',
                'groups' => ['asset'],
            ],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    /**
     * Give an account a role, or take it back with null.
     *
     * The account must belong to the company, for the reason the expense categories give: a company
     * id and an account id joined by nothing is how one company comes to describe another's books.
     */
    public static function assign(Company $company, AccountingAccount $account, ?string $role, ?User $by = null, ?string $note = null): ?AccountRole
    {
        if ((int) $account->company_id !== (int) $company->id
            || (int) $account->odoo_connection_id !== (int) $company->odoo_connection_id) {
            throw new InvalidArgumentException('That account belongs to another company.');
        }

        // Unscoped: this is a setting, and a setting belongs to the company named and not to the
        // companies currently on the reader's screen. The ownership check above is the stronger one.
        $roles = AccountRole::query()->withoutGlobalScopes();

        if ($role === null) {
            $roles->where('accounting_account_id', $account->id)->delete();

            return null;
        }

        if (! self::fits($role, $account)) {
            throw new InvalidArgumentException("An account in the group `{$account->internal_group}` cannot be `{$role}`.");
        }

        return $roles->updateOrCreate(
            ['accounting_account_id' => $account->id],
            ['company_id' => $company->id, 'role' => $role, 'assigned_by_user_id' => $by?->id, 'note' => $note],
        );
    }

    /** Can this role sit in the part of the chart where Odoo keeps this account? */
    public static function fits(string $role, AccountingAccount $account): bool
    {
        return in_array($account->internal_group, self::catalogue()[$role]['groups'] ?? [], true)
            && ! in_array($account->account_type, self::ALREADY_SAID, true);
    }

    /** The role an account has, or null while nobody has given it one. */
    public static function of(AccountingAccount $account): ?string
    {
        return AccountRole::query()->withoutGlobalScopes()->where('accounting_account_id', $account->id)->value('role');
    }

    /**
     * The accounts of a company that some role could sit on, with the one each has.
     *
     * @return array<int, array{role: ?string, code: ?string, name: ?string, group: string, note: ?string}>
     */
    public static function forCompany(Company $company): array
    {
        $given = AccountRole::query()->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->get()->keyBy('accounting_account_id');

        return AccountingAccount::query()->withoutGlobalScopes()
            ->where('odoo_connection_id', $company->odoo_connection_id)
            ->where('company_id', $company->id)
            ->whereIn('internal_group', array_values(array_unique(array_merge(...array_column(self::catalogue(), 'groups')))))
            // An account without a kind is not one of those, and `NOT IN` alone would leave it out.
            ->where(static fn ($either) => $either->whereNull('account_type')->orWhereNotIn('account_type', self::ALREADY_SAID))
            ->orderBy('code')->orderBy('id')
            ->get()
            ->mapWithKeys(static fn (AccountingAccount $account): array => [(int) $account->id => [
                'role' => $given->get($account->id)?->role,
                'code' => $account->code,
                'name' => $account->name,
                'group' => (string) $account->internal_group,
                'note' => $given->get($account->id)?->note,
            ]])
            ->all();
    }

    /**
     * Keep the ledger lines whose account has one of these roles, and bring the role along.
     *
     * Joined on the account alone. A chart two companies share is copied once, so the account a
     * line points at may belong to the sister company, and the role is the account's either way.
     *
     * @param  string  $line  the alias of `accounting_entry_lines`
     */
    public static function join(Builder $query, string $line, string $as, string ...$roles): Builder
    {
        return $query->join('account_roles as '.$as, static fn ($join) => $join
            ->on($as.'.accounting_account_id', '=', $line.'.accounting_account_id')
            ->whereIn($as.'.role', $roles));
    }
}

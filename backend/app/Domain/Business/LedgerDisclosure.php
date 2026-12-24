<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\AccountingEntryLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which lines of the general ledger a reader may open, and what is said of the others.
 *
 * A list of journal lines is the widest disclosure in this application: payroll, bank balances, tax,
 * loans and the owners' own accounts all stand in it. So a list is narrowed by permission and not
 * merely opened by one, and this is the only place that says which permission a line costs. The lists,
 * the statements, the files, the audit of the books and the group's figures all ask here.
 *
 * ## One line, one kind
 *
 * A line is of exactly one kind, the first in {@see self::kinds()} it answers to. A loan's interest is
 * an owners-and-loans line before it is an expense, and a tax posted to an expense account is a tax
 * line before it is one. Whoever holds the permission for expenses therefore does not come to either
 * by the way.
 *
 * | Kind | Which lines | Permission |
 * |---|---|---|
 * | `owners` | equity, and accounts named as an owner's, a dividend's or a loan's | `finance.view_sensitive_accounts` |
 * | `tax` | tax lines, and every other line on an account that ever carried one | `finance.view_tax_journals` |
 * | `stock` | accounts named as stock valuation | `finance.view_stock_journals` |
 * | `payroll` | expense accounts classified as payroll | `finance.view_payroll_expenses` |
 * | `cost_of_sales` | the account types Odoo gives the cost of revenue | `finance.view_cost_of_sales` |
 * | `expenses` | every other expense | `finance.view_expenses` |
 * | `income` | income | `finance.view_profit` |
 * | `receivables`, `payables`, `bank` | Odoo's own types for the three | their three permissions |
 *
 * Income sits behind profit: a reader of expenses and income line by line can subtract one from the
 * other, and that difference is what `finance.view_profit` guards.
 *
 * Payroll, stock and loans come from what the company said about its accounts, because Odoo has no type
 * for them. The protection of payroll is worth as much as that mapping: an account nobody classified
 * stays among the expenses. A stock or loan account nobody named is of no kind.
 *
 * ## What is of no kind
 *
 * Fixed and other assets, other liabilities and whatever nobody has named could be of any kind: a loan
 * nobody named as one looks like any other liability. No single permission opens them, and whoever holds
 * the permission of every kind for the company of the line does, because nothing it could turn out to be
 * is closed to them. For everybody else they are counted as {@see self::UNCLASSIFIED}, so a list says
 * that they are there.
 *
 * An account of the balance sheet that nobody has looked at for taxes yet is of no kind either
 * ({@see AccountsThatCarryTax}): it may turn out to be a tax account.
 *
 * ## The company of the line
 *
 * An account two companies share is kept once, so what it is named as counts for both. The permission
 * is asked for the company of the line: whoever holds one for a single company sees the lines of that
 * company and not those of its sister on the same account.
 */
final class LedgerDisclosure
{
    /** What a line is called that is of no kind, because nobody has said what its account is. Open to whoever holds every kind. */
    public const UNCLASSIFIED = 'unclassified';

    /**
     * Segment id → its permission and its name, in the order the application lists them.
     *
     * @return array<string, array{permission: string, label: string, label_ar: string}>
     */
    public static function segments(): array
    {
        return [
            'expenses' => [
                'permission' => Permissions::FINANCE_VIEW_EXPENSES,
                'label' => 'Expenses',
                'label_ar' => 'المصروفات',
            ],
            'cost_of_sales' => [
                'permission' => Permissions::FINANCE_VIEW_COST_OF_SALES,
                'label' => 'Cost of sales',
                'label_ar' => 'تكلفة المبيعات',
            ],
            'payroll' => [
                'permission' => Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
                'label' => 'Payroll',
                'label_ar' => 'الرواتب والأجور',
            ],
            'income' => [
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'label' => 'Income',
                'label_ar' => 'الإيرادات',
            ],
            'receivables' => [
                'permission' => Permissions::FINANCE_VIEW_RECEIVABLES,
                'label' => 'Customer receivables',
                'label_ar' => 'ذمم العملاء المدينة',
            ],
            'payables' => [
                'permission' => Permissions::FINANCE_VIEW_PAYABLES,
                'label' => 'Supplier payables',
                'label_ar' => 'ذمم الموردين الدائنة',
            ],
            'bank' => [
                'permission' => Permissions::FINANCE_VIEW_BANK_BALANCES,
                'label' => 'Bank and cash',
                'label_ar' => 'البنوك والنقد',
            ],
            'tax' => [
                'permission' => Permissions::FINANCE_VIEW_TAX_JOURNALS,
                'label' => 'Tax',
                'label_ar' => 'الضريبة',
            ],
            'stock' => [
                'permission' => Permissions::FINANCE_VIEW_STOCK_JOURNALS,
                'label' => 'Stock valuation',
                'label_ar' => 'تقييم المخزون',
            ],
            'owners' => [
                'permission' => Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS,
                'label' => 'Owners and loans',
                'label_ar' => 'الملّاك والقروض',
            ],
        ];
    }

    /** @return array<string, array{label: string, label_ar: string}> what each part of the ledger is called, that of no kind last */
    public static function names(): array
    {
        return [...self::segments(), self::UNCLASSIFIED => ['label' => 'Accounts nobody has classified', 'label_ar' => 'حسابات لم يصنّفها أحد']];
    }

    /**
     * The segments this reader may list for everything the request is about, in the order above.
     *
     * Where several companies are in view this is what is open for all of them. For the lines of each
     * of them by itself there is {@see self::visibleByCompany()}.
     *
     * @return list<string>
     */
    public static function visibleTo(User $user): array
    {
        $open = [];

        foreach (self::segments() as $id => $segment) {
            if ($user->hasPermission($segment['permission'])) {
                $open[] = $id;
            }
        }

        return count($open) === count(self::segments()) ? [...$open, self::UNCLASSIFIED] : $open;
    }

    /**
     * For which of these companies this reader may open each segment. One that is open for none of them
     * is not in the answer. {@see self::UNCLASSIFIED} is among them for the companies every kind is open for.
     *
     * @param  list<int>  $companyIds
     * @return array<string, list<int>>
     */
    public static function visibleByCompany(User $user, array $companyIds): array
    {
        $open = [];
        $whole = $companyIds;

        foreach (self::segments() as $id => $segment) {
            $for = array_values(array_intersect($companyIds, CompanyAuthority::companyIdsHolding($user, $segment['permission'])));

            if ($for !== []) {
                $open[$id] = $for;
            }

            $whole = array_values(array_intersect($whole, $for));
        }

        return $whole === [] ? $open : [...$open, self::UNCLASSIFIED => $whole];
    }

    /**
     * The accounts of owners and of loans in one Odoo account, for a statement that names accounts and not lines.
     *
     * @return array<int, ?string> the code of each, by Odoo's own id
     */
    public static function accountsOfOwners(int $connectionId): array
    {
        return DB::table('accounting_accounts as account')->where('account.odoo_connection_id', $connectionId)
            ->where(static fn ($either) => $either->where('account.internal_group', 'equity')->orWhereExists(static fn ($named) => $named->selectRaw('1')
                ->from('account_roles as given')->whereColumn('given.accounting_account_id', 'account.id')
                ->whereIn('given.role', [...AccountRoles::OF_OWNERS, ...AccountRoles::OF_LOANS_AND_DISTRIBUTIONS])))
            ->pluck('account.code', 'account.odoo_id')->all();
    }

    /** Whether this reader may list any part of the ledger at all. */
    public static function allows(User $user): bool
    {
        return self::visibleTo($user) !== [];
    }

    /**
     * Narrow a ledger query to these segments, whichever company its lines are of.
     *
     * No segment at all gives no line. The caller refuses such a reader outright, because an empty list
     * and a refusal are different answers. All of them is every line there is, and nothing is asked of any.
     *
     * @param  list<string>  $segments  Segment ids, already checked against the reader.
     */
    public static function narrow(Builder $query, array $segments): Builder
    {
        $every = array_keys(self::names());
        $known = array_values(array_intersect($every, $segments));

        return match (true) {
            $known === [] => $query->whereRaw('1 = 0'),
            $known === $every => $query,
            default => $query->whereIn(DB::raw(self::kindOf($query->getModel()->getTable())), $known),
        };
    }

    /**
     * Narrow a ledger query to what is open for the company of each line.
     *
     * @param  array<string, list<int>>  $byCompany  as {@see self::visibleByCompany()} answers
     */
    public static function narrowByCompany(Builder $query, array $byCompany): Builder
    {
        $table = $query->getModel()->getTable();

        return $query->where(static function (Builder $either) use ($byCompany, $table): void {
            $either->whereRaw('1 = 0');

            foreach (self::sameFor($byCompany) as [$companies, $segments]) {
                $either->orWhere(static fn (Builder $of): Builder => self::narrow($of->whereIn($table.'.company_id', $companies), $segments));
            }
        });
    }

    /**
     * The first lines of a list, in its order, that are open for the company of each.
     *
     * Each company is asked for as many as the page reaches to, and the page is cut from those: a company
     * alone is read along the index of its days, all of them together are not. The answer is the query
     * for the lines of them all, which the caller puts in order and cuts as it would the whole list.
     *
     * @param  array<string, list<int>>  $byCompany  as {@see self::visibleByCompany()} answers
     * @param  \Closure(Builder): Builder  $order  puts a list in the order of the page
     * @param  int  $reach  how many lines there are up to the end of the page
     */
    public static function first(Builder $query, array $byCompany, \Closure $order, int $reach): Builder
    {
        $model = $query->getModel();
        $firsts = null;

        foreach (self::sameFor($byCompany) as [$companies, $segments]) {
            foreach ($companies as $company) {
                $of = $order(self::narrow((clone $query)->setEagerLoads([])->where($model->qualifyColumn('company_id'), $company), $segments))
                    ->select($model->getQualifiedKeyName())->limit($reach)->toBase();
                $one = DB::query()->fromSub($of, 'of_one');
                $firsts = $firsts === null ? $one : $firsts->unionAll($one);
            }
        }

        return $firsts === null
            ? $query->whereRaw('1 = 0')
            : $model->newQueryWithoutScopes()->setEagerLoads($query->getEagerLoads())->whereIn($model->getQualifiedKeyName(), $firsts);
    }

    /**
     * How many of these lines are of which kind and of which company, in one reading.
     *
     * What a reader is shown, how many that is and what is said to be missing are all taken from it, so the
     * three cannot come to differ. The lines are added up by account first, because all but the
     * taxes themselves are of the kind of their account.
     *
     * @return array<string, array<int, int>> kind → company → lines
     */
    public static function countedByKind(Builder $query): array
    {
        $table = $query->getModel()->getTable();
        $of = array_map(static fn (string $column): string => $table.'.'.$column, ['company_id', 'accounting_account_id', 'internal_group', 'account_type']);
        $byAccount = $query->toBase()
            ->reorder()
            ->select($of)
            ->selectRaw(self::isATax($table).' as is_a_tax, count(*) as lines')
            ->groupBy($of)
            ->groupByRaw('is_a_tax');
        $counted = [];

        foreach (DB::query()->fromSub($byAccount, 'line')
            ->selectRaw(self::asWords(self::kinds('line', 'line.is_a_tax')).' as kind, line.company_id as company, sum(line.lines) as lines')
            ->groupByRaw('1, 2')->get() as $row) {
            $counted[$row->kind ?? self::UNCLASSIFIED][(int) $row->company] = (int) $row->lines;
        }

        return $counted;
    }

    /**
     * How many of the counted lines these segments open.
     *
     * @param  array<string, array<int, int>>  $counted  as {@see self::countedByKind()} answers
     * @param  array<string, list<int>>  $byCompany  as {@see self::visibleByCompany()} answers
     */
    public static function openOf(array $counted, array $byCompany): int
    {
        $open = 0;

        foreach ($byCompany as $kind => $companies) {
            $open += array_sum(array_intersect_key($counted[$kind] ?? [], array_flip($companies)));
        }

        return $open;
    }

    /**
     * What of the counted lines stays closed: how many, by kind, and never what they say.
     *
     * @param  array<string, array<int, int>>  $counted  as {@see self::countedByKind()} answers
     * @param  array<string, list<int>>  $byCompany  as {@see self::visibleByCompany()} answers
     * @return list<array{segment: string, label: string, label_ar: string, lines: int}>
     */
    public static function withheldOf(array $counted, array $byCompany): array
    {
        $withheld = [];

        foreach (self::names() as $id => $segment) {
            $closed = array_sum(array_diff_key($counted[$id] ?? [], array_flip($byCompany[$id] ?? [])));

            if ($closed > 0) {
                $withheld[] = ['segment' => $id, 'label' => $segment['label'], 'label_ar' => $segment['label_ar'], 'lines' => $closed];
            }
        }

        return $withheld;
    }

    /**
     * What a page says beside a list some lines are missing from, in both languages, or null for a whole one.
     *
     * @param  list<array{segment: string, label: string, label_ar: string, lines: int}>  $withheld
     * @return array{en: string, ar: string}|null
     */
    public static function saidOfWithheld(array $withheld): ?array
    {
        if ($withheld === []) {
            return null;
        }

        $said = [];

        foreach (['en' => ['label', ', '], 'ar' => ['label_ar', '، ']] as $locale => [$label, $comma]) {
            $named = array_filter($withheld, static fn (array $one): bool => $one['segment'] !== self::UNCLASSIFIED);
            $unnamed = array_filter($withheld, static fn (array $one): bool => $one['segment'] === self::UNCLASSIFIED);
            $kinds = static fn (array $of): string => implode($comma, array_map(static fn (array $one): string => $one[$label].' ('.$one['lines'].')', $of));

            $said[$locale] = implode(' ', array_filter([
                (string) __('ledger.may_be_incomplete', ['lines' => array_sum(array_column($withheld, 'lines'))], $locale),
                $named === [] ? null : (string) __('ledger.withheld_kinds', ['kinds' => $kinds($named)], $locale),
                $unnamed === [] ? null : (string) __('ledger.withheld_unclassified', ['lines' => array_sum(array_column($unnamed, 'lines'))], $locale),
            ]));
        }

        return $said;
    }

    /**
     * The segment a line belongs to, as SQL over an alias of `accounting_entry_lines`, null for one of
     * no kind. Every reading of the ledger by kind is made from this, so none can come to differ.
     */
    public static function segmentOf(string $line): string
    {
        return self::asWords(self::kinds($line, self::isATax($line)));
    }

    /** @param  array<string, string>  $kinds  what makes a line one of each */
    private static function asWords(array $kinds): string
    {
        $when = '';

        foreach ($kinds as $segment => $condition) {
            $when .= " when {$condition} then ".($segment === self::UNCLASSIFIED ? 'null' : "'{$segment}'");
        }

        return "(case{$when} end)";
    }

    /**
     * Whether a line is itself a tax Odoo worked out on a document.
     *
     * Not asked of a line on an account that carries none ({@see AccountsThatCarryTax}). It is on every
     * other, and on one nobody has looked at yet.
     */
    private static function isATax(string $line): string
    {
        return "(({$line}.accounting_account_id in (select id from accounting_accounts where carries_tax is false)) is not true"
            ." and exists (select 1 from invoice_taxes as taxed where taxed.odoo_connection_id = {$line}.odoo_connection_id"
            ." and taxed.odoo_id = {$line}.odoo_id))";
    }

    /** The same with a name for a line of no kind, for a reading that has to say what such a line costs. */
    public static function kindOf(string $line): string
    {
        return 'coalesce('.self::segmentOf($line).", '".self::UNCLASSIFIED."')";
    }

    /** @return list<string> every permission a line of this kind costs: one of its own, and all of them for one of no kind */
    public static function permissionsFor(string $kind): array
    {
        $segments = self::segments();

        return isset($segments[$kind]) ? [$segments[$kind]['permission']] : array_column($segments, 'permission');
    }

    /** The kind an account is of by the role somebody gave it, or null where the role says nothing of who reads it. */
    public static function kindOfRole(string $role): ?string
    {
        return match (true) {
            in_array($role, [...AccountRoles::OF_OWNERS, ...AccountRoles::OF_LOANS_AND_DISTRIBUTIONS], true) => 'owners',
            $role === AccountRoles::STOCK_VALUATION => 'stock',
            default => null,
        };
    }

    /**
     * What makes a line one of each kind. The first that holds is the one it is.
     *
     * Written against `internal_group` and `account_type`, Odoo's own portable classification, and what
     * the company said about its accounts. Never against account codes, which mean a different thing in
     * every chart. A line without a type answers to none of the conditions on types. Nothing of a
     * request ever stands in here: every word in it is a constant.
     *
     * What rests on the account is asked as a set of accounts and not line by line: there are some hundred
     * of them and some million lines.
     *
     * @param  string  $isATax  what says that the line is itself a tax
     * @return array<string, string>
     */
    private static function kinds(string $line, string $isATax): array
    {
        $in = static fn (array $words): string => "('".implode("', '", $words)."')";
        $named = static fn (string $table, string $column, array $words): string => "{$line}.accounting_account_id in (select given.accounting_account_id"
            ." from {$table} as given where given.{$column} in {$in($words)})";
        $traded = $in([AccountingEntryLine::RECEIVABLE_TYPE, AccountingEntryLine::PAYABLE_TYPE, ...AccountingEntryLine::LIQUIDITY_TYPES]);
        $ofTheBalance = "{$line}.internal_group in ('asset', 'liability') and coalesce({$line}.account_type, '') not in {$traded}";
        $carries = static fn (string $said): string => "{$line}.accounting_account_id in (select id from accounting_accounts where carries_tax is {$said})";

        return [
            'owners' => "{$line}.internal_group = 'equity' or "
                .$named('account_roles', 'role', [...AccountRoles::OF_OWNERS, ...AccountRoles::OF_LOANS_AND_DISTRIBUTIONS]),
            // The second half is the settlements and the entries made by hand on a tax account. Only on the
            // balance sheet: a tax nobody can reclaim is posted on the expense account itself, and makes
            // the rent there no tax.
            'tax' => "{$isATax} or ({$ofTheBalance} and {$carries('true')})",
            // Whether it carries one nobody has looked at yet, so what else it is named as opens nothing.
            self::UNCLASSIFIED => "{$ofTheBalance} and {$carries('null')}",
            'stock' => $named('account_roles', 'role', [AccountRoles::STOCK_VALUATION]),
            'payroll' => "{$line}.internal_group = 'expense' and "
                .$named('expense_account_categories', 'category', [ExpenseCategory::PAYROLL]),
            'cost_of_sales' => "{$line}.account_type in ".$in(AccountingEntryLine::COGS_TYPES),
            'expenses' => "{$line}.internal_group = 'expense'",
            'income' => "{$line}.internal_group = 'income'",
            'receivables' => "{$line}.account_type = '".AccountingEntryLine::RECEIVABLE_TYPE."'",
            'payables' => "{$line}.account_type = '".AccountingEntryLine::PAYABLE_TYPE."'",
            'bank' => "{$line}.account_type in ".$in(AccountingEntryLine::LIQUIDITY_TYPES),
        ];
    }

    /**
     * The companies for which the same segments are open, together, so that one condition is asked for all of them.
     *
     * @param  array<string, list<int>>  $byCompany
     * @return list<array{0: list<int>, 1: list<string>}>
     */
    private static function sameFor(array $byCompany): array
    {
        $segments = [];

        foreach ($byCompany as $segment => $companies) {
            foreach ($companies as $company) {
                $segments[$company][] = $segment;
            }
        }

        $groups = [];

        foreach ($segments as $company => $open) {
            $groups[implode(',', $open)][0][] = $company;
            $groups[implode(',', $open)][1] = $open;
        }

        return array_values($groups);
    }
}

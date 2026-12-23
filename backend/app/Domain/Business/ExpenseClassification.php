<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Models\AccountingAccount;
use App\Models\Company;
use App\Models\ExpenseAccountCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Applying §26's categories to a company's own chart of accounts.
 *
 * Two sources, kept apart on purpose.
 *
 * **Discovered.** Odoo classifies cost of revenue and depreciation with account types of their own,
 * the same way in every company and every supported version, so those two need no administrator.
 * `discover()` writes them and re-writes them when the chart changes.
 *
 * **Manual.** Everything else in the expense group is just `expense` in the ledger. Payroll, rent
 * and marketing are indistinguishable there, and only the chart's own structure says which is
 * which — which is why §26 asks for a mapping rather than a rule, and why this never guesses from
 * an account's name. Matching "salary" or "رواتب" in a free-text field would be a confident wrong
 * answer in a bilingual chart, and §58 forbids fabricating a classification as firmly as a figure.
 *
 * A discovered row never overwrites a manual one. An administrator who classifies a depreciation
 * account as something else has made a decision about their own books, and a sync that undid it
 * every night would be a bug that looks like a haunting.
 */
final class ExpenseClassification
{
    public const DISCOVERED = 'discovered';

    public const MANUAL = 'manual';

    /**
     * Classify what Odoo's own account types identify, for one company.
     *
     * Idempotent, and safe to run after every sync: it adds rows for newly mirrored accounts,
     * corrects discovered rows whose account type changed upstream, and leaves manual rows alone.
     *
     * @return array{added: int, corrected: int, left_alone: int}
     */
    public static function discover(Company $company): array
    {
        $added = 0;
        $corrected = 0;
        $leftAlone = 0;

        foreach (ExpenseCategory::discoverable() as $category => $types) {
            $accounts = AccountingAccount::query()
                ->withoutGlobalScopes()
                ->where('odoo_connection_id', $company->odoo_connection_id)
                ->where('company_id', $company->id)
                ->whereIn('account_type', $types)
                ->pluck('id');

            foreach ($accounts as $accountId) {
                $existing = ExpenseAccountCategory::query()
                    ->withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('accounting_account_id', $accountId)
                    ->first();

                if ($existing === null) {
                    ExpenseAccountCategory::query()->withoutGlobalScopes()->create([
                        'company_id' => $company->id,
                        'accounting_account_id' => $accountId,
                        'category' => $category,
                        'source' => self::DISCOVERED,
                    ]);
                    $added++;

                    continue;
                }

                if ($existing->source === self::MANUAL) {
                    // An administrator's decision about their own books. Not ours to undo.
                    $leftAlone++;

                    continue;
                }

                if ($existing->category !== $category) {
                    $existing->update(['category' => $category]);
                    $corrected++;
                }
            }
        }

        return ['added' => $added, 'corrected' => $corrected, 'left_alone' => $leftAlone];
    }

    /**
     * An administrator's classification of one account.
     *
     * The account must belong to the company being classified. Without that check this would be
     * the loosest write in the application: a company id and an account id from a request body,
     * joined by nothing, which is how one company comes to classify another's chart.
     */
    public static function assign(
        Company $company,
        AccountingAccount $account,
        string $category,
        ?User $by = null,
        ?string $note = null,
    ): ExpenseAccountCategory {
        if (! in_array($category, ExpenseCategory::all(), true)) {
            throw new \InvalidArgumentException("`{$category}` is not an expense category.");
        }

        if ((int) $account->company_id !== (int) $company->id
            || (int) $account->odoo_connection_id !== (int) $company->odoo_connection_id) {
            throw new \InvalidArgumentException('That account belongs to another company.');
        }

        // `withoutGlobalScopes`: `CompanyScope` filters on the companies currently SELECTED, and
        // this is configuration, which `CompanyContext`'s own docblock separates from analysis —
        // "being on company A's dashboard is not a reason to be unable to record company B's VAT
        // number". Left scoped, the lookup half of `updateOrCreate` misses whenever an
        // administrator classifies a granted company they are not currently looking at, and the
        // insert then collides with the composite unique. The check above is what makes dropping
        // the scope safe, and it is the stronger of the two: the account must belong to this
        // company on this connection, which no ambient selection can widen.
        return ExpenseAccountCategory::query()->withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $company->id, 'accounting_account_id' => $account->id],
            [
                'category' => $category,
                'source' => self::MANUAL,
                'assigned_by_user_id' => $by?->id,
                'note' => $note,
            ],
        );
    }

    /**
     * Whether any account of this company's books was given this kind.
     *
     * An account the companies of one Odoo account share is kept once, under one of them, so an
     * account a line of this company was booked on counts as well.
     */
    public static function hasAccounts(int $companyId, string $category): bool
    {
        $given = ExpenseAccountCategory::query()->withoutGlobalScopes()->where('category', $category);

        return (clone $given)->where('company_id', $companyId)->exists()
            || (clone $given)->whereExists(static fn (QueryBuilder $line) => $line
                ->selectRaw('1')
                ->from('accounting_entry_lines as line')
                ->where('line.company_id', $companyId)
                ->where('line.internal_group', 'expense')
                ->whereNull('line.removed_at')
                ->whereColumn('line.accounting_account_id', 'expense_account_categories.accounting_account_id'))->exists();
    }

    /**
     * Narrow a journal-line query to lines whose account is, or is not, in these categories.
     *
     * Expressed as a correlated `EXISTS` over the mapping rather than as `whereIn` over a fetched
     * list of ids, for two reasons. A list of ids has to be fetched under some scope, and a scope
     * applied in PHP rather than in the predicate is one a later caller forgets. And the
     * correlation handles a null account naturally: a journal line with no `accounting_account_id`
     * matches no mapping row, so `EXISTS` is false and the negated form is true.
     *
     * That last point is deliberately the opposite of the choice made for the operating-expense
     * *figure*, where `whereNotIn` on `account_type` drops lines with a null type in order to match
     * the dashboard's own three-valued behaviour exactly. The difference is what each predicate is
     * for: there it defines a number, and diverging from the dashboard by being "more careful"
     * would make two engines disagree about one figure; here it decides what a reader may see, and
     * withholding an unclassified line would hide an expense from someone entitled to it.
     *
     * Built with the query builder and bound parameters, never by interpolating the category names
     * into SQL. They come from an allowlist today, and the next caller is the one who passes a
     * request field.
     *
     * Takes either builder because it is applied in both engines: the ledger list builds an
     * Eloquent query over `accounting_entry_lines`, and `FactSource` builds a base query aliased
     * `f`. The boundary has to hold in both, since the rows a grouped report is built from are the
     * source's and not the metric's.
     *
     * @param  list<string>  $categories
     */
    public static function constrain(
        EloquentBuilder|QueryBuilder $query,
        string $lineTable,
        array $categories,
        bool $negate = false,
    ): EloquentBuilder|QueryBuilder {
        $unknown = array_diff($categories, ExpenseCategory::all());

        if ($unknown !== []) {
            throw new \InvalidArgumentException('Not an expense category: '.implode(', ', $unknown).'.');
        }

        if ($categories === []) {
            // No categories names no accounts. Negated that is "every line", which is what the
            // caller already had, so neither direction needs a predicate.
            return $query;
        }

        /*
         * Matched on the account alone, and deliberately not also on the company.
         *
         * `accounting_account_id` is a LOCAL primary key. One of them names exactly one mirrored
         * account on exactly one connection, so the §4 boundary is already in the join column and
         * a second connection cannot reach through it. Within a connection, `assign()` refuses an
         * account belonging to another company, so there is at most one classification row per
         * account; the company column in `expense_account_categories` is determined by the account
         * and adds nothing to the match.
         *
         * It is worse than redundant. `AccountMapper` resolves Odoo 19's multi-company
         * `company_ids` down to "the first entry we can resolve", so a chart shared between
         * companies is mirrored as ONE account row owned by whichever company the sync happened to
         * resolve first, with the siblings' journal lines pointing at that same row. Matching the
         * company as well would withhold that account's postings from the owner's readers and show
         * the siblings' identical postings to theirs — the same salaries, disclosed or not by an
         * accident of sync order.
         */
        $exists = static function ($sub) use ($lineTable, $categories): void {
            $sub->selectRaw('1')
                ->from('expense_account_categories as classification')
                ->whereColumn('classification.accounting_account_id', $lineTable.'.accounting_account_id')
                ->whereIn('classification.category', $categories);
        };

        return $negate ? $query->whereNotExists($exists) : $query->whereExists($exists);
    }

    /**
     * The category of each of a company's expense accounts, unmapped ones included.
     *
     * An account nobody classified comes back as `other`, which §26's own vocabulary provides —
     * and which the catalogue describes as "not a judgement about the spending, a statement that
     * nobody has said what it is". Leaving it out of the map entirely would make a grouped report
     * silently short by every unclassified account.
     *
     * @return array<int, array{category: string, source: string, code: ?string, name: ?string}>
     */
    public static function forCompany(Company $company): array
    {
        $assigned = ExpenseAccountCategory::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->get()
            ->keyBy('accounting_account_id');

        return AccountingAccount::query()
            ->withoutGlobalScopes()
            ->where('odoo_connection_id', $company->odoo_connection_id)
            ->where('company_id', $company->id)
            ->where('internal_group', 'expense')
            ->orderBy('code')
            ->get()
            ->mapWithKeys(function (AccountingAccount $account) use ($assigned): array {
                $row = $assigned->get($account->id);

                return [$account->id => [
                    'category' => $row->category ?? ExpenseCategory::OTHER,
                    'source' => $row->source ?? 'unclassified',
                    'code' => $account->code,
                    'name' => $account->name,
                ]];
            })
            ->all();
    }
}

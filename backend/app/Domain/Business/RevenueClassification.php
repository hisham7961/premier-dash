<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Models\AccountingAccount;
use App\Models\Company;
use App\Models\RevenueAccountCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Applying §37's revenue categories to a company's own chart of accounts.
 *
 * The income counterpart of `ExpenseClassification`, and deliberately its twin rather than its
 * generalisation: the two vocabularies are disjoint, the expense side carries a disclosure boundary
 * the income side does not, and the one thing they share — the join column — is shared already.
 * A single class over both would need a `kind` argument on every method and would earn nothing by
 * it.
 *
 * Two sources, kept apart for the reason `ExpenseClassification` sets out at length.
 *
 * **Discovered.** Odoo types other income `income_other` in every company and every supported
 * version, so that one needs no administrator.
 *
 * **Manual.** Everything else is `income` in the ledger. Product sales, services, rent and
 * commission are indistinguishable there, and guessing from an account's name would be a confident
 * wrong answer in a bilingual chart — §58 forbids fabricating a classification as firmly as a
 * figure.
 *
 * A discovered row never overwrites a manual one.
 */
final class RevenueClassification
{
    public const DISCOVERED = 'discovered';

    public const MANUAL = 'manual';

    /**
     * Classify what Odoo's own account types identify, for one company.
     *
     * Idempotent, and safe to run after every sync.
     *
     * @return array{added: int, corrected: int, left_alone: int}
     */
    public static function discover(Company $company): array
    {
        $added = 0;
        $corrected = 0;
        $leftAlone = 0;

        foreach (RevenueCategory::discoverable() as $category => $types) {
            $accounts = AccountingAccount::query()
                ->withoutGlobalScopes()
                ->where('odoo_connection_id', $company->odoo_connection_id)
                ->where('company_id', $company->id)
                ->whereIn('account_type', $types)
                ->pluck('id');

            foreach ($accounts as $accountId) {
                $existing = RevenueAccountCategory::query()
                    ->withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('accounting_account_id', $accountId)
                    ->first();

                if ($existing === null) {
                    RevenueAccountCategory::query()->withoutGlobalScopes()->create([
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
     * The account must belong to the company being classified, for the reason the expense twin
     * gives: a company id and an account id from a request body, joined by nothing, is how one
     * company comes to classify another's chart.
     */
    public static function assign(
        Company $company,
        AccountingAccount $account,
        string $category,
        ?User $by = null,
        ?string $note = null,
    ): RevenueAccountCategory {
        if (! in_array($category, RevenueCategory::all(), true)) {
            throw new \InvalidArgumentException("`{$category}` is not a revenue category.");
        }

        if ((int) $account->company_id !== (int) $company->id
            || (int) $account->odoo_connection_id !== (int) $company->odoo_connection_id) {
            throw new \InvalidArgumentException('That account belongs to another company.');
        }

        // `withoutGlobalScopes` for the reason `ExpenseClassification::assign` explains in full:
        // `CompanyScope` filters on the companies currently SELECTED, this is configuration rather
        // than analysis, and left scoped the lookup half of `updateOrCreate` would miss whenever an
        // administrator classifies a granted company they are not currently looking at — the insert
        // then colliding with the composite unique. The ownership check above is the stronger
        // guard, and it is what makes dropping the scope safe.
        return RevenueAccountCategory::query()->withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $company->id, 'accounting_account_id' => $account->id],
            [
                'category' => $category,
                'source' => self::MANUAL,
                'assigned_by_user_id' => $by?->id,
                'note' => $note,
            ],
        );
    }

    /** Whether any account of this company's books was given this kind. */
    public static function hasAccounts(int $companyId, string $category): bool
    {
        return AccountsGiven::to($category, $companyId, RevenueAccountCategory::class, 'income');
    }

    /**
     * Narrow a journal-line query to lines whose account is, or is not, in these categories.
     *
     * A correlated `EXISTS` over the mapping rather than a `whereIn` over a fetched list of ids,
     * for the three reasons `ExpenseClassification::constrain` sets out: a fetched list has to be
     * scoped in PHP and a scope outside the predicate is one a later caller forgets; the
     * correlation handles a null `accounting_account_id` naturally, since such a line matches no
     * mapping row; and the category names are bound as parameters rather than interpolated,
     * because they come from an allowlist today and the next caller is the one who passes a
     * request field.
     *
     * Matched on the account alone and deliberately not also on the company — `accounting_account_id`
     * is a local primary key naming one account on one connection, so the §4 boundary is already in
     * the join column, and `AccountMapper` resolves a chart shared between companies to one row
     * whose `company_id` is an artifact of sync order.
     *
     * @param  list<string>  $categories
     */
    public static function constrain(
        EloquentBuilder|QueryBuilder $query,
        string $lineTable,
        array $categories,
        bool $negate = false,
    ): EloquentBuilder|QueryBuilder {
        $unknown = array_diff($categories, RevenueCategory::all());

        if ($unknown !== []) {
            throw new \InvalidArgumentException('Not a revenue category: '.implode(', ', $unknown).'.');
        }

        if ($categories === []) {
            // No categories names no accounts. Negated that is "every line", which is what the
            // caller already had, so neither direction needs a predicate.
            return $query;
        }

        $exists = static function ($sub) use ($lineTable, $categories): void {
            $sub->selectRaw('1')
                ->from('revenue_account_categories as classification')
                ->whereColumn('classification.accounting_account_id', $lineTable.'.accounting_account_id')
                ->whereIn('classification.category', $categories);
        };

        return $negate ? $query->whereNotExists($exists) : $query->whereExists($exists);
    }

    /**
     * The category of each of a company's income accounts, unmapped ones included.
     *
     * An account nobody classified comes back as `other`, which the catalogue describes as "not a
     * judgement about the revenue, a statement that nobody has said where it came from". Leaving it
     * out of the map would make a grouped report silently short by every unclassified account, and
     * would hide from this screen the very rows it exists to find.
     *
     * @return array<int, array{category: string, source: string, code: ?string, name: ?string}>
     */
    public static function forCompany(Company $company): array
    {
        $assigned = RevenueAccountCategory::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->get()
            ->keyBy('accounting_account_id');

        return AccountingAccount::query()
            ->withoutGlobalScopes()
            ->where('odoo_connection_id', $company->odoo_connection_id)
            ->where('company_id', $company->id)
            ->where('internal_group', 'income')
            ->orderBy('code')
            ->get()
            ->mapWithKeys(function (AccountingAccount $account) use ($assigned): array {
                $row = $assigned->get($account->id);

                return [$account->id => [
                    'category' => $row->category ?? RevenueCategory::OTHER,
                    'source' => $row->source ?? 'unclassified',
                    'code' => $account->code,
                    'name' => $account->name,
                ]];
            })
            ->all();
    }
}

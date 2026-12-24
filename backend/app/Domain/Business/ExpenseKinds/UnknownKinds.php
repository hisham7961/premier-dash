<?php

declare(strict_types=1);

namespace App\Domain\Business\ExpenseKinds;

use App\Domain\Analytics\UnknownExpenses;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Models\ExpenseKindClassification;
use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The expenses of unknown kind as one reader may see them, and what was said here of their accounts. */
final readonly class UnknownKinds
{
    public function __construct(private UnknownExpenses $expenses) {}

    /**
     * @param  list<int>  $companyIds
     * @return array<int, list<array{currency: string, postings: int, accounts: int, without_an_account: int, amount: string, all: string, classified: string}>>
     */
    public function coverage(array $companyIds, User $reader): array
    {
        return $this->expenses->coverage($companyIds, self::shownTo($reader));
    }

    /**
     * @param  list<int>  $companyIds
     * @return list<array{company_id: int, account_id: int, code: string, name: string, currency: ?string, postings: int, unknown: int, amount: string, unknown_amount: string, first_on: ?string, last_on: ?string, source_says: ?string}>
     */
    public function accounts(array $companyIds, User $reader): array
    {
        return $this->expenses->accounts($companyIds, self::shownTo($reader));
    }

    /**
     * Everything said of these companies' accounts, the latest first, by company and account.
     *
     * @param  list<int>  $companyIds
     * @return array<string, list<ExpenseKindClassification>>
     */
    public function history(array $companyIds): array
    {
        return ExpenseKindClassification::query()->withoutGlobalScopes()->whereIn('company_id', $companyIds)
            ->with(['proposer:id,name', 'decider:id,name'])->orderByDesc('id')->get()
            ->groupBy(static fn (ExpenseKindClassification $one): string => $one->company_id.':'.$one->accounting_account_id)
            ->map(static fn ($some): array => $some->all())->all();
    }

    /** Whether this account is one of salaries to a reader who may not see those. */
    public static function isKeptFrom(User $reader, int $accountId): bool
    {
        $withheld = ExpenseCategory::withheldFrom($reader);

        return $withheld !== [] && DB::table('expense_account_categories')
            ->where('accounting_account_id', $accountId)->whereIn('category', $withheld)->exists();
    }

    /** Leaves out the accounts of a category this reader may not see, which is salaries. */
    private static function shownTo(User $reader): Closure
    {
        $withheld = ExpenseCategory::withheldFrom($reader);

        return static fn (Builder $rows, string $table): mixed => ExpenseClassification::constrain($rows, $table, $withheld, negate: true);
    }
}

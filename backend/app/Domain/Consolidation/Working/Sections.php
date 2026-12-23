<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Models\ConsolidationAccount;

/** The sections of a report, in the order they are read. */
final class Sections
{
    public const ASSETS = 'assets';

    public const LIABILITIES = 'liabilities';

    public const EQUITY = 'equity';

    public const INCOME = 'income';

    public const COST_OF_SALES = 'cost_of_sales';

    public const EXPENSES = 'expenses';

    /** What two companies do not agree on about a dealing between them. It is part of the result and is no income. */
    public const DIFFERENCES = 'differences';

    /** Accounts nobody can place, with the amount each has in its own currency. In no total. */
    public const UNPLACED = 'unplaced';

    /** Whose the net worth and the result are. Stated beside the totals and not in them. */
    public const OWNERS = 'owners';

    public const ALL = [
        self::ASSETS, self::LIABILITIES, self::EQUITY, self::INCOME, self::COST_OF_SALES, self::EXPENSES, self::DIFFERENCES,
        self::UNPLACED, self::OWNERS,
    ];

    /** What is of the period, from its first day. The rest is a balance, of everything up to its last. */
    public const OF_THE_PERIOD = [self::INCOME, self::COST_OF_SALES, self::EXPENSES];

    private const OF_CLASS = [
        ConsolidationAccount::ASSET => self::ASSETS,
        ConsolidationAccount::LIABILITY => self::LIABILITIES,
        ConsolidationAccount::EQUITY => self::EQUITY,
        ConsolidationAccount::INCOME => self::INCOME,
        ConsolidationAccount::COST_OF_SALES => self::COST_OF_SALES,
        ConsolidationAccount::EXPENSE => self::EXPENSES,
    ];

    public static function of(?string $class): string
    {
        return $class === null ? self::UNPLACED : self::OF_CLASS[$class];
    }

    /** What is owed, owned by the owners or earned stands on the credit side of the books, and is stated without a minus sign. */
    public static function sign(?string $class): int
    {
        return in_array($class, [ConsolidationAccount::LIABILITY, ConsolidationAccount::EQUITY, ConsolidationAccount::INCOME], true) ? -1 : 1;
    }

    /** The same for an account by the section it stands in. */
    public static function signIn(string $section): int
    {
        return self::sign(array_search($section, self::OF_CLASS, true) ?: null);
    }
}

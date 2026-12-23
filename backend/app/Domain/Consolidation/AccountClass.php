<?php

declare(strict_types=1);

namespace App\Domain\Consolidation;

use App\Domain\Reporting\Statements\Accounts;
use App\Models\ConsolidationAccount;

/**
 * Which class of the group's accounts one of a company's accounts belongs to, by what Odoo says it is.
 *
 * Read from Odoo's own type and never from a code or a name, which mean something else in every chart.
 * One that is not known here has no class, and is shown with its amount and not guessed at.
 */
final class AccountClass
{
    private const OF_TYPE = [
        'expense_direct_cost' => ConsolidationAccount::COST_OF_SALES,
    ];

    private const OF_GROUP = [
        'income' => ConsolidationAccount::INCOME,
        'expense' => ConsolidationAccount::EXPENSE,
    ];

    private const OF_SIDE = [
        Accounts::ASSETS => ConsolidationAccount::ASSET,
        Accounts::LIABILITIES => ConsolidationAccount::LIABILITY,
        Accounts::EQUITY => ConsolidationAccount::EQUITY,
    ];

    /** Classes whose accounts may stand in for each other: an overdrawn bank is owed, and a refund is no income. */
    private const TOGETHER = [ConsolidationAccount::BALANCES, [ConsolidationAccount::EQUITY], ConsolidationAccount::FLOWS];

    public static function of(?string $type, ?string $group): ?string
    {
        $side = Accounts::balanceTypes()[$type ?? ''][0] ?? null;

        return $side !== null ? self::OF_SIDE[$side] : self::OF_TYPE[$type ?? ''] ?? self::OF_GROUP[$group ?? ''] ?? null;
    }

    /** Kept beside the balance sheet and not in it, so it is in no figure here either. */
    public static function isBeside(?string $type): bool
    {
        return $type === Accounts::OFF_BALANCE;
    }

    /** Whether an account of one class may be placed on a group account of another. One without a class may go anywhere. */
    public static function fits(?string $own, string $placed): bool
    {
        if ($own === null) {
            return true;
        }

        foreach (self::TOGETHER as $classes) {
            if (in_array($own, $classes, true)) {
                return in_array($placed, $classes, true);
            }
        }

        return false;
    }
}

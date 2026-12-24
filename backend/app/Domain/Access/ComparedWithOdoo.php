<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Closure;

/**
 * Who may see the amounts where this platform is compared with Odoo.
 *
 * That a figure agrees or differs is for whoever watches over the reading, and is no amount. What the
 * two sides come to is the figure itself, so it takes the permission for such amounts and the one the
 * figure costs wherever else it is shown, for the company it is of.
 */
final class ComparedWithOdoo
{
    /** Each figure that is compared, by the name `FinancialMeasure` gives it, and what it costs elsewhere. */
    private const OPENED_BY = [
        'sales_total' => Permissions::SALES_VIEW,
        'invoiced_revenue' => Permissions::FINANCE_VIEW,
        'payments' => Permissions::FINANCE_VIEW,
        'receivables' => Permissions::FINANCE_VIEW_RECEIVABLES,
        'payables' => Permissions::FINANCE_VIEW_PAYABLES,
        'taxes' => Permissions::FINANCE_VIEW_TAX,
        'inventory_quantity' => Permissions::INVENTORY_VIEW,
        'inventory_value' => Permissions::INVENTORY_VIEW_VALUATION,
    ];

    /** @return list<string> */
    public static function measures(): array
    {
        return array_keys(self::OPENED_BY);
    }

    /**
     * @param  bool  $inAFile  whether they are to leave in a file, which takes a permission of its own
     * @return non-empty-list<string>
     */
    public static function permissionsFor(string $measure, bool $inAFile = false): array
    {
        return array_values(array_unique([
            Permissions::FINANCE_VIEW_RECONCILIATIONS,
            // A figure nobody has said the cost of is not given away for want of a word on it.
            ...Permissions::figuresNeed(self::OPENED_BY[$measure] ?? Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS, $inAFile),
            ...($inAFile ? [Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS] : []),
        ]));
    }

    /** @return list<string> each permission that opens an amount of the comparison, for whatever is kept of one */
    public static function everyPermission(): array
    {
        return array_values(array_unique(array_merge(...array_map(self::permissionsFor(...), self::measures()))));
    }

    /**
     * The first permission this reader lacks for the amounts of a measure in a company, or null. What was
     * found is kept for the length of one answer.
     *
     * @return Closure(string, int): ?string
     */
    public static function lacks(User $reader, bool $inAFile = false): Closure
    {
        $found = [];

        return static function (string $measure, int $companyId) use ($reader, $inAFile, &$found): ?string {
            $key = $measure.'|'.$companyId;

            if (! array_key_exists($key, $found)) {
                $found[$key] = array_find(
                    self::permissionsFor($measure, $inAFile),
                    static fn (string $permission): bool => ! CompanyAuthority::holds($reader, $permission, $companyId),
                );
            }

            return $found[$key];
        };
    }
}

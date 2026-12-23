<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Business\LedgerDisclosure;

/**
 * Which permissions open the amount of a journal entry.
 *
 * An entry is found by a check that costs one permission, and its amount may be a salary, a bank
 * balance or a capital injection. The ledger list already decides which permission opens which part
 * of the ledger, so the accounts an entry touches decide here as well.
 */
final class EntryAccounts
{
    /**
     * Every permission the parts an entry touches ask for.
     *
     * Which part a line is of, {@see LedgerDisclosure::segmentOf()} says for the check as for the list.
     * Fixed assets and accounts nobody has classified are opened by no permission of the ledger list. An
     * entry that touches nothing else is shown to whoever may see the people and the banks behind the
     * company.
     *
     * @param  ?string  $segments  comma-separated, as `string_agg` returns them
     * @return list<string>
     */
    public static function needs(?string $segments): array
    {
        $known = LedgerDisclosure::segments();
        $needs = [];

        foreach (array_filter(explode(',', (string) $segments)) as $segment) {
            $needs[] = $known[$segment]['permission'];
        }

        return $needs === [] ? [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES] : $needs;
    }
}

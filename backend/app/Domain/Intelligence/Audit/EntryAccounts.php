<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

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
     * Which part a line is of, {@see LedgerDisclosure::kindOf()} says for the check as for the list, and
     * {@see LedgerDisclosure::permissionsFor()} what it costs. A line on an account nobody has classified
     * costs every one of them there, so an entry that touches one costs every one of them here.
     *
     * @param  ?string  $segments  comma-separated, as `string_agg` returns them
     * @return list<string>
     */
    public static function needs(?string $segments): array
    {
        $parts = array_filter(explode(',', (string) $segments)) ?: [LedgerDisclosure::UNCLASSIFIED];

        return array_values(array_unique(array_merge(...array_map(LedgerDisclosure::permissionsFor(...), array_values($parts)))));
    }
}

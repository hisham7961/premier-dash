<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Parties;

use App\Domain\Strategy\Profile\Knowledge;
use Tests\Architecture\APartyIsFollowedEverywhereTest;

/**
 * A piece that keeps records of its own by the number of an outside party.
 *
 * Two parties of a book may turn out to be one. {@see JoinedParties} then asks every piece in one transaction, so
 * that either all of their records follow or none. Registered in the provider of the piece by this name as its tag;
 * {@see APartyIsFollowedEverywhereTest} finds the table nobody answers for.
 */
interface KeepsRowsOfAParty
{
    /**
     * Every column of its tables that names a party.
     *
     * @return list<string> as `table.column`
     */
    public static function answersFor(): array;

    /**
     * What stands on the party that went stands on the one that stayed from here on. Nothing is deleted, nothing is told
     * as new, what a person said of the one that stayed holds, and asked a second time it finds nothing left to do.
     *
     * @return int how many rows went over
     */
    public function goesOver(Knowledge $who, int $went, int $stayed): int;
}

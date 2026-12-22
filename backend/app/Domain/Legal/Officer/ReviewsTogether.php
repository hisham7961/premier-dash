<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer;

/**
 * The review the executives go through together, for the officer's round to ask for.
 *
 * They reach the finance figures, the data checks and the assistant, none of which this module may
 * call, so whoever puts them together answers for it.
 */
interface ReviewsTogether
{
    /** Ask for this month's review of the entity. The review it asked for, or null where the month has one. */
    public function monthly(OfficerTurn $turn): ?int;
}

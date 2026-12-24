<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Research\Allowance;

/** What is counted, over which windows, and what only is told. */
final class Unit
{
    /** Words a model reads and writes. Kept to by the ledger, with the money. */
    public const TOKENS = 'tokens';

    public const RUN = 'run';

    public const DAY = 'day';

    public const MONTH = 'month';

    public const WINDOWS = [self::RUN, self::DAY, self::MONTH];

    /** Every unit that can be bounded and is no money. */
    public const IN_KIND = [Allowance::PAGES, Allowance::BYTES, Allowance::SECONDS, Allowance::RENDERS, Allowance::SEARCHES];

    /** Known only once it is there: what goes over by one page is counted, and ends it. */
    public const KNOWN_AFTERWARDS = [Allowance::BYTES, Allowance::SECONDS];

    /** Told on the page beside the rest, and bounded by nothing. */
    public const KEPT_COPIES = 'kept_copies';

    public const RETRIES = 'retries';

    public const REFUSALS = 'refusals';

    public const FAILURES = 'failures';

    public const TOLD = [self::KEPT_COPIES, self::RETRIES, self::REFUSALS, self::FAILURES];
}

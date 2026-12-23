<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Reporting\Statements\AccountBalance;
use Brick\Math\BigDecimal;

/**
 * One part of one line: what it is of, what it was in its own currency, the rate and the share it was
 * taken in at, and what came of it. Nothing in it is rounded.
 */
final readonly class Part
{
    /** An account of a company. */
    public const ACCOUNT = 'account';

    /** What an account earned or cost before the period, which by then is net worth. */
    public const EARLIER = 'earlier_result';

    /** What a company's net worth moved by only because currencies did. */
    public const TRANSLATION = 'translation';

    /** The group's share of a company that is taken in as one line: of one of its accounts. */
    public const NET_WORTH = 'share_of_net_worth';

    /** What net worth gained or lost because the share of a company changed within the period. */
    public const SHARE_CHANGED = 'change_of_share';

    public const SOLD = 'sold_inside';

    public const BOUGHT = 'bought_inside';

    public const OWED = 'open_inside';

    /** What the two sides of a dealing do not agree on. */
    public const DIFFERENCE = 'difference_inside';

    /** A line of an entry of the group. */
    public const ENTRY = 'entry';

    /** What belongs to the outside owners of a company. */
    public const MINORITY = 'outside_owners';

    /**
     * @param  BigDecimal|null  $share  a percentage
     * @param  list<array{code: string, with: array<string, scalar|null>}>  $missing
     * @param  list<array<string, string|null>>  $steps  where more than one rate was used
     * @param  string|null  $from  the first of the days it counts, or null for everything up to the last
     * @param  string|null  $to  the last of them, or null where it counts no days of its own
     */
    public function __construct(
        public string $side,
        public string $kind,
        public ?int $company = null,
        public ?AccountBalance $account = null,
        public ?string $currency = null,
        public ?BigDecimal $local = null,
        public ?string $basis = null,
        public ?BigDecimal $rate = null,
        public ?BigDecimal $share = null,
        public ?BigDecimal $amount = null,
        public array $missing = [],
        public array $steps = [],
        public ?int $match = null,
        public ?int $entry = null,
        public ?string $from = null,
        public ?string $to = null,
    ) {}
}

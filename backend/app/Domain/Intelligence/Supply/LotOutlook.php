<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use App\Domain\Analytics\Support\Metric;

/** How one lot will fare at today's pace, if the one that ends first is always taken first. */
final readonly class LotOutlook
{
    public const EXPIRED = 'expired';

    /** It is under doubt: none of it is sold, and it takes no part of what goes in a day. */
    public const HELD = 'held';

    public const NO_DAY = 'no_day';

    /** Some of it will be left when its day comes. */
    public const LEFT_OVER = 'left_over';

    public const NO_PACE = 'no_pace';

    public const SOON = 'soon';

    public const FINE = 'fine';

    /**
     * @param  ?int  $daysLeft  below nought once it is over; null where no day was told
     * @param  ?int  $turn  which one is taken next: 1 is the first; null for one that is over or held
     * @param  Metric  $sold  how many will be sold before its day
     * @param  Metric  $left  how many will not
     */
    public function __construct(public LotLying $lot, public string $state, public ?int $daysLeft, public ?int $turn, public Metric $sold, public Metric $left) {}
}

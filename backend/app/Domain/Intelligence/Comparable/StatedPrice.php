<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Comparable;

use App\Domain\Money\Money;

/** A price as somebody states it: how much, on which day, for how much of what, and on which terms. What is not stated is null or `unknown`. */
final readonly class StatedPrice
{
    /**
     * @param  string  $on  the day it was stated or seen, `Y-m-d`
     * @param  string  $tax  `included, excluded, unknown`
     * @param  string  $shipping  `included, extra, unknown`
     * @param  Money|null  $shippingAmount  what sending it costs beside the price, where that is stated
     * @param  string|null  $period  `once, day, week, month, quarter, year`; null where it is a thing somebody buys
     * @param  bool  $isSure  nothing speaks against how it was read
     */
    public function __construct(
        public Money $amount,
        public string $on,
        public ?Measure $measure = null,
        public ?string $period = null,
        public ?string $place = null,
        public string $tax = 'unknown',
        public string $shipping = 'unknown',
        public ?Money $shippingAmount = null,
        public bool $isSure = true,
    ) {}
}

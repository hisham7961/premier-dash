<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Money\Money;

/** A price of a competitor as it was read or written down. */
final readonly class PriceDraft
{
    /**
     * @param  string  $kind  `list` what is asked, `offer` what is asked for a time beside a higher price, `from` and `to` of a range
     * @param  string|null  $tax  `included, excluded, unknown`, or null where the terms of the competitor hold
     * @param  string|null  $shipping  `included, extra, unknown`, or null likewise
     */
    public function __construct(
        public string $kind,
        public Money $amount,
        public ?string $place = null,
        public ?string $seller = null,
        public ?string $validFrom = null,
        public ?string $validUntil = null,
        public ?string $tax = null,
        public ?string $shipping = null,
        public ?Money $shippingAmount = null,
        public array $doubts = [],
    ) {}
}

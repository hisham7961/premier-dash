<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/** The price of one article in one store, as the store shows it or as it was last sold there. */
final readonly class PriceSeen
{
    public const string LISTED = 'listed';

    public const string SOLD = 'sold';

    /**
     * @param  ?bool  $isTaxInside  null where neither the listing nor the store says so
     * @param  ?string  $taxPercent  what the orders of the store were taxed with
     * @param  Metric  $net  without tax and in the currency of the question, or why it cannot be said
     */
    public function __construct(
        public int $company, public int $article, public ?string $name, public int $store, public string $storeName, public string $seenAs, public string $on,
        public Money $price, public ?Money $before, public ?bool $isTaxInside, public ?string $taxPercent, public Metric $net, public ?string $stock = null,
    ) {}
}

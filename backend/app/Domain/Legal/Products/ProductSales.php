<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

/** Where each product stands among the sales of some companies, or why that is not said. */
final readonly class ProductSales
{
    /**
     * @param  array<int, array{rank: int|null, share: string|null}>  $places  by product id, the share in percent.
     *                                                                         A product whose sales come to nothing
     *                                                                         or less is there without a rank
     * @param  int  $ranked  how many of them have one
     * @param  string|null  $readFrom  the books are still being read, and hold nothing before this day
     * @param  array{en: string, ar: string}|null  $withheld
     */
    public function __construct(
        public string $from,
        public string $to,
        public array $places = [],
        public int $ranked = 0,
        public ?string $readFrom = null,
        public ?array $withheld = null,
    ) {}
}

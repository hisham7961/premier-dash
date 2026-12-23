<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

/** What one company expects to sell of a product, and what it is advised to order of it. */
final readonly class ProductOutlook
{
    /**
     * @param  string|null  $perDay  null where no demand can be projected
     * @param  string|null  $order  how much to order now, null where nothing has to be
     * @param  string|null  $orderBy  today where there is something to order now, and otherwise the day it will be
     * @param  string|null  $runsOut  the day the stock is expected to be gone
     */
    public function __construct(
        public int $company,
        public ?string $perDay,
        public ?string $unit,
        public ?string $order,
        public ?string $orderBy,
        public ?string $runsOut,
    ) {}

    /** A company that never dealt in the product has nothing to tell of it. */
    public function saysSomething(): bool
    {
        return $this->perDay !== null || $this->order !== null;
    }
}

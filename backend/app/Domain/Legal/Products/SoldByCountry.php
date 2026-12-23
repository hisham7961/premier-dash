<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Analytics\Support\Metric;

/** What was sold of some products over a year, by the country of the customer, or why that is not said. */
final readonly class SoldByCountry
{
    /**
     * @param  list<array{product: int, company: int, country: string|null, name: string|null, quantity: Metric}>  $rows  one for a product,
     *                                                                                                                    a company and a country. No country is a customer
     *                                                                                                                    the books give none
     * @param  list<int>  $unread  companies whose invoices were never read from Odoo, so nothing is known of them
     * @param  string|null  $readFrom  the books are still being read, and hold nothing before this day
     * @param  array{en: string, ar: string}|null  $withheld
     */
    public function __construct(
        public string $from,
        public string $to,
        public array $rows = [],
        public array $unread = [],
        public ?string $readFrom = null,
        public ?array $withheld = null,
    ) {}
}

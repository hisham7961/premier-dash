<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use Illuminate\Support\Collection;

/**
 * The customers' documents of the mirrored books on which a customer in another country held tax back.
 *
 * What is a tax held back is the owner's own word for the tax a line was posted under. What a customer
 * took off when paying is in no document, and is recorded on the register of credits by hand.
 */
interface SalesTaxedAbroad
{
    /**
     * Those of these books and days that Odoo still holds, in the currency of the books, by country and day.
     *
     * Both amounts are positive on an invoice and negative on the credit note that took it back. The
     * country is that of the business a document's contact belongs to, and empty where none is recorded.
     *
     * @param  list<int>  $companies
     * @param  string  $home  the country whose customers are left out
     * @param  list<int>|null  $documents  the documents that are meant and no other, or null for all of them
     * @return Collection<int, \stdClass> each with its `id`, `odoo_connection_id`, `odoo_id`, `name`,
     *                                    `invoice_date`, `code`, `country`, `customer`, the `income` before tax
     *                                    and what was `held_back`
     */
    public function heldBack(array $companies, string $home, string $from, string $to, ?array $documents = null): Collection;

    /**
     * How many documents of customers who are not at home have a tax taken off that nobody has sorted.
     *
     * @param  list<int>  $companies
     */
    public function unsorted(array $companies, string $home, string $from, string $to): int;
}

<?php

declare(strict_types=1);

namespace App\Domain\Business\Practice;

use App\Models\Company;

/**
 * An account of invention with the books of a few companies, to try something on that must never be tried on what
 * belongs to anybody. It is told as a story: who bought what, when and for how much. What Odoo would have made of
 * it is read into the mirror by the same reading that reads a real account.
 *
 * It is written inside a transaction its caller takes back, and refuses to be written anywhere else.
 */
interface BooksOfInvention
{
    /**
     * @param  list<array<string, mixed>>  $companies  each `name, country, currency`, `partners` and `products` by
     *                                                 key, and its `story` of days in their order
     * @return list<Company> in the same order
     */
    public function write(array $companies): array;

    /** @return array<string, int> the number each product was read under, by its code */
    public function products(Company $of): array;
}

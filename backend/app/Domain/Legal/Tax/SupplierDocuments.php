<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use Illuminate\Support\Collection;

/**
 * The supplier documents of the mirrored books, one by one, with what each held back.
 */
interface SupplierDocuments
{
    /**
     * Those of these books and days that Odoo still holds, in the currency of the books.
     *
     * What was payable is positive on a bill and negative on a credit note. The supplier is the business a
     * document's contact belongs to, matched on its number and on the account, because a number in Odoo is
     * one account's own.
     *
     * @param  list<int>  $companies
     * @param  string|null  $leavingOut  a country whose suppliers are not wanted
     * @return Collection<int, \stdClass> each document with its `amount` before tax and its `code`, its
     *                                    `supplier_id`, `supplier` and `country`, how many `tax_lines` it has and
     *                                    what those of a withheld tax come to as `held_back`
     */
    public function of(array $companies, string $from, string $to, ?string $leavingOut = null): Collection;

    /**
     * How many of them are from suppliers in this country.
     *
     * @param  list<int>  $companies
     */
    public function howManyFrom(string $country, array $companies, string $from, string $to): int;
}

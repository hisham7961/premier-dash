<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use Illuminate\Support\Collection;

/**
 * The tax lines of the mirrored books, added up.
 *
 * What a tax came to is a figure the analytics engine has registered, and this module does not ask that
 * engine. It says here what it needs and is answered with that figure, so no tax is added up a second way.
 *
 * Each row is one currency on one day in one set of books, because that is what a rate of exchange is of.
 */
interface PostedTaxLines
{
    /**
     * The tax on what was sold, or on what was bought. What a customer held back from a payment stands on
     * the same documents and is left out: it is a tax on the seller and none on the sale.
     *
     * @param  list<int>  $companies
     * @param  bool  $naming  whether each row names the tax lines it adds up
     * @param  list<int>|null  $documents  the documents whose tax is meant and no other, or null for all of them
     * @return Collection<int, \stdClass> each with `code`, `date`, `company_id`, `tax`, the `base` it was
     *                                    charged on, how many `lines` and, where they were asked for, their `ids`
     */
    public function charged(bool $onSales, array $companies, string $from, string $to, bool $naming = false, ?array $documents = null, array $without = []): Collection;

    /**
     * The tax on what was bought, apart by what each is. {@see PostedTax} says what the parts are.
     *
     * @param  list<int>  $companies
     * @param  list<int>|null  $documents  as above
     * @return Collection<int, \stdClass> as above, each with its `part`
     */
    public function onPurchases(array $companies, string $from, string $to, bool $naming = false, ?array $documents = null): Collection;

    /**
     * The tax suppliers charged at none of some rates, each tax of each document by itself.
     *
     * Judged for each tax of each document as a whole, because one tax may be posted in parts that only
     * together are what was charged. What was held back from a supplier, and what the buyer owes itself
     * under a reverse charge, was charged by no supplier and is left out. So is a document that carries no
     * tax: nothing posted on it says whether any should have been.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $rates  percentages
     * @return Collection<int, \stdClass> each with its `invoice_id`, `code`, `date`, `company_id`, the `tax` and
     *                                    the `base` it was charged on
     */
    public function chargedAtNoneOf(array $companies, string $from, string $to, array $rates): Collection;

    /**
     * How many documents say they charged tax and have none of their tax lines here.
     *
     * @param  list<int>  $companies
     * @param  list<int>|null  $documents  as above
     */
    public function missing(bool $onSales, array $companies, string $from, string $to, ?array $documents = null, array $without = []): int;
}

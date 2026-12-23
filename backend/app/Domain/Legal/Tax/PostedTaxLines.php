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
     * The tax on what was sold, or on what was bought.
     *
     * @param  list<int>  $companies
     * @param  bool  $naming  whether each row names the tax lines it adds up
     * @return Collection<int, \stdClass> each with `code`, `date`, `company_id`, `tax`, the `base` it was
     *                                    charged on, how many `lines` and, where they were asked for, their `ids`
     */
    public function charged(bool $onSales, array $companies, string $from, string $to, bool $naming = false): Collection;

    /**
     * The tax on what was bought, apart by what each is. {@see PostedTax} says what the parts are.
     *
     * @param  list<int>  $companies
     * @return Collection<int, \stdClass> as above, each with its `part`
     */
    public function onPurchases(array $companies, string $from, string $to, bool $naming = false): Collection;

    /**
     * How many documents say they charged tax and have none of their tax lines here.
     *
     * @param  list<int>  $companies
     */
    public function missing(bool $onSales, array $companies, string $from, string $to): int;
}

<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Models\LegalEntity;
use Illuminate\Support\Collection;

/**
 * The lines of what the mirrored books sold and bought, added up before tax.
 *
 * What was sold is a figure the analytics engine has registered, over lines it has settled on: posted, still
 * in Odoo, and selling something, where a cost-of-sale posting names the same goods and is not a second sale
 * of them. This module does not ask that engine, so it says here what it needs of it.
 *
 * A line of which Odoo has not said what kind it is may be such a posting. What the lines come to is right with
 * it, because the two halves of a cost cancel each other out, and how many there are may not be. So whoever is
 * given a number of `lines` is given `kind_not_said` beside it.
 *
 * Each row is one currency on one day in one set of books, because that is what a rate of exchange is of.
 */
interface TradeLines
{
    /**
     * Everything that was sold, or everything that was bought.
     *
     * @param  list<int>  $companies
     * @return Collection<int, \stdClass> each with `code`, `date`, `company_id` and its `base`: what it
     *                                    came to before tax
     */
    public function of(bool $sales, array $companies, string $from, string $to): Collection;

    /**
     * What was sold, apart by what the rules ask of a sale.
     *
     * One whose product or customer is not in the mirror is among them with nothing said of it. Left out, it
     * would make the whole smaller without a word.
     *
     * @param  list<string>  $attributes  names out of {@see SaleAttribute}
     * @param  list<int>  $companies
     * @param  bool  $naming  whether each row names the lines it adds up
     * @return Collection<int, \stdClass> each as above, with `with_tax` (what the customer was charged with the
     *                                    tax Odoo put on it), how many `lines`, how many of them `kind_not_said` and
     *                                    `without_a_total`, `a0`, `a1` and so on for what was asked in its order,
     *                                    and `ids` where asked
     */
    public function by(array $attributes, array $companies, string $from, string $to, ?SoldTo $only = null, bool $naming = false): Collection;

    /**
     * What was sold in a country to an address that names its place in none of these ways.
     *
     * @param  list<int>  $companies
     * @return Collection<int, \stdClass> each as above, with what the address says as `named`, which is empty
     *                                    where it says nothing
     */
    public function outside(SoldTo $places, array $companies, string $from, string $to): Collection;

    /**
     * What was sold to customers in other countries, or with no country recorded.
     *
     * @param  list<int>  $companies
     * @return Collection<int, \stdClass> each as above, with `has_a_country`
     */
    public function abroad(string $country, array $companies, string $from, string $to): Collection;

    /**
     * What was sold online or may have been, with where it is taxed as far as anybody has settled that.
     *
     * Goods are left out by the books' own product type: something kept in stock is not supplied over a
     * network. A service nobody has classified, or a line that names no product, may be.
     *
     * @param  list<int>  $companies
     * @return Collection<int, \stdClass> one for each `document`, `date` and `code`, with its `company_id`, `base`
     *                                    and `lines` with `kind_not_said`, the `kind` of supply, the customer's
     *                                    `country`, and of the answer on the place of supply its `answer_id`,
     *                                    `status` and `jurisdiction_id`
     */
    public function online(LegalEntity $entity, array $companies, string $from, string $to): Collection;
}

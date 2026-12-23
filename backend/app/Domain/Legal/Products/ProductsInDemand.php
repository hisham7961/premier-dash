<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

/**
 * How much a business depends on each of its products, as its own reports say it.
 *
 * Answered outside the legal centre, by what ranks the products, projects their demand and suggests
 * what to buy, and always for whoever is reading. A figure that is not theirs to see comes back as the
 * reason, never as nought. Every question is about companies of one Odoo account.
 */
interface ProductsInDemand
{
    /** Products whose outlook can be asked for at once. */
    public const AT_ONCE = 100;

    /**
     * What these companies sold over the past year, the best seller first.
     *
     * @param  list<int>  $companies
     */
    public function sold(array $companies): ProductSales;

    /**
     * What is at or under the quantity set for it, least first.
     *
     * @param  list<int>  $companies
     * @return array{products: list<int>, withheld: array{en: string, ar: string}|null}
     */
    public function runningLow(array $companies): array;

    /**
     * What is expected of these products and what to order of them, one line for each company that
     * deals in one.
     *
     * @param  list<int>  $companies
     * @param  list<int>  $products
     * @return array<int, list<ProductOutlook>> by product id
     */
    public function outlook(array $companies, array $products): array;
}

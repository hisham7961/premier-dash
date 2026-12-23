<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Analytics\Support\Metric;
use Carbon\CarbonImmutable;

/**
 * What is sold of a product, to customers of which country, and what of it is in stock.
 *
 * Answered outside the legal centre, by the engine that owns both figures, and always for whoever is
 * reading. A figure that is not theirs to see comes back as the reason, never as nought. Every question is
 * about companies of one Odoo account.
 */
interface ProductTrade
{
    /** The days that what was sold is counted over, the last of them included. */
    public const DAYS = 365;

    /**
     * What these companies invoiced of these products in the year that ends on a day, credit notes taken
     * away, by the country the books give each customer.
     *
     * @param  list<int>  $companies
     * @param  list<int>  $products
     */
    public function sold(array $companies, array $products, CarbonImmutable $upTo): SoldByCountry;

    /**
     * The same of one product to customers of several countries together, as one figure.
     *
     * @param  list<string>  $countries
     */
    public function soldAcross(int $company, int $product, array $countries, CarbonImmutable $upTo): Metric;

    /**
     * What each of these companies has of a product now, and what lies in some of their warehouses.
     *
     * @param  list<int>  $companies
     * @param  list<int>  $warehouses
     * @return array{companies: array<int, Metric>, warehouses: array<int, Metric>, withheld: array{en: string, ar: string}|null}
     */
    public function held(array $companies, int $product, array $warehouses = []): array;
}

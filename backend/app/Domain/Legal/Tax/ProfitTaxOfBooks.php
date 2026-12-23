<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * The tax on the profit of one set of books.
 *
 * The profit is the finance module's figure and whether the books are complete is the reporting
 * module's, and neither may be asked from here. {@see CorporateTaxComputation} does the arithmetic once
 * it has been given both.
 */
interface ProfitTaxOfBooks
{
    /** @param  Company|LegalEntity  $book  a company on Odoo, or the entity itself where its books are its own */
    public function onProfit(Company|LegalEntity $book, string $from, string $to): TaxComputation;

    /**
     * What stands in place of this tax for somebody who may not see what a profit is made of, or null.
     *
     * The tax and what it is charged on tell the profit, so they take what the profit takes.
     */
    public function withheldFrom(User $reader): ?Metric;
}

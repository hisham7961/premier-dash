<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Models\Company;

/**
 * The tax on the profit of one set of books.
 *
 * The profit is the finance module's figure and whether the books are complete is the reporting
 * module's, and neither may be asked from here. {@see CorporateTaxComputation} does the arithmetic once
 * it has been given both.
 */
interface ProfitTaxOfBooks
{
    public function onProfit(Company $book, string $from, string $to): TaxComputation;
}

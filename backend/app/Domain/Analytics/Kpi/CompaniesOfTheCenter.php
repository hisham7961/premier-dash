<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\CompanyContext;

/**
 * Which legal companies a question about figures is about, beside the books of the mirror it reads.
 *
 * What a store, a bank or a carrier tells belongs to a company, whether or not that company is kept in Odoo. Which
 * companies those are is decided by whoever holds the switch of the connectivity center and never by a request: it
 * answers none while the center is off, for a reader without the right to it, and for several companies together where
 * they may not be seen together.
 */
interface CompaniesOfTheCenter
{
    /** @return list<int> legal companies, in the order of their numbers */
    public function of(CompanyContext $companies): array;

    /**
     * What is left of them once a question is narrowed to some books. One that has books stays only where all of them do.
     *
     * @param  list<int>  $entities
     * @param  list<int>  $books
     * @return list<int>
     */
    public function narrowedTo(array $entities, array $books): array;
}

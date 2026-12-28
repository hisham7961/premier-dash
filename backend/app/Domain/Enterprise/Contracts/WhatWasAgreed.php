<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

use App\Domain\Intelligence\Agreements\AgreedRate;
use App\Models\User;

/**
 * What contracts promise, for whoever holds something against it. Only verified terms are told, and only those from papers
 * the reader may open; without a reader it is unattended work, which asks for one before it tells anybody.
 */
interface WhatWasAgreed
{
    /**
     * What marketplaces, payment companies and carriers may take, in these days.
     *
     * @param  list<int>  $companies
     * @return list<AgreedRate>
     */
    public function rates(array $companies, ?User $reader, string $from, string $to): array;

    /**
     * What an article costs by the list agreed with a supplier; null where none says it.
     *
     * @param  string  $supplier  as an order names it: `thing:7`, or `odoo:1:77` where only the books know it
     * @param  string  $article  as a line of an order names it: `thing:7`, or `12:s:abc` where nothing links it
     */
    public function priceOf(int $company, string $supplier, string $article, string $pieces, string $on, ?User $reader): ?AgreedPrice;

    /** @return list<Promised> how much of its time a service has to be up */
    public function services(int $company, ?User $reader): array;
}

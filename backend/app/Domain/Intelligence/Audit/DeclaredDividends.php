<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * What the owners of a company decided to pay out.
 *
 * A port, because the register of decisions belongs to the legal module and the ledger is read here.
 */
interface DeclaredDividends
{
    /**
     * Every decision that stands, whenever it was taken. Null where no entity on record is confirmed to
     * be this company, so that there is nowhere a decision could have been put.
     *
     * @return ?list<DeclaredDividend>
     */
    public function of(int $companyId): ?array;
}

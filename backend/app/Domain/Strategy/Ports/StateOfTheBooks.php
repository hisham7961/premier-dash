<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

/** Tells one state of the books of companies in Odoo from the next, for a figure that is kept until they are others. */
interface StateOfTheBooks
{
    /**
     * @param  list<int>  $companyIds
     * @return string another one once anything read from them, or how far they were read, changed
     */
    public function stateOf(array $companyIds): string;
}

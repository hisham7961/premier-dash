<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

/** Tells one state of the books read from Odoo from the next, for what is kept between requests. */
interface BooksMoved
{
    /**
     * A text for each company that is another one once anything read from its Odoo account changed.
     *
     * @param  list<int>  $companyIds
     * @return array<int, string>
     */
    public function of(array $companyIds): array;
}

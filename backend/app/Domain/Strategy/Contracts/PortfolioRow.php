<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Models\LegalEntity;

/** What one piece says about one company in the view of the group. Nothing in it is added over companies. */
final readonly class PortfolioRow
{
    /**
     * @param  list<PortfolioFact>  $facts
     * @param  bool  $withheld  something was left out for this reader
     */
    public function __construct(public LegalEntity $company, public array $facts, public bool $withheld = false) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Models\LegalEntity;
use App\Models\User;

/** A piece with facts that can be compared between companies. Tagged with the name of this interface. */
interface StandsInThePortfolio
{
    public function row(LegalEntity $company, User $reader): PortfolioRow;
}

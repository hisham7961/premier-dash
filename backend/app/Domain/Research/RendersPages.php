<?php

declare(strict_types=1);

namespace App\Domain\Research;

use App\Domain\Research\Way\Address;
use App\Domain\Research\Way\Arrival;

/**
 * A browser that opens one address as a stranger would, and gives back the page as it then stands.
 *
 * Bound only where the service runs. Whoever reads has asked the rules, the robots file and the allowance
 * before; the service judges each of its own connections beside that.
 */
interface RendersPages
{
    public function render(Address $address): Arrival;
}

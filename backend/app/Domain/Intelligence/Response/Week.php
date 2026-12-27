<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Response;

/** One whole week: what was spent and what was sold, in one currency. */
final readonly class Week
{
    public function __construct(public string $on, public string $spend, public string $sales) {}
}

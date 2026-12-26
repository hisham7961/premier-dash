<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/** From when to when one source is known to have told everything of a dataset. Outside of it nothing is known, which is not nought. */
final readonly class Reach
{
    public function __construct(public int $company, public int $source, public string $name, public string $from, public string $to) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Days from one to another, both in it. */
final readonly class Span
{
    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to)
    {
        if ($to->lessThan($from)) {
            throw new InvalidArgumentException('A span ends before it begins.');
        }
    }
}

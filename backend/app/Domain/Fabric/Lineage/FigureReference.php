<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Lineage;

use InvalidArgumentException;

/** One figure over some days of some companies, as somebody was told it. */
final readonly class FigureReference
{
    /** @param  non-empty-list<int>  $companies */
    public function __construct(public string $figure, public array $companies, public string $from, public string $to, public ?string $currency = null)
    {
        if ($companies === [] || $to < $from) {
            throw new InvalidArgumentException('A figure is of a company and of days in their order.');
        }
    }
}

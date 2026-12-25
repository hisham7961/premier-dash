<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use RuntimeException;

/** What was planned for a house breaks the rules it is built by, so nothing of it is written and the house stays as it is. */
final class HouseCannotStand extends RuntimeException
{
    /** @param  list<string>  $problems  lines of {@see LayoutRules}, or of whoever would sit at no desk */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('The house cannot stand like this: '.implode('; ', array_slice($problems, 0, 5)));
    }
}

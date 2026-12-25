<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use RuntimeException;

/** Something has to be said first, which only turned out while the skill looked at the office. */
final class NotWithout extends RuntimeException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct('A skill cannot begin without '.$field);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use RuntimeException;

/** Something stood in the way of an act that had begun. All of it is taken back, and what stood in the way is told. */
final class NotWritten extends RuntimeException
{
    /** @param  list<string>  $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(', ', $problems));
    }
}

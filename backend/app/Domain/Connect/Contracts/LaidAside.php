<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

use RuntimeException;

/** Said by a shape: this one row is not taken, and why. The others beside it go on, and what is laid aside is told of. */
final class LaidAside extends RuntimeException
{
    /** @param  ?string  $key  its number, where the provider says which one it speaks of */
    public function __construct(public readonly string $why, public readonly ?string $key = null)
    {
        parent::__construct($why);
    }
}

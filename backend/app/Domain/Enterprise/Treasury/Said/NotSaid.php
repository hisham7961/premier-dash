<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Said;

use RuntimeException;

/** Something a person wanted to say of money that does not hold, by its code among `problems` of `enterprise_treasury`. */
final class NotSaid extends RuntimeException
{
    public function __construct(public readonly string $why, public readonly int $status = 422)
    {
        parent::__construct($why);
    }
}

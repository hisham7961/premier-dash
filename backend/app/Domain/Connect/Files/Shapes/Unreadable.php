<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Shapes;

use RuntimeException;

/** Why one line is not taken, and which field of it is to blame. What stands there is not repeated. */
final class Unreadable extends RuntimeException
{
    public function __construct(public readonly string $why, public readonly ?string $field = null)
    {
        parent::__construct($why);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use RuntimeException;

/** Why events are not played again: a word of `lang/<locale>/enterprise_hub.php`, `problems`. */
final class AgainRefused extends RuntimeException
{
    public function __construct(public readonly string $why, public readonly int $status = 422)
    {
        parent::__construct($why);
    }
}

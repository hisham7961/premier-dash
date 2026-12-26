<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use RuntimeException;

/** A value that is not what the manifest says it is. The word is one of those the intake refuses a row with; the value itself is not in it. */
final class Unread extends RuntimeException
{
    public function __construct(public readonly string $why, public readonly ?string $field = null)
    {
        parent::__construct($why);
    }
}

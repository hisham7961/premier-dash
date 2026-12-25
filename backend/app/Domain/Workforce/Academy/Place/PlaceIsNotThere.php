<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use RuntimeException;
use Throwable;

/** The invented office could not be set up. Nothing was tried in it, which is no result of whoever was to be tried. */
final class PlaceIsNotThere extends RuntimeException
{
    /** @param  string  $why  a key of `workforce_academy.why`, never a sentence of what broke */
    public function __construct(public readonly string $why, ?Throwable $previous = null)
    {
        parent::__construct($why, previous: $previous);
    }
}

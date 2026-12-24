<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use RuntimeException;

/** What a model wrote was thrown away, because it told of a number that the record does not hold. Whoever asked is told so. */
final class WordsNotKept extends RuntimeException
{
    public const NUMBERS = 'words_hold_other_numbers';
}

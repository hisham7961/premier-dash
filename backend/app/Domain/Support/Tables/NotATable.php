<?php

declare(strict_types=1);

namespace App\Domain\Support\Tables;

use RuntimeException;
use Throwable;

/** A file that cannot be read as a table, and which kind of trouble it is. */
final class NotATable extends RuntimeException
{
    public const BROKEN = 'not_a_table:file';

    /** Written in an older alphabet table than the one every letter here is read in. */
    public const LETTERS = 'letters_cannot_be_read:file';

    public function __construct(public readonly string $problem = self::BROKEN, ?Throwable $previous = null)
    {
        parent::__construct($problem, 0, $previous);
    }
}

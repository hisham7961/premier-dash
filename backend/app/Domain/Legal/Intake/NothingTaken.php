<?php

declare(strict_types=1);

namespace App\Domain\Legal\Intake;

use RuntimeException;

/**
 * Thrown to undo what a file wrote, with what became of each row.
 *
 * A preview always ends in one: its rows went through the registers as they would on the day, and
 * none of it is to stay. So does a file that turns out not to be whole.
 */
final class NothingTaken extends RuntimeException
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $problems
     */
    public function __construct(public readonly array $rows, public readonly array $problems = [])
    {
        parent::__construct('Nothing of this file is kept.');
    }
}

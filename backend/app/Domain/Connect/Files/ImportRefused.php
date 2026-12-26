<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use RuntimeException;

/** Something that was asked of an import is not done, with the reasons as words of `enterprise_files.problems`. */
final class ImportRefused extends RuntimeException
{
    /** @var list<string> */
    public readonly array $problems;

    public function __construct(string ...$problems)
    {
        $this->problems = array_values($problems);
        parent::__construct(implode(', ', $problems));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

use RuntimeException;

/** A file was written and is not what its report declares. It is not handed to anybody. */
final class FileShapeMismatch extends RuntimeException
{
    /** @param list<string> $problems where it departs, never what stands there */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(
            'The file did not match the shape this report declares, so it was not kept: '
            .implode('; ', array_slice($problems, 0, 5)).'.',
        );
    }
}

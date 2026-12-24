<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use RuntimeException;

/** The question before this one is still being answered, and this one has waited as long as a request may. */
final class StillAnswering extends RuntimeException
{
    /** @param  int  $conversation  the one it waited for, which is the reader's own */
    public function __construct(public readonly int $conversation)
    {
        parent::__construct();
    }
}

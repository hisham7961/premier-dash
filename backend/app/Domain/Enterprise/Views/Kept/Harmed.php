<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Kept;

use App\Domain\Enterprise\Views\Answer;
use RuntimeException;

/** A part of the answer failed. It is told once and not kept, so that the next one who asks has the whole of it. */
final class Harmed extends RuntimeException
{
    public function __construct(public readonly Answer $answer)
    {
        parent::__construct('A part of the answer failed.');
    }
}

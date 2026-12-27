<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Files;

use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;

/** A view whose file holds more than its page: a report that is made of several pages, which nobody would wait for on a screen. */
interface HoldsMore
{
    /** The same question, answered with everything the file holds. */
    public function whole(Ask $ask): Answer;
}

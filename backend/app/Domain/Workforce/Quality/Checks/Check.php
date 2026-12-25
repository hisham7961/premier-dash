<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;

/** One question that is put to every result before it counts. It asks no model and changes nothing. */
interface Check
{
    /** Its name in `workforce_quality.checks`. */
    public function key(): string;

    /** How much it weighs when it does not hold. */
    public function severity(): Severity;

    public function look(Inspected $result): Found;
}

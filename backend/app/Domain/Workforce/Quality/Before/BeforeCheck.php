<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Before;

use App\Domain\Workforce\Quality\Beforehand;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Severity;

/** One question that is asked before a piece of work begins, so that nothing is spent on what cannot be done. */
interface BeforeCheck
{
    /** Its name in `workforce_quality.checks`. */
    public function key(): string;

    public function severity(): Severity;

    public function look(Beforehand $work): Found;
}

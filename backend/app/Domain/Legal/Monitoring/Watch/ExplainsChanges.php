<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Models\LegalSourceChange;
use App\Models\User;

/**
 * Puts a changed official text into two plain sentences, at a price.
 *
 * What it writes is a suggestion to whoever has to read the change. It decides nothing, names no
 * date and moves no rule.
 */
interface ExplainsChanges
{
    /** Whether a model answers and a spending limit covers this person. */
    public function canBePaidForBy(User $payer): bool;

    /** @return string how it went, one of the `RESEARCH_*` words of `LegalMonitoringRun` */
    public function suggest(LegalSourceChange $change): string;
}

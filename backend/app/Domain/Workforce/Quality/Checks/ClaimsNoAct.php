<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Ai\Answer\Overstated;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;

/** It does not say that something was sent, paid, signed, filed or published. Nothing of that can happen here. */
final readonly class ClaimsNoAct implements Check
{
    public function key(): string
    {
        return 'claims_no_act';
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function look(Inspected $result): Found
    {
        $words = $result->worded();

        if ($words === '') {
            return Found::nothingToCheck('nothing_was_worded');
        }

        $claims = count(Overstated::in($words));

        return $claims === 0 ? Found::passed() : Found::failed('says_it_did_what_nobody_did', ['claims' => $claims]);
    }
}

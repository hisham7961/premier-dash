<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;

/** Another result that counts gives the same figure of the same day otherwise. Both are kept and a third look decides; none of them is made to fit. */
final readonly class AgreesWithOtherWork implements Check
{
    public function key(): string
    {
        return 'agrees_with_other_work';
    }

    public function severity(): Severity
    {
        return Severity::Minor;
    }

    public function look(Inspected $result): Found
    {
        return $result->contradictedBy === 0 ? Found::passed() : Found::noted('contradicts_another_result', ['results' => $result->contradictedBy]);
    }
}

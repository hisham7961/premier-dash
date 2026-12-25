<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

/**
 * Whoever counts what is read besides the company it is read for, as a run of an employee does. Asked inside the
 * transaction in which it is counted, so that both count it or neither. Where nobody answers, nobody else counts.
 */
interface CountsPagesToo
{
    /** @return UsedUp|null why it is not to be read, or null after it was counted */
    public function take(string $unit, int $amount): ?UsedUp;
}

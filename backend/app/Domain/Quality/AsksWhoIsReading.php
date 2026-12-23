<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use App\Models\User;

/**
 * A check that shows what stands behind more than one permission.
 *
 * {@see QualityCheck::permission()} names one. A reader this answers no for is counted with those a check
 * was not run for, and the page says how many checks those are and nothing of what they are about.
 */
interface AsksWhoIsReading
{
    public function isFor(User $reader): bool;
}

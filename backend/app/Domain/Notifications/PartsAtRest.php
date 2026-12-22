<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * Whether what a notice comes from is turned off for whom it is about.
 *
 * Asked in the one place every notice passes through, because the notices of one part of the
 * compliance centre are found in several places and a new one must not have to remember to ask.
 */
interface PartsAtRest
{
    public function silences(string $type, ?int $legalEntityId, ?int $companyId): bool;
}

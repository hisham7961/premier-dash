<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Domain\Enterprise\Contracts\WhatWasPromisedUs;
use App\Models\User;

/** Until somebody keeps the numbers of agreements: nothing of them is known, and nothing is concluded from that. */
final class NobodyKeepsAgreements implements WhatWasPromisedUs
{
    public function isKnown(int $company): bool
    {
        return false;
    }

    public function commissions(int $company): array
    {
        return [];
    }

    public function graceDays(int $company): array
    {
        return [];
    }

    public function credits(int $company): array
    {
        return [];
    }

    public function said(string $where, User $reader): ?string
    {
        return null;
    }
}

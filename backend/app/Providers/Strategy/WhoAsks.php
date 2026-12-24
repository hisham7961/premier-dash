<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\CompanyContext;
use App\Models\User;

/** The person a question of the center is from, or nobody where work runs unattended. */
final class WhoAsks
{
    public static function now(): ?User
    {
        $asking = app(CompanyContext::class);

        return $asking->answersOnNobodysBehalf() ? null : $asking->user();
    }
}

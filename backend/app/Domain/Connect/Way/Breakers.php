<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Support\Breaker;
use App\Models\ConnectAccount;
use Illuminate\Contracts\Cache\Repository as Cache;

/** Whether an account rests after its provider failed. It is asked here by whoever only wants to know, and speaks to nobody. */
final class Breakers
{
    /** Another account of the same provider has another one. */
    public static function of(ConnectAccount $account, ?Cache $cache = null): Breaker
    {
        return new Breaker($cache ?? app(Cache::class), 'connect:account:'.$account->id, failureThreshold: 5, cooldownSeconds: 60, maxCooldownSeconds: 1_800);
    }
}

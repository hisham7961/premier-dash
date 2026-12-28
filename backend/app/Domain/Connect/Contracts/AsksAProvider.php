<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

use App\Models\ConnectAccount;

/**
 * The one way out to a provider. It asks what the manifest in force of this account names as a reading and nothing
 * else. Answered by `wire`; there is no second one, and no tool, employee or controller holds it.
 */
interface AsksAProvider
{
    /** @throws Refused */
    public function ask(ConnectAccount $account, Call $call): Reply;
}

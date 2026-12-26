<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

use App\Domain\Fabric\Authority\NotSettled;
use App\Models\FabricAuthority;
use App\Models\FabricTrustTarget;
use App\Models\User;

/** Puts what was proposed before somebody else, and writes on it which request it waits for. This module decides nothing. */
interface AsksForApproval
{
    /** @throws NotSettled */
    public function ask(FabricAuthority|FabricTrustTarget $proposed, User $by, string $because): void;
}

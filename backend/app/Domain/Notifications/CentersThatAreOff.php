<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * Whether the center a permission opens is turned off for everybody. Nobody is told of a kind that comes from there,
 * is offered a rule for it, or finds one of it among their notices, and all of it is back when the center is on again.
 */
interface CentersThatAreOff
{
    public function isOff(string $permission): bool;
}

<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Models\ConnectHook;

/** A door as it was just made or changed, with what is told this one time to whoever did it and never again. */
final readonly class ShownOnce
{
    public function __construct(public ConnectHook $hook, #[\SensitiveParameter] public ?string $address, #[\SensitiveParameter] public ?string $secret) {}
}

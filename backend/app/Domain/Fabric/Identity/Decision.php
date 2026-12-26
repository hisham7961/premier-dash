<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use App\Models\User;

/** Who decides, why, and which state of the thing they read before they did. */
final readonly class Decision
{
    public string $why;

    public function __construct(public User $by, string $why, public int $lock)
    {
        $this->why = trim($why);

        if ($this->why === '') {
            throw new DecisionRefused('without_a_reason');
        }
    }
}

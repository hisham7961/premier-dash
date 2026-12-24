<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Models\User;

/** While no model is asked: what is finished stands without words, as it does without a provider. */
final readonly class NoWords implements PutsIntoWords
{
    public function about(object $finished, User $reader, string $language): ?Words
    {
        return null;
    }
}

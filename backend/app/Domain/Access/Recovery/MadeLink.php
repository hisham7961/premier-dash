<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

/**
 * A link as whoever made it is told it, once: the word in it, and, where the person chooses a new
 * password, the number they are told beside it.
 */
final readonly class MadeLink
{
    public function __construct(public string $word, public ?string $spokenNumber) {}
}

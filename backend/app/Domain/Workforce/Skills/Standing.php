<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

/** Whether a skill can be used in one office now, and if not, what is missing there. */
final readonly class Standing
{
    /** @param  list<string>  $missing  what has to be there first, by key */
    private function __construct(public bool $ready, public ?string $why, public array $missing) {}

    public static function ready(): self
    {
        return new self(true, null, []);
    }

    /** @param  list<string>  $missing */
    public static function notReady(string $why, array $missing = []): self
    {
        return new self(false, $why, $missing);
    }
}

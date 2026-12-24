<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use JsonSerializable;

/** Whether a profile says enough for one purpose. */
final readonly class Readiness implements JsonSerializable
{
    public const READY = 'ready';

    /** It can be done, and what comes of it is broad and is told as broad. */
    public const EXPLORATORY = 'exploratory';

    /** It would be about any company and not about this one, so it is not done. */
    public const MISSING = 'missing';

    /** @param  list<Gap>  $gaps  what stands in the way, or keeps it broad */
    public function __construct(public string $purpose, public string $state, public array $gaps) {}

    public function mayBegin(): bool
    {
        return $this->state !== self::MISSING;
    }

    /** @return array{purpose: string, state: string, gaps: list<Gap>} */
    public function jsonSerialize(): array
    {
        return get_object_vars($this);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Scoring;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** One part of a score. Where it is missing it takes its weight out with it, and is never counted as nought. */
final readonly class ScorePart implements JsonSerializable
{
    /**
     * @param  string  $weight  what it weighs in this version, `0` where nobody has given it a weight
     * @param  string|null  $value  0 to 100 as a decimal, or null where it is not known
     * @param  string|null  $contribution  what it adds to the value, or null where it adds nothing
     * @param  Said|null  $missing  why it is not known, or not counted
     */
    public function __construct(
        public string $key,
        public string $weight,
        public ?string $value,
        public ?string $contribution,
        public ?Said $missing = null,
    ) {}

    /** @return array<string, mixed> what is stored */
    public function toKept(): array
    {
        return [...get_object_vars($this), 'missing' => $this->missing?->toKept()];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return get_object_vars($this);
    }
}

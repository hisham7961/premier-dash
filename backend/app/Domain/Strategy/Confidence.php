<?php

declare(strict_types=1);

namespace App\Domain\Strategy;

use InvalidArgumentException;
use JsonSerializable;

/** How sure something is, in four steps and always with why. Never a percentage, because nobody measured one. */
final readonly class Confidence implements JsonSerializable
{
    public const HIGH = 'high';

    public const MEDIUM = 'medium';

    public const LOW = 'low';

    public const UNKNOWN = 'unknown';

    /** From the surest to the least. */
    public const ALL = [self::HIGH, self::MEDIUM, self::LOW, self::UNKNOWN];

    /** @param  non-empty-list<Said>  $because */
    private function __construct(public string $level, public array $because) {}

    public static function of(string $level, Said ...$because): self
    {
        if (! in_array($level, self::ALL, true) || $because === []) {
            throw new InvalidArgumentException('How sure something is needs one of the four steps, and why.');
        }

        return new self($level, array_values($because));
    }

    /** No surer than the least sure of its parts, with every reason of that one. */
    public static function leastOf(self $first, self ...$others): self
    {
        foreach ($others as $one) {
            if (array_search($one->level, self::ALL, true) > array_search($first->level, self::ALL, true)) {
                $first = $one;
            }
        }

        return $first;
    }

    /** @return array{level: string, because: list<array<string, mixed>>} */
    public function toKept(): array
    {
        return ['level' => $this->level, 'because' => Said::allToKept($this->because)];
    }

    /** @param  array{level: string, because: list<array<string, mixed>>}  $kept */
    public static function fromKept(array $kept): self
    {
        return self::of($kept['level'], ...Said::allFromKept($kept['because']));
    }

    /** @return array{level: string, because: list<Said>} */
    public function jsonSerialize(): array
    {
        return ['level' => $this->level, 'because' => $this->because];
    }
}

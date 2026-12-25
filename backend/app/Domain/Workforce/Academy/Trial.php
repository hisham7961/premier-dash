<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use DateTimeImmutable;

/**
 * How a version did in its tests. Passed is null where it was never tested, which is not the same as failed. What
 * it covers are the skills whose exercises it passed: a limited employee works for those and no others.
 */
final readonly class Trial
{
    /**
     * @param  list<string>  $covers  keys of skills
     * @param  list<array{exercise: string, passed: bool, why: string|null}>  $answers
     */
    public function __construct(public ?int $id, public ?bool $passed, public array $covers = [], public array $answers = [], public ?DateTimeImmutable $at = null, public ?string $why = null) {}

    public static function never(string $why): self
    {
        return new self(null, null, why: $why);
    }
}

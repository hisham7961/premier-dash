<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

/**
 * What the gates found. It passed only where every check that applies was made and passed. `review` says who has to
 * look at it besides: `none`, `person`, `qualified`.
 */
final readonly class Checked
{
    /** @param  list<array{key: string, passed: bool, why: string|null}>  $checks */
    public function __construct(public bool $passed, public array $checks, public string $review = 'none') {}

    public static function notMade(string $check, string $why): self
    {
        return new self(false, [['key' => $check, 'passed' => false, 'why' => $why]], 'person');
    }
}

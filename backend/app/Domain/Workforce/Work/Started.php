<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

/** Whether work began: the number of its run, or why there is none, by a key. */
final readonly class Started
{
    private function __construct(public ?int $run, public ?string $why) {}

    public static function run(int $run): self
    {
        return new self($run, null);
    }

    public static function not(string $why): self
    {
        return new self(null, $why);
    }
}

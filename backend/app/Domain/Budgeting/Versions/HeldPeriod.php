<?php

declare(strict_types=1);

namespace App\Domain\Budgeting\Versions;

/** What holds for one period, and which version said so. */
final readonly class HeldPeriod
{
    public function __construct(public string $start, public string $end, public string $amount, public ?string $pieces = null, public ?int $version = null) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/** Whom a figure of a company rests on and how far the records went, in a shape that can be kept and compared later. */
interface RemembersWhatItRestsOn
{
    /** @return array{spoke: list<array<string, mixed>>, seen_to: array<string, int>} */
    public function of(int $company, string $figure, string $from, string $to): array;
}

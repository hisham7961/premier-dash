<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

/** How much a finding weighs. `material` and `critical` send a result back; `critical` nobody puts aside. */
enum Severity: string
{
    case Note = 'note';
    case Minor = 'minor';
    case Material = 'material';
    case Critical = 'critical';

    public function sendsBack(): bool
    {
        return $this === self::Material || $this === self::Critical;
    }

    public function weight(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    public static function heaviest(self ...$those): ?self
    {
        usort($those, static fn (self $a, self $b): int => $b->weight() <=> $a->weight());

        return $those[0] ?? null;
    }
}

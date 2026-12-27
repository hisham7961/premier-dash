<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScorePart;

/** An alert with where it stands among the others: by what, and what is not known of it. */
final readonly class Ranked
{
    /** @param  array<string, Said>  $because  what each part that is known was read from */
    public function __construct(public Alert $alert, public Score $score, private array $because) {}

    /**
     * Why it stands where it does, what weighs most first.
     *
     * @return list<Said>
     */
    public function why(int $most = PHP_INT_MAX): array
    {
        $known = array_values(array_filter($this->score->parts, static fn (ScorePart $one): bool => $one->value !== null && $one->value !== '0'));
        usort($known, static fn (ScorePart $one, ScorePart $other): int => bccomp((string) ($other->contribution ?? '0'), (string) ($one->contribution ?? '0'), 4));

        return array_slice(array_values(array_filter(array_map(fn (ScorePart $one): ?Said => $this->because[$one->key] ?? null, $known))), 0, $most);
    }

    /** @return list<string> the parts nobody knows, by their keys */
    public function missing(): array
    {
        return array_values(array_map(static fn (ScorePart $one): string => $one->key, array_filter($this->score->parts, static fn (ScorePart $one): bool => $one->value === null)));
    }
}

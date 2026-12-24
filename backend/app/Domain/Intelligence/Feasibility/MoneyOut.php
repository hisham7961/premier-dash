<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

/**
 * The most money that is out at once, over every case that was described and not over the expected one alone.
 *
 * The one place where that is worked out: what a paper needs and what is held against a limit is the same sum. One case
 * whose cash is not known leaves the sum open, since it may be the one that takes the most. What the others take is
 * told all the same: a limit they pass is passed.
 */
final readonly class MoneyOut
{
    /**
     * @param  string  $atLeast  what the cases that are known take, nought where nothing is ever out
     * @param  bool  $isKnown  whether that is all of them
     */
    private function __construct(public string $atLeast, public bool $isKnown) {}

    /** @param  array<string, array<string, mixed>|null>  $cases  as {@see ProjectFigures} answers them, null where nobody described one */
    public static function in(array $cases): self
    {
        $lowest = array_map(static fn (array $case): ?string => $case['figures']['lowest_cash']['value'] ?? null, array_values(array_filter($cases)));
        $known = array_filter($lowest, static fn (?string $one): bool => $one !== null);
        $least = array_reduce($known, static fn (string $least, string $one): string => bccomp($one, $least, 3) < 0 ? $one : $least, '0.000');

        return new self(bcsub('0', $least, 3), $lowest !== [] && count($known) === count($lowest));
    }

    /** Null where one of the cases is not known. */
    public function most(): ?string
    {
        return $this->isKnown ? $this->atLeast : null;
    }

    /** Whether it goes beyond a limit in the same currency, null where nobody can say. A limit that cannot be put into it is null. */
    public function isMoreThan(?string $limit): ?bool
    {
        return match (true) {
            // Nothing is ever out, so no limit is reached at any rate.
            $this->isKnown && bccomp($this->atLeast, '0', 3) === 0 => false,
            $limit === null => null,
            bccomp($this->atLeast, $limit, 6) > 0 => true,
            default => $this->isKnown ? false : null,
        };
    }
}

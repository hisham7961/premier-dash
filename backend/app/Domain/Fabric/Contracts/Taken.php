<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/** What came of taking rows in. Nothing that was turned down is missing from it. */
final readonly class Taken
{
    /**
     * @param  list<array{key: ?string, why: string, field: ?string}>  $refused  `why` is a code
     * @param  array<array-key, int>  $states  key => which of its states says what the row said. Told of a file alone, which can be taken back
     */
    public function __construct(public int $seen, public int $fresh = 0, public int $changed = 0, public int $same = 0, public int $older = 0, public int $gone = 0, public array $refused = [], public array $states = []) {}

    public function and(self $more): self
    {
        return new self($this->seen + $more->seen, $this->fresh + $more->fresh, $this->changed + $more->changed, $this->same + $more->same, $this->older + $more->older, $this->gone + $more->gone, [...$this->refused, ...$more->refused], $more->states === [] ? $this->states : array_replace($this->states, $more->states));
    }
}

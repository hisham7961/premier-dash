<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Strategy\Contracts\Waiting;

/** What waits for one reader, and how far that is all of it. */
final readonly class WaitingNow
{
    /**
     * @param  list<Waiting>  $all  what presses most first
     * @param  bool  $hasMore  a part told only of the first of what waits in it
     * @param  int  $silent  parts that could not say
     */
    public function __construct(public array $all, public bool $hasMore, public int $silent) {}

    /** @return array{first: list<Waiting>, count: int, has_more: bool, parts_that_could_not_say: int} */
    public function first(int $most): array
    {
        return ['first' => array_slice($this->all, 0, $most), 'count' => count($this->all), 'has_more' => $this->hasMore, 'parts_that_could_not_say' => $this->silent];
    }
}

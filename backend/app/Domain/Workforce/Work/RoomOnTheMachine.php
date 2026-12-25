<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use Illuminate\Support\Facades\Queue;

/**
 * How many runs may go on at once at this moment. The pages, the phone and the reading of the books have the machine
 * first: while work for them piles up, one place is left to the employees, so that what is critical still goes on.
 */
final readonly class RoomOnTheMachine
{
    public function places(): int
    {
        $places = (int) config('premier.workforce.runs.at_once');

        return $places > 1 && $this->isBusy() !== null ? 1 : $places;
    }

    /** The queue that has too much waiting in it, or null. */
    public function isBusy(): ?string
    {
        try {
            return array_find_key((array) config('premier.workforce.runs.gives_way_to'), static fn (int $most, string $queue): bool => Queue::size($queue) > $most);
        } catch (\Throwable $broken) {
            report($broken);

            return 'queue_does_not_answer';
        }
    }
}

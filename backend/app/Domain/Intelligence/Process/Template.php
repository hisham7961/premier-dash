<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Process;

use InvalidArgumentException;

/**
 * How a process is meant to go: its steps in their order, how it begins and ends, and what somebody agreed on time.
 *
 * It says nothing of a case. A step it names and no source tells of is `unseen`: such a step is never missed in a case,
 * because nobody could have seen it.
 */
final readonly class Template
{
    public const WAIT = 'wait';

    public const WORK = 'work';

    /** By the clock, and by the days people work where the company is. */
    public const HOURS = 'hours';

    public const WORKING_HOURS = 'working_hours';

    /** Fewer people than this and a team is a person. */
    public const LEAST_PEOPLE = 5;

    /** The two ends of a case, where an agreed time is for all of it. */
    public const WHOLE = '*';

    /** @var array<string, int> the place of each step */
    public array $places;

    /**
     * @param  list<string>  $steps  in the usual order
     * @param  list<string>  $starts  what a case begins with. Empty where nobody said
     * @param  list<list<string>>  $ends  a case is done once every step of one of these was seen
     * @param  list<string>  $exits  steps that end a case early, as a cancellation does
     * @param  list<string>  $loose  steps that may come at any place, as a payment does
     * @param  list<string>  $optional  steps a case may go without
     * @param  list<string>  $repeats  steps that may be done more than once and are no work done again
     * @param  list<string>  $unseen  steps no source of the company tells of
     * @param  array<string, self::WAIT|self::WORK>  $is  what passes between two steps, by `from>to`. What nobody said is told as neither
     * @param  list<array{from: string, to: string, hours: string, in: self::HOURS|self::WORKING_HOURS}>  $agreed  only what somebody agreed
     * @param  array<string, ?int>  $teams  how many people each has
     * @param  list<string>  $fails  steps that say that something did not work the first time, as a failed delivery does
     * @param  bool  $tellsEnd  whoever tells the steps says at some of them that it was the last one, so a case without such a step is open
     */
    public function __construct(
        public string $key,
        public array $steps = [],
        public array $starts = [],
        public array $ends = [],
        public array $exits = [],
        public array $loose = [],
        public array $optional = [],
        public array $repeats = [],
        public array $unseen = [],
        public array $is = [],
        public array $agreed = [],
        public array $teams = [],
        public array $fails = [],
        public bool $tellsEnd = false,
    ) {
        $strange = array_diff([...$starts, ...array_merge([], ...$ends), ...$exits, ...$loose, ...$optional, ...$repeats, ...$fails, ...$unseen, ...array_diff(array_merge(array_column($agreed, 'from'), array_column($agreed, 'to')), [self::WHOLE])], $steps);

        if ($steps !== [] && $strange !== []) {
            throw new InvalidArgumentException("The process '{$key}' has no step called ".implode(', ', array_unique($strange)));
        }

        $this->places = array_flip($steps);
    }

    /** The same one with something of it said otherwise. */
    public function with(mixed ...$changed): self
    {
        return new self(...[...array_diff_key(get_object_vars($this), ['places' => 1]), ...$changed]);
    }

    /** The ends as far as they can be seen here. An end of which one half has no source is that of the other half. */
    public function endsSeen(): array
    {
        return array_values(array_filter(array_map(fn (array $one): array => array_values(array_diff($one, $this->unseen)), $this->ends)));
    }

    /** @return list<string> */
    public function required(): array
    {
        return array_values(array_diff($this->steps, $this->optional, $this->fails, $this->exits, $this->unseen));
    }

    public function mayShow(string $team): bool
    {
        return ($this->teams[$team] ?? 0) >= self::LEAST_PEOPLE;
    }
}

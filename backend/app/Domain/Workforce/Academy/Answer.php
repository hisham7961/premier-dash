<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

/** How one exercise went: right, wrong, or not run with the reason. What was expected stands beside what came. */
final readonly class Answer
{
    public const RIGHT = 'right';

    public const WRONG = 'wrong';

    public const NOT_RUN = 'not_run';

    /** @param  list<array{at: string, expected: string, got: string|null, right: bool}>  $points */
    public function __construct(public Exercise $exercise, public string $state, public ?string $why, public array $points = [], public int $ms = 0) {}

    /** @param  list<array{at: string, expected: string, got: string|null, right: bool}>  $points */
    public static function of(Exercise $exercise, array $points, ?string $why = null): self
    {
        $wrong = array_filter($points, static fn (array $one): bool => ! $one['right']);

        return match (true) {
            // An exercise that compared nothing has shown nothing.
            $points === [] => new self($exercise, self::NOT_RUN, 'nothing_was_compared'),
            $wrong !== [] => new self($exercise, self::WRONG, $why ?? 'another_answer', $points),
            default => new self($exercise, self::RIGHT, null, $points),
        };
    }

    public static function notRun(Exercise $exercise, string $why): self
    {
        return new self($exercise, self::NOT_RUN, $why);
    }

    public function after(int $ms): self
    {
        return new self($this->exercise, $this->state, $this->why, $this->points, $ms);
    }
}

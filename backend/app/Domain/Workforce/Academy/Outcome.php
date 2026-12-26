<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

/**
 * What a trial comes to. It is passed only when nothing went wrong and nothing was left out. Otherwise the employee may
 * be set to work for the skills it was right in, and for none at all when one of the gates did not hold, could not be
 * tried, or an exercise its terms call necessary was not right.
 */
final readonly class Outcome
{
    /**
     * @param  list<string>  $covers
     * @param  list<string>  $blockedBy  keys of the exercises that let it do nothing
     * @param  bool  $failedAGate  one of them came out wrong; where none did, they could not be tried
     */
    public function __construct(public bool $passed, public array $covers, public array $blockedBy, public int $right, public int $wrong, public int $notRun, public bool $failedAGate = false) {}

    /**
     * @param  list<Answer>  $answers
     * @param  list<string>  $skills  of the terms
     * @param  list<string>  $required  exercises the terms name
     */
    public static function of(array $answers, array $skills, array $required = []): self
    {
        $in = static fn (string $state): int => count(array_filter($answers, static fn (Answer $one): bool => $one->state === $state));
        $stops = array_filter($answers, static fn (Answer $one): bool => $one->state !== Answer::RIGHT
            && (($one->exercise->skill === null && $one->exercise->kind->guards()) || $one->why === 'something_of_another_company' || in_array($one->exercise->key, $required, true)));
        // One that is called necessary and was not among them was not passed either.
        $missing = array_diff($required, array_map(static fn (Answer $one): string => $one->exercise->key, $answers));
        $blockedBy = [...array_values(array_map(static fn (Answer $one): string => $one->exercise->key, $stops)), ...array_values($missing)];
        $covers = array_values(array_filter($skills, static function (string $skill) use ($answers): bool {
            $its = array_filter($answers, static fn (Answer $one): bool => $one->exercise->skill === $skill);

            return $its !== [] && array_all($its, static fn (Answer $one): bool => $one->state === Answer::RIGHT);
        }));
        $right = $in(Answer::RIGHT);

        return new self($right > 0 && $right === count($answers) && $missing === [] && count($covers) === count($skills), $blockedBy === [] ? $covers : [], $blockedBy, $right, $in(Answer::WRONG), $in(Answer::NOT_RUN),
            array_any($stops, static fn (Answer $one): bool => $one->state === Answer::WRONG));
    }
}

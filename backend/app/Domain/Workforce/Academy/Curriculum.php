<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

/** What one employee is tried on: what comes with its skills, what every employee is tried on, and what its office adds. */
final readonly class Curriculum
{
    /**
     * @param  string  $key  the role it comes from, or `own` for an employee nobody made from a template
     * @param  list<Exercise>  $exercises
     * @param  list<array{id: int, title: array{en: string, ar: string}, version: int, knows: list<array<string, mixed>>, materials: list<int>, exercises: list<int>, comes_first: list<int>}>  $added  by the office
     * @param  int  $holdsDays  for how long a trial says something
     */
    public function __construct(public string $key, public array $exercises, public array $added, public int $holdsDays) {}

    /** Another as soon as one exercise in it is another. */
    public function version(): string
    {
        return substr(hash('sha256', implode('|', array_map(static fn (Exercise $one): string => $one->digest(), $this->exercises)).'|'.$this->holdsDays), 0, 16);
    }

    /** @return list<string> the kinds it has, in the order of the list */
    public function kinds(): array
    {
        $has = array_map(static fn (Exercise $one): string => $one->kind->value, $this->exercises);

        return array_values(array_intersect(ExerciseKind::names(), $has));
    }

    /** @return list<Exercise> */
    public function of(?string $skill): array
    {
        return array_values(array_filter($this->exercises, static fn (Exercise $one): bool => $one->skill === $skill));
    }
}

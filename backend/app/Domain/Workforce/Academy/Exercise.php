<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

/**
 * One exercise: what is asked in the invented office, what has to come, and how a person came to that. Its version is
 * over all of it, so that a changed question or answer is another exercise.
 */
final readonly class Exercise
{
    /**
     * @param  string|null  $skill  the skill it is about; none for what every employee is tried on
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $reckoning
     * @param  array<string, mixed>  $input  days and records of the invented office by `@`
     * @param  array<string, string>  $expects  what has to stand where, in the words of {@see Point}
     * @param  int|null  $id  of `workforce_exercises`, where the office made it itself
     */
    public function __construct(
        public string $key,
        public ExerciseKind $kind,
        public ?string $skill,
        public array $title,
        public array $reckoning,
        public array $input,
        public array $expects,
        public int $version = 1,
        public ?int $id = null,
    ) {}

    public function digest(): string
    {
        return hash('sha256', (string) json_encode([$this->key, $this->version, $this->kind->value, $this->skill, $this->reckoning['en'], $this->input, $this->expects]));
    }
}

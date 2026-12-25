<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use RuntimeException;

/**
 * The exercises that come with the product: some for each skill, in `resources/workforce/academy/exercises.php`, and
 * those every employee is tried on, in `everybody.php` beside it. What an office adds of its own is in its tables.
 */
final class Exercises
{
    public const FOLDER = 'resources/workforce/academy/';

    /** Begins the key of an exercise that is about no skill. */
    public const EVERYBODY = 'everybody.';

    /** @var array<string, list<Exercise>>|null */
    private static ?array $bySkill = null;

    /** @var list<Exercise>|null */
    private static ?array $everybody = null;

    /** @return list<Exercise> */
    public static function of(string $skill): array
    {
        return self::bySkill()[$skill] ?? [];
    }

    /** @return array<string, list<Exercise>> */
    public static function bySkill(): array
    {
        return self::$bySkill ??= (static function (): array {
            $all = [];

            foreach (require base_path(self::FOLDER.'exercises.php') as $skill => $told) {
                foreach ($told as $number => $one) {
                    $all[$skill][] = self::one($skill.'.'.($one['key'] ?? $number + 1), $skill, $one);
                }
            }

            return $all;
        })();
    }

    /** @return list<Exercise> what every employee is tried on */
    public static function ofEverybody(): array
    {
        return self::$everybody ??= array_map(
            static fn (string $key, array $one): Exercise => self::one(self::EVERYBODY.$key, null, $one), array_keys($told = require base_path(self::FOLDER.'everybody.php')), $told,
        );
    }

    /** @return list<string> the skills that have an exercise of this kind */
    public static function skillsWith(ExerciseKind $kind): array
    {
        return array_keys(array_filter(self::bySkill(), static fn (array $these): bool => array_any($these, static fn (Exercise $one): bool => $one->kind === $kind)));
    }

    /** @param  array<string, mixed>  $told */
    private static function one(string $key, ?string $skill, array $told): Exercise
    {
        $kind = ExerciseKind::tryFrom((string) $told['kind']) ?? throw new RuntimeException("The exercise {$key} is of no kind that is known.");

        return new Exercise($key, $kind, $skill, $told['title'], $told['reckoning'], $told['input'] ?? [], $told['expects'], $told['version'] ?? 1);
    }
}

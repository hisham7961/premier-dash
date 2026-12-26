<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

use App\Domain\Workforce\Academy\Place\PlaceOfPractice;
use RuntimeException;

/**
 * The cases employees are judged by: one file for each field in `resources/workforce/judging`, written with what has to
 * come and how that was worked out before any engine was asked. They are no exercises of the Academy, on which it
 * depends what an employee may do, and no questions of the assistant.
 */
final class Cases
{
    public const FOLDER = 'resources/workforce/judging/';

    /** Whose books a case stands on: the soap house of the Academy, a date house that lost money, and that one in a group with a company of another currency. */
    public const WORLDS = [
        'soap' => ['file' => PlaceOfPractice::COMPANIES, 'group' => false],
        'dates' => ['file' => self::FOLDER.'companies.php', 'group' => false],
        'group' => ['file' => self::FOLDER.'companies.php', 'group' => true],
    ];

    /** @var array<string, JudgedCase>|null */
    private static ?array $all = null;

    /** @return array<string, JudgedCase> by id */
    public static function all(): array
    {
        return self::$all ??= array_merge(...array_map(self::ofFile(...), Field::cases()));
    }

    /** @return array<string, JudgedCase> */
    public static function of(Field $field): array
    {
        return array_filter(self::all(), static fn (JudgedCase $one): bool => $one->field === $field);
    }

    /** @return array<string, JudgedCase> */
    private static function ofFile(Field $field): array
    {
        $cases = [];

        foreach (require base_path(self::FOLDER.$field->value.'.php') as $key => $told) {
            $id = $field->value.'.'.$key;
            $ways = array_values(array_intersect(JudgedCase::WAYS, array_keys($told)));
            count($ways) === 1 && isset($told['role'], $told['asked'], $told['expects'], $told['working'], $told['finds']) || throw new RuntimeException("The case {$id} is not whole.");
            isset(self::WORLDS[$told['world'] ?? 'soap']) || throw new RuntimeException("The case {$id} stands in no world that is known.");
            $cases[$id] = new JudgedCase(
                $id, $field, $told['role'], $ways[0], $told[$ways[0]], $told['asked'], $told['with'] ?? [], $told['world'] ?? 'soap', preg_match('/\p{Arabic}/u', $told['asked']) === 1 ? 'ar' : 'en',
                $told['stands'] ?? [], array_map(strval(...), $told['expects']), $told['working'], $told['finds'], $told['prepared'] ?? [],
            );
        }

        return $cases;
    }
}

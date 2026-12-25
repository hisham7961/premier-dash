<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Models\Task;
use App\Models\User;

/**
 * Who has a piece of work, as every list that shows one says it. A person has their name. An employee has a name in
 * two languages and a title, and is called an employee also where this reader is not told which one it is.
 */
final class WhoHasIt
{
    public const PERSON = 'person';

    public const EMPLOYEE = 'employee';

    /** @return array{kind: string, name: string|null, name_ar: string|null, title: string|null, title_ar: string|null}|null null where nobody has it */
    public static function of(?Task $task, ?User $reader): ?array
    {
        return $task === null ? null : self::told($task, 'assigned_deployment_id', static fn (): ?string => $task->assigned_to === null ? null : (string) $task->assignee?->name, $reader);
    }

    /** @return array{kind: string, name: string|null, name_ar: string|null, title: string|null, title_ar: string|null}|null who finished it */
    public static function finished(Task $task, ?User $reader): ?array
    {
        return self::told($task, 'completed_by_deployment_id', static fn (): ?string => $task->completed_by === null ? null : (string) $task->completer?->name, $reader);
    }

    /**
     * Their name for a field that has room for one: a person by their name, and an employee marked as one in the
     * language of the reader, so that a page which knows only names takes nobody for a person.
     */
    public static function named(?Task $task, ?User $reader): ?string
    {
        return self::inOneLine(self::of($task, $reader));
    }

    public static function finishedBy(Task $task, ?User $reader): ?string
    {
        return self::inOneLine(self::finished($task, $reader));
    }

    /** @param  array{kind: string, name: string|null, name_ar: string|null}|null  $who */
    private static function inOneLine(?array $who): ?string
    {
        if ($who === null || $who['kind'] === self::PERSON) {
            return $who['name'] ?? null;
        }

        $name = app()->getLocale() === 'ar' ? ($who['name_ar'] ?? $who['name']) : ($who['name'] ?? $who['name_ar']);

        return $name === null ? (string) __('workforce_board.called.unnamed') : (string) __('workforce_board.called.employee', ['name' => $name]);
    }

    private static function told(Task $task, string $employee, \Closure $person, ?User $reader): ?array
    {
        if ($task->getAttribute($employee) !== null) {
            $called = app(EmployeesOnTheBoard::class)->called((int) $task->getAttribute($employee), (int) $task->workforce_office_id, $reader);

            return ['kind' => self::EMPLOYEE, 'name' => $called['name'] ?? null, 'name_ar' => $called['name_ar'] ?? null, 'title' => $called['title'] ?? null, 'title_ar' => $called['title_ar'] ?? null];
        }

        $name = $person();

        return $name === null ? null : ['kind' => self::PERSON, 'name' => $name === '' ? null : $name, 'name_ar' => null, 'title' => null, 'title_ar' => null];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;

/**
 * Who has a piece of work, or finished it: a person, or an employee of one office. One of the two and never both,
 * so nobody is taken for the other.
 */
final readonly class Assignee
{
    private function __construct(public ?User $person, public ?WorkforceDeployment $employee) {}

    public static function person(User $person): self
    {
        return new self($person, null);
    }

    public static function employee(WorkforceDeployment $employee): self
    {
        return new self(null, $employee);
    }

    public static function of(User|self|null $who): ?self
    {
        return $who instanceof User ? self::person($who) : $who;
    }

    /** Whether the task is theirs already. */
    public function has(Task $task): bool
    {
        return $this->person !== null
            ? (int) $task->assigned_to === (int) $this->person->id
            : $task->assigned_deployment_id !== null && (int) $task->assigned_deployment_id === (int) $this->employee?->id;
    }
}

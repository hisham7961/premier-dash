<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;

/**
 * What the board has to know of the employees it gives work to, and whoever keeps them has to know of the board.
 * The board asks and tells; it knows nothing of offices.
 */
interface EmployeesOnTheBoard
{
    /**
     * What keeps an employee from having work of this company.
     *
     * @return list<string>
     */
    public function problems(WorkforceDeployment $employee, ?int $legalEntityId, ?int $companyId, ?string $kind): array;

    /**
     * What an employee is called to this reader, or null where the office it works in is closed to them: they are
     * told that an employee has the work, and not which.
     *
     * @return array{name: string, name_ar: string, title: string, title_ar: string}|null
     */
    public function called(int $deployment, int $office, ?User $reader): ?array;

    /** Said before the row of a task that stands in an office is taken, so that all take what they need in one order. */
    public function aboutToChange(Task $task): void;

    /**
     * Said in the transaction of every change of a task that stands in an office, whoever made it.
     *
     * @return list<string> why the change cannot stay, and then none of it does
     */
    public function changed(Task $task, ?User $by): array;
}

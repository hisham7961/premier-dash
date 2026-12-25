<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;

/** Where nobody keeps employees, none is given work. */
final readonly class NoEmployees implements EmployeesOnTheBoard
{
    public function problems(WorkforceDeployment $employee, ?int $legalEntityId, ?int $companyId, ?string $kind): array
    {
        return ['there_are_no_employees'];
    }

    public function called(int $deployment, int $office, ?User $reader): ?array
    {
        return null;
    }

    public function aboutToChange(Task $task): void {}

    public function changed(Task $task, ?User $by): array
    {
        return [];
    }
}

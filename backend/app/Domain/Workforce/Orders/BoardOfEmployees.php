<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Legal\Work\EmployeesOnTheBoard;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;

/** What the board of tasks asks about the employees it gives work to, and what it tells of their work. */
final readonly class BoardOfEmployees implements EmployeesOnTheBoard
{
    public function __construct(private OfficeContext $offices) {}

    public function problems(WorkforceDeployment $employee, ?int $legalEntityId, ?int $companyId, ?string $kind): array
    {
        $companies = $this->offices->upkeep(static fn (): array => WorkforceOffice::query()->find($employee->office_id)?->companyIds() ?? []);

        return array_keys(array_filter([
            OrderStanding::NOT_AT_WORK => ! $employee->isAtWork(),
            // The law and what else is of nobody stays with people. So does the work of a company it does not work for.
            'the_employee_works_for_another_company' => $kind !== OrderWork::KIND
                && ! (($legalEntityId !== null && $companies === [$legalEntityId]) || ($legalEntityId === null && $companyId !== null && count($companies) === 1 && in_array($companyId, CompanyAuthority::companiesBehind($companies[0]), true))),
        ]));
    }

    public function called(int $deployment, int $office, ?User $reader): ?array
    {
        if ($reader === null || ! in_array($office, OfficesInReach::of($reader), true)) {
            return null;
        }

        // A list names a few of the same office again and again, so the office is read once.
        return $this->namesIn($office)[$deployment] ?? null;
    }

    public function aboutToChange(Task $task): void
    {
        OrderBoard::holdTheWorkOf((int) $task->workforce_office_id);
    }

    public function changed(Task $task, ?User $by): array
    {
        return app(OrderBoard::class)->follow($task, $by);
    }

    /** @return array<int, array{name: string, name_ar: string, title: string, title_ar: string}> */
    private function namesIn(int $office): array
    {
        return ReadOnce::of('employees of office '.$office, fn (): array => $this->offices->upkeep(static fn (): array => WorkforceDeployment::query()->where('office_id', $office)
            ->with(['employee' => static fn ($employee) => $employee->withoutGlobalScopes()])->get()
            ->mapWithKeys(static fn (WorkforceDeployment $one): array => [(int) $one->id => self::name($one->employee)])->all()));
    }

    /** @return array{name: string, name_ar: string, title: string, title_ar: string} */
    public static function name(WorkforceEmployee $employee): array
    {
        return ['name' => (string) $employee->name_en, 'name_ar' => (string) $employee->name_ar, 'title' => (string) $employee->title_en, 'title_ar' => (string) $employee->title_ar];
    }
}

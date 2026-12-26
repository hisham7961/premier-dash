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
use Illuminate\Support\Facades\DB;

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
        $open = $reader === null ? [] : OfficesInReach::of($reader);

        // A list names a few of several offices again and again, so all that are open are read once and with one question.
        return in_array($office, $open, true) ? self::namesIn($open)[$office][$deployment] ?? null : null;
    }

    public function aboutToChange(Task $task): void
    {
        OrderBoard::holdTheWorkOf((int) $task->workforce_office_id);
    }

    public function changed(Task $task, ?User $by): array
    {
        return app(OrderBoard::class)->follow($task, $by);
    }

    /**
     * @param  list<int>  $offices  each of them open to the reader
     * @return array<int, array<int, array{name: string, name_ar: string, title: string, title_ar: string}>> by office and deployment
     */
    private static function namesIn(array $offices): array
    {
        return ReadOnce::of('employees of offices '.implode(',', $offices), static fn (): array => DB::table('workforce_deployments as d')->join('workforce_employees as e', 'e.id', '=', 'd.employee_id')
            ->whereIn('d.office_id', $offices)->get(['d.id', 'd.office_id', 'e.name_en', 'e.name_ar', 'e.title_en', 'e.title_ar'])
            ->groupBy('office_id')->map(static fn ($of): array => $of->mapWithKeys(static fn (object $one): array => [(int) $one->id => self::name($one)])->all())->all());
    }

    /**
     * @param  WorkforceEmployee|object{name_en: string, name_ar: string, title_en: string, title_ar: string}  $employee
     * @return array{name: string, name_ar: string, title: string, title_ar: string}
     */
    public static function name(object $employee): array
    {
        return ['name' => (string) $employee->name_en, 'name_ar' => (string) $employee->name_ar, 'title' => (string) $employee->title_en, 'title_ar' => (string) $employee->title_ar];
    }
}

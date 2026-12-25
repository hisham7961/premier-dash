<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Base;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\DepartmentDesk;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Staff\CloseDepartmentRequest;
use App\Http\Requests\Workforce\Staff\DepartmentRequest;
use App\Http\Requests\Workforce\Staff\ReopenDepartmentRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The departments of one office. Every act answers with the whole list, as it is afterwards. */
final class DepartmentsController extends Controller
{
    use TellsTheStaff;

    public function __construct(private readonly DepartmentDesk $desk, private readonly OfficeClock $clock) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        return $this->told($office, $request->user());
    }

    public function store(DepartmentRequest $request, WorkforceOffice $office): JsonResponse
    {
        $problems = $request->has('keys')
            ? $this->desk->open($office, $request->validated('keys'), $request->user())
            : $this->desk->add($office, $request->validated('name_en'), $request->validated('name_ar'), $request->validated('parent_id'), $request->user())[1];

        return $problems === [] ? $this->told($office, $request->user(), 201) : $this->refused($problems);
    }

    public function update(DepartmentRequest $request, WorkforceOffice $office, WorkforceDepartment $department): JsonResponse
    {
        return $this->after($this->desk->change($this->asSeen($department, (int) $request->validated('lock_version')), $request->safe()->except(['keys', 'lock_version']), $request->user()), $office, $request->user());
    }

    public function close(CloseDepartmentRequest $request, WorkforceOffice $office, WorkforceDepartment $department): JsonResponse
    {
        $to = $request->validated('to_department_id');
        $goes = $to === null ? null : WorkforceDepartment::query()->find($to);

        return $to !== null && $goes === null ? $this->refused(['department_is_not_here']) : $this->after($this->desk->close($this->asSeen($department, (int) $request->validated('lock_version')), $goes, $request->user()), $office, $request->user());
    }

    public function reopen(ReopenDepartmentRequest $request, WorkforceOffice $office, WorkforceDepartment $department): JsonResponse
    {
        return $this->after($this->desk->reopen($this->asSeen($department, (int) $request->validated('lock_version')), $request->user()), $office, $request->user());
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, WorkforceOffice $office, User $reader): JsonResponse
    {
        return $problems === [] ? $this->told($office, $reader) : $this->refused($problems);
    }

    private function told(WorkforceOffice $office, User $reader, int $status = 200): JsonResponse
    {
        $staffs = OfficesInReach::holdsFor($reader, P::WORKFORCE_STAFF, $office);
        $today = $this->clock->today($office)->toDateString();
        $all = WorkforceDepartment::query()->with(['lead.employee', 'manager'])->orderBy('position')->orderBy('id')->get();
        $employees = WorkforceDeployment::query()->where('state', '<>', WorkforceDeployment::RETIRED)->whereNotNull('department_id')->groupBy('department_id')->selectRaw('department_id, count(*) as many')->pluck('many', 'department_id');
        $people = WorkforcePerson::query()->whereNotNull('department_id')->where(static fn ($one) => $one->whereNull('until_on')->orWhere('until_on', '>=', $today))->groupBy('department_id')->selectRaw('department_id, count(*) as many')->pluck('many', 'department_id');
        $activities = $staffs ? $this->desk->activities($office) : [];
        $open = $all->whereNull('archived_at')->pluck('key')->all();

        return response()->json(['data' => [
            'may' => $staffs ? ['open'] : [],
            'departments' => $all->map(static fn (WorkforceDepartment $one): array => StaffAnswer::department($one, $employees, $people, $staffs))->all(),
            // Of the catalogue, not open here. `fits` is null where nobody has said what the company does.
            'could_open' => ! $staffs ? [] : array_values(array_map(static fn (string $key): array => [
                'key' => $key, 'name' => TemplateCatalogue::DEPARTMENTS[$key]['en'], 'name_ar' => TemplateCatalogue::DEPARTMENTS[$key]['ar'],
                'fits' => $activities === [] ? null : in_array($key, TemplateCatalogue::departmentsFor($activities), true), 'roles' => count(TemplateCatalogue::ofDepartment($key)),
            ], array_diff(array_keys(TemplateCatalogue::DEPARTMENTS), $open))),
        ]], $status);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Base;

use App\Domain\Access\Permissions;
use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\EmployeeDraft;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Staff\DraftEmployeeRequest;
use App\Http\Requests\Workforce\Staff\ListEmployeesRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** Who works in an office, and making a draft of somebody new. */
final class EmployeesController extends Controller
{
    use TellsTheStaff;

    private const PER_PAGE = 25;

    /** A role of one's own making, in the lists that are narrowed by role. */
    public const OWN_ROLE = 'own';

    public function __construct(private readonly StaffDesk $desk, private readonly StaffAnswer $answer) {}

    public function index(ListEmployeesRequest $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validated();
        $direction = $asked['direction'] ?? 'asc';
        $language = $request->user()->locale === 'en' ? 'en' : 'ar';
        // Whoever staffs the office tests and approves assistants as well. Everybody else is shown their own.
        $staffs = array_any([Permissions::WORKFORCE_STAFF, Permissions::WORKFORCE_APPOINT], static fn (string $one): bool => OfficesInReach::holdsFor($request->user(), $one, $office));
        $found = WorkforceDeployment::query()->with(StaffAnswer::ROW)->when(! $staffs, static fn (Builder $all): Builder => $all->seenBy($request->user()))
            ->join('workforce_employees', 'workforce_employees.id', '=', 'workforce_deployments.employee_id')
            ->leftJoin('workforce_departments', 'workforce_departments.id', '=', 'workforce_deployments.department_id')
            ->select('workforce_deployments.*')
            ->when(($asked['state'] ?? []) !== [], static fn (Builder $all): Builder => $all->whereIn('workforce_deployments.state', $asked['state']),
                static fn (Builder $all): Builder => $all->where('workforce_deployments.state', '<>', WorkforceDeployment::RETIRED))
            ->when($asked['department'] ?? null, static fn (Builder $all, int|string $one): Builder => $all->where('workforce_deployments.department_id', $one))
            ->when($asked['kind'] ?? null, static fn (Builder $all, string $one): Builder => $all->where('workforce_employees.kind', $one))
            ->when($asked['role'] ?? null, static fn (Builder $all, string $one): Builder => $one === self::OWN_ROLE ? $all->whereNull('workforce_employees.template_key') : $all->where('workforce_employees.template_key', $one))
            ->when(trim((string) ($asked['q'] ?? '')), fn (Builder $all, string $words): Builder => $all->whereIn('workforce_deployments.employee_id', $this->called($words)));

        match ($asked['sort'] ?? 'name') {
            'title' => $found->orderBy('workforce_employees.title_'.$language, $direction),
            'department' => $found->orderByRaw('workforce_departments.position '.($direction === 'desc' ? 'desc' : 'asc').' nulls last'),
            'state' => $found->orderBy('workforce_deployments.state', $direction),
            'level' => $found->orderBy('workforce_deployments.level', $direction),
            'since' => $found->orderBy('workforce_deployments.state_at', $direction),
            default => $found->orderBy('workforce_employees.name_'.$language, $direction),
        };

        $page = $found->orderBy('workforce_deployments.id')->paginate((int) ($asked['per_page'] ?? self::PER_PAGE));

        return response()->json([
            'data' => array_map(fn (WorkforceDeployment $one): array => $this->answer->row($one, $office, $request->user()), $page->items()),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Shared employees that can be taken into this office. */
    public function pool(Request $request, WorkforceOffice $office): JsonResponse
    {
        $here = WorkforceDeployment::query()->where('state', '<>', WorkforceDeployment::RETIRED)->select('employee_id');

        return response()->json(['data' => $this->desk->pool($request->user())->whereNotIn('id', $here)->orderBy('name_en')->limit(200)->get()->map(StaffAnswer::shared(...))->all()]);
    }

    public function store(DraftEmployeeRequest $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validated();
        $usual = match (true) {
            TemplateCatalogue::get($asked['role'] ?? null)?->forOnePerson === true => WorkforceEmployee::PERSONAL,
            $office->isOfAGroup() => WorkforceEmployee::GROUP,
            default => WorkforceEmployee::DEDICATED,
        };
        [$deployment, $problems] = $this->desk->draft($office, new EmployeeDraft(
            template: $asked['role'] ?? null, kind: $asked['kind'] ?? $usual, shared: $asked['shared_employee_id'] ?? null,
            words: Arr::only($asked, ['name_en', 'name_ar', 'title_en', 'title_ar', 'about_en', 'about_ar']),
            look: $asked['look'] ?? null, forUser: $asked['for_user_id'] ?? null, place: $asked['place'] ?? [], terms: (array) $request->input('terms', []),
        ), $request->user());

        return $deployment === null ? $this->refused($problems) : response()->json(['data' => $this->answer->whole($deployment, $office, $request->user())], 201);
    }

    /** Names and titles in either language, as somebody types them. @return list<int> */
    private function called(string $words): array
    {
        $asked = mb_strtolower(Folded::text($words));

        return WorkforceEmployee::query()->get(['id', 'name_en', 'name_ar', 'title_en', 'title_ar'])
            ->filter(static fn (WorkforceEmployee $one): bool => str_contains(mb_strtolower(Folded::text(implode("\n", [$one->name_en, $one->name_ar, $one->title_en, $one->title_ar]))), $asked))
            ->pluck('id')->map(intval(...))->all();
    }
}

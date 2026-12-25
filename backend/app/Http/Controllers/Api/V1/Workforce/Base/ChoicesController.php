<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Base;

use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Http\Controllers\Controller;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;

/** What the pages of an office can be narrowed to: its departments, and the roles somebody has in it. */
final class ChoicesController extends Controller
{
    public function index(WorkforceOffice $office): JsonResponse
    {
        $roles = WorkforceEmployee::query()->whereIn('id', WorkforceDeployment::query()->select('employee_id'))->distinct()->pluck('template_key');
        $own = ['value' => EmployeesController::OWN_ROLE, 'name' => (string) __('workforce_staff.own_role', [], 'en'), 'name_ar' => (string) __('workforce_staff.own_role', [], 'ar')];
        $known = array_filter(TemplateCatalogue::all(), static fn (string $key): bool => $roles->contains($key), ARRAY_FILTER_USE_KEY);

        return response()->json(['data' => [
            'department' => WorkforceDepartment::query()->whereNull('archived_at')->orderBy('position')->orderBy('id')->get()->map(static fn (WorkforceDepartment $one): array => ['value' => (int) $one->id, 'name' => $one->name_en, 'name_ar' => $one->name_ar])->all(),
            'role' => [...array_map(static fn ($one): array => ['value' => $one->key, 'name' => $one->title['en'], 'name_ar' => $one->title['ar']], array_values($known)), ...($roles->containsStrict(null) ? [$own] : [])],
        ]]);
    }
}

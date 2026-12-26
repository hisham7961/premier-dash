<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Work;

use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Governance\WaysOut;
use App\Domain\Workforce\Staff\WorksToday;
use App\Domain\Workforce\Work\Fields;
use App\Domain\Workforce\Work\Method;
use App\Domain\Workforce\Work\Methods;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Work\MethodsRequest;
use App\Http\Support\WorkforceOrderView;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;

/** The kinds of work that can be given here: what each is for, what it has to be told, and who can do it. */
final class MethodsController extends Controller
{
    public function __invoke(MethodsRequest $request, WorkforceOffice $office, Fields $fields, SkillCatalogue $skills): JsonResponse
    {
        $to = $request->validated('to');
        $employees = WorkforceDeployment::query()->with(['employee', 'version', 'responsible.role', 'responsible.permissionOverrides'])->seenBy($request->user())->where('office_id', $office->id)->when($to !== null, static fn ($query) => $query->whereKey((int) substr((string) $to, 1)))
            ->get()->tap(WorksToday::ahead(...))->filter(static fn (WorkforceDeployment $one): bool => $one->isAtWork())->values();
        $can = [];

        foreach ($employees as $one) {
            foreach (Methods::doneWith(array_column($one->version?->terms['skills'] ?? [], 'key'), $one->employee?->template_key) as $at => $method) {
                $can[$method->key][] = ['id' => 'd'.$one->id, 'is_usual' => in_array($one->employee?->template_key, $method->roles, true)];
            }
        }

        $lines = [];

        foreach (Methods::all() as $method) {
            if ($to === null || isset($can[$method->key])) {
                $lines[] = self::line($method, $can[$method->key] ?? [], $office, $fields, $skills);
            }
        }

        // Offered first: what can be done now, and of that what is somebody's usual work.
        usort($lines, static fn (array $one, array $other): int => [$other['is_ready'], $other['who'] !== [], array_any($other['who'], static fn (array $of): bool => $of['is_usual'])] <=> [$one['is_ready'], $one['who'] !== [], array_any($one['who'], static fn (array $of): bool => $of['is_usual'])]);

        return response()->json(['data' => $lines]);
    }

    /** @return array<string, mixed> */
    private static function line(Method $method, array $who, WorkforceOffice $office, Fields $fields, SkillCatalogue $skills): array
    {
        $why = null;
        $of = $missing = [];

        foreach ($method->steps as $step) {
            $skill = $skills->get($step->skill);
            $standing = $skill?->standing($office);
            $of[] = ['key' => $step->skill, 'name' => $skill?->definition()->names['en'], 'name_ar' => $skill?->definition()->names['ar'], 'may_be_missing' => $step->mayBeMissing, 'is_ready' => $standing?->ready ?? false];
            $step->mayBeMissing || $missing = [...$missing, ...($standing->missing ?? [])];
            $step->mayBeMissing || $why ??= $standing === null ? 'skill_not_known' : ($standing->ready ? null : (string) $standing->why);
        }

        return [
            'key' => $method->key, 'name' => $method->names['en'], 'name_ar' => $method->names['ar'], 'for' => $method->purpose['en'], 'for_ar' => $method->purpose['ar'], 'form' => $method->form,
            'skills' => $of, 'fields' => $fields->of($method, $office), 'who' => $who, 'is_ready' => $why === null, 'why' => $why === null ? null : WorkforceOrderView::why($why), 'ways' => $why !== 'something_is_missing' ? [] : array_map(WaysOut::need(...), array_values(array_unique($missing))),
        ];
    }
}

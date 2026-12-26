<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\People;

use App\Domain\Workforce\Staff\WhoWorksOn;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Support\WorkforceOrderView;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** For the pages of the older centers: which employees, of the offices open to the reader, stand behind what they show. */
final class WhoWorksOnController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'kind' => ['required', Rule::in(WhoWorksOn::KINDS)], 'which' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/D'], 'entity' => ['sometimes', 'integer', 'min:1'],
        ]);
        $found = WhoWorksOn::find($asked['kind'], $asked['which'], isset($asked['entity']) ? (int) $asked['entity'] : null, $request->user());

        $work = WhoWorksOn::workOf($asked['kind'], $asked['which'], $found);
        $told = self::work($work->values(), $request->user());

        return response()->json(['data' => $found->map(static fn (WorkforceDeployment $one): array => [
            ...Who::employee($one), 'office' => ['id' => (int) $one->office_id, 'name' => $one->office->displayName('en'), 'name_ar' => $one->office->displayName('ar')],
            // What it did about it, where that is one piece of work, and what came of that.
            'work' => $told[(int) $work->get($one->id)?->id] ?? null,
        ])->all()]);
    }

    /** For a list of tasks of an older center: who of the workforce has each in hand, its work and its result. A task nobody there has is not in the answer. */
    public function behind(Request $request): JsonResponse
    {
        $asked = $request->validate(['tasks' => ['required', 'array', 'max:'.WhoWorksOn::MOST_TASKS], 'tasks.*' => ['integer', 'min:1']]);
        $found = WhoWorksOn::behind(array_map(intval(...), $asked['tasks']), $request->user());
        $told = self::work($found, $request->user());

        return response()->json(['data' => $found->map(static fn (WorkforceOrder $one): array => ['task' => (int) $one->task_id, 'who' => Who::employee($one->deployment), 'office_id' => (int) $one->office_id, 'work' => $told[(int) $one->id]])->all()]);
    }

    /** @param Collection<int, WorkforceOrder> $orders @return array<int, array<string, mixed>> */
    private static function work(Collection $orders, User $reader): array
    {
        $results = WorkforceDeliverable::query()->whereIn('order_id', $orders->pluck('id'))->where('state', WorkforceDeliverable::PASSED)->orderBy('number')->pluck('id', 'order_id');

        return collect(WorkforceOrderView::lines($orders->all(), $reader))->mapWithKeys(static fn (array $one): array => [(int) $one['id'] => [
            'id' => (int) $one['id'], 'title' => $one['title'] ?? null, 'title_ar' => $one['title_ar'] ?? null, 'stage' => $one['stage'], 'to' => $one['to'],
            'result' => isset($results[$one['id']]) ? '/workforce/results/'.$results[$one['id']] : null,
        ]])->all();
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Analytics\Support\Turn;
use App\Domain\Legal\Refusal;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Work\StandingTasks;
use App\Domain\Legal\Work\WorkAbout;
use App\Http\Controllers\Api\V1\Legal\Concerns\ReachesWhatIsNamed;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalStandingTask;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The legal work that comes round again: who set it, who gets it, and how the last turn went. */
final class StandingTaskController extends Controller
{
    use ReachesWhatIsNamed;
    use SaysWhyRefused;

    public function __construct(
        private readonly StandingTasks $standing,
        private readonly EntityClock $clock,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate(['entity' => ['sometimes', 'nullable', 'integer']]);
        $entityId = isset($asked['entity']) ? (int) $asked['entity'] : null;

        if ($refusal = $this->outOfReach($entityId, null)) {
            return $refusal;
        }

        $rows = StandingTasks::openTo($request->user())
            ->when($entityId !== null, fn ($q) => $q->where('legal_entity_id', $entityId))
            ->with(['legalEntity', 'company:id,name', 'owner:id,name', 'assignee:id,name'])
            ->orderByDesc('enabled')->orderBy('id')
            ->get();
        $work = WorkAbout::openOn($rows, $request->user());

        return response()->json([
            // With the turn that is still open. Whoever has it need not be whoever gets the next one.
            'data' => $rows->map(fn (LegalStandingTask $row): array => $this->present($row) + ['work' => $work[(int) $row->id] ?? null])->all(),
            'meta' => ['cadences' => Worded::all('cadence', Recurrence::ALL)],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $asked = $request->validate(['entity_id' => ['required', 'integer'], ...self::fields()]);

        if ($refusal = $this->outOfReach((int) $asked['entity_id'], null)) {
            return $refusal;
        }

        [$row, $problems] = $this->standing->save(LegalEntity::query()->findOrFail((int) $asked['entity_id']), $asked, $request->user());

        return $row instanceof LegalStandingTask
            ? response()->json(['data' => $this->present($row->load(['legalEntity', 'company:id,name', 'owner:id,name', 'assignee:id,name']))], 201)
            : $this->refused($problems);
    }

    /** The whole of it is sent again, because a cadence and the day it falls on change together. */
    public function update(Request $request, int $standing): JsonResponse
    {
        $row = StandingTasks::openTo($request->user())->find($standing);

        if (! $row instanceof LegalStandingTask) {
            return $this->notThere();
        }

        $asked = $request->validate(self::fields());

        [$saved, $problems] = $this->standing->save(LegalEntity::query()->findOrFail($row->legal_entity_id), $asked, $request->user(), $row);

        return $saved instanceof LegalStandingTask
            ? response()->json(['data' => $this->present($saved->load(['legalEntity', 'company:id,name', 'owner:id,name', 'assignee:id,name']))])
            : $this->refused($problems);
    }

    /** The tasks it already opened stay where they are. */
    public function destroy(Request $request, int $standing): JsonResponse
    {
        $row = StandingTasks::openTo($request->user())->find($standing);

        if (! $row instanceof LegalStandingTask) {
            return $this->notThere();
        }

        $this->standing->remove($row, $request->user());

        return response()->json(['data' => ['id' => $standing]]);
    }

    /** @return array<string, list<mixed>> */
    private static function fields(): array
    {
        return [
            'title' => ['required', 'string', 'max:255', 'regex:/\S/'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'cadence' => ['required', Rule::in(Recurrence::ALL)],
            'hour' => ['sometimes', 'integer', 'between:0,23'],
            // 0 is Sunday.
            'weekday' => ['required_if:cadence,'.Recurrence::WEEKLY, 'nullable', 'integer', 'between:0,6'],
            'day_of_month' => [
                'required_if:cadence,'.implode(',', [Recurrence::MONTHLY, Recurrence::QUARTERLY, Recurrence::ANNUAL]),
                'nullable', 'integer', 'between:1,'.Recurrence::LAST_SAFE_DAY,
            ],
            'month' => ['sometimes', 'nullable', 'integer', Rule::when(
                static fn ($input): bool => $input->cadence === Recurrence::QUARTERLY,
                'between:1,3',
                'between:1,12',
            )],
            'days_to_do_it' => ['sometimes', 'nullable', 'integer', 'between:0,366'],
            'assigned_to' => ['required', 'integer'],
            'company_id' => ['sometimes', 'nullable', 'integer'],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    private function present(LegalStandingTask $row): array
    {
        $entity = $row->legalEntity;
        $zone = $this->clock->zoneOf($entity)['zone'];

        return [
            'id' => (int) $row->id,
            'entity' => ['id' => (int) $entity->id, 'name' => $entity->displayName('en'), 'name_ar' => $entity->displayName('ar')],
            'company' => $row->company?->only(['id', 'name']),
            'title' => (string) $row->title,
            'detail' => $row->detail,
            'cadence' => Worded::of('cadence', (string) $row->cadence),
            'hour' => $row->hour,
            'weekday' => $row->weekday,
            'day_of_month' => $row->day_of_month,
            'month' => $row->month,
            'zone' => $zone,
            'days_to_do_it' => $row->days_to_do_it,
            'enabled' => $row->enabled,
            'owner' => $row->owner?->only(['id', 'name']),
            'assignee' => $row->assignee?->only(['id', 'name']),
            'next_on' => $row->enabled ? $this->standing->nextOn($row, $entity, CarbonImmutable::now()) : null,
            'last' => $row->last_fired_at === null ? null : [
                'at' => $row->last_fired_at->toIso8601String(),
                // The day it was due, where it was made on a later one.
                'late_since' => Turn::lateSince($row->last_due_on?->toDateString(), $row->last_fired_at->setTimezone($zone)),
                // Still null while the turn is being done.
                'outcome' => $row->last_outcome === null ? null : Worded::of('standing_outcome', (string) $row->last_outcome),
                'why' => $row->last_why === null ? null : Refusal::explain([(string) $row->last_why])[0],
                'task_id' => $row->last_task_id === null ? null : (int) $row->last_task_id,
            ],
        ];
    }

    private function notThere(): JsonResponse
    {
        return response()->json([
            'message' => __('monitoring.standing_task_not_found', [], 'en'),
            'message_ar' => __('monitoring.standing_task_not_found', [], 'ar'),
        ], 404);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Monitoring\Restatements;
use App\Domain\Legal\Worded;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Models\LegalMonitoringRun;
use App\Models\LegalRestatement;
use App\Models\LegalRuleVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What was looked at, when, for which entity, and what came of it.
 *
 * Read through the entity's own scope. A pass that did not finish is in the list with its reason,
 * because a night nobody looked at must not read as a night nothing was wrong.
 */
final class MonitoringRunController extends Controller
{
    use SaysWhyRefused;

    public function index(Request $request): JsonResponse
    {
        $only = $request->validate([
            'entity' => ['sometimes', 'nullable', 'integer'],
            'subject' => ['sometimes', 'nullable', 'string', 'max:48'],
            'state' => ['sometimes', 'nullable', Rule::in(LegalMonitoringRun::STATES)],
        ]);

        $rows = LegalMonitoringRun::query()
            ->when($only['entity'] ?? null, fn ($q, $id) => $q->where('legal_entity_id', (int) $id))
            ->when($only['subject'] ?? null, fn ($q, $subject) => $q->where('subject', $subject))
            ->when($only['state'] ?? null, fn ($q, $state) => $q->where('state', $state))
            ->with('legalEntity:id,name,name_ar,short_name')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(50);

        return response()->json([
            'data' => array_map(self::present(...), $rows->items()),
            'meta' => ['total' => $rows->total(), 'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage()],
        ]);
    }

    /** What was settled under a version of a rule that another now governs. */
    public function restatements(Request $request): JsonResponse
    {
        $only = $request->validate([
            'entity' => ['sometimes', 'nullable', 'integer'],
            'state' => ['sometimes', 'nullable', Rule::in([LegalRestatement::OPEN, ...LegalRestatement::ANSWERS])],
        ]);

        $rows = LegalRestatement::query()
            ->when($only['entity'] ?? null, fn ($q, $id) => $q->where('legal_entity_id', (int) $id))
            ->when($only['state'] ?? null, fn ($q, $state) => $q->where('state', $state))
            ->with(['legalEntity:id,name,name_ar,short_name', 'wasUnder.rule', 'nowUnder.rule', 'reviewer:id,name'])
            ->orderByDesc('noticed_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return response()->json(['data' => $rows->map(self::restatement(...))->all()]);
    }

    public function answer(Request $request, int $restatement, Restatements $restatements): JsonResponse
    {
        $data = $request->validate([
            'answer' => ['required', Rule::in(LegalRestatement::ANSWERS)],
            'note' => ['required', 'string', 'max:4000'],
        ]);

        $row = LegalRestatement::query()->findOrFail($restatement);

        [$answered, $problems] = $restatements->answer($row, $request->user(), $data['answer'], $data['note']);

        return $answered === null
            ? $this->refused($problems)
            : response()->json(['data' => self::restatement($answered->load(['legalEntity:id,name,name_ar,short_name', 'wasUnder.rule', 'nowUnder.rule', 'reviewer:id,name']))]);
    }

    /** @return array<string, mixed> */
    public static function present(LegalMonitoringRun $run): array
    {
        return [
            'id' => (int) $run->id,
            'entity' => $run->legalEntity?->only(['id', 'name', 'name_ar']),
            'subject' => Worded::of('subject', $run->subject),
            'slot' => $run->slot,
            'cause' => Worded::of('run_cause', $run->cause),
            'state' => Worded::of('run_state', $run->state),
            'why' => $run->why === null ? null : Worded::of('run_why', $run->why),
            'found' => $run->found,
            'touched' => $run->touched,
            'research' => Worded::of('research', $run->research),
            'started_at' => $run->started_at->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private static function restatement(LegalRestatement $row): array
    {
        $version = static fn (?LegalRuleVersion $v): ?array => $v === null ? null : [
            'id' => (int) $v->id,
            'version_label' => $v->version_label,
            'rule' => $v->rule?->only(['id', 'key', 'title', 'title_ar']),
            'effective_from' => $v->effective_from?->toDateString(),
        ];

        return [
            'id' => (int) $row->id,
            'entity' => $row->legalEntity?->only(['id', 'name', 'name_ar']),
            'subject_type' => $row->subject_type,
            'subject_id' => (int) $row->subject_id,
            'period_key' => $row->period_key,
            'was_under' => $version($row->wasUnder),
            'now_under' => $version($row->nowUnder),
            'state' => Worded::of('restatement', $row->state),
            'noticed_at' => $row->noticed_at->toIso8601String(),
            'reviewed_by' => $row->reviewer?->name,
            'reviewed_at' => $row->reviewed_at?->toIso8601String(),
            'review_note' => $row->review_note,
        ];
    }
}

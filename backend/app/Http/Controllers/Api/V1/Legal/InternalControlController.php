<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Modules\Controls\ControlRegister;
use App\Domain\Legal\Modules\Controls\ControlVocabulary as Words;
use App\Domain\Legal\Modules\Controls\InternalControls;
use App\Domain\Legal\Modules\Evidence\EvidenceDisclosure;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Models\ComplianceControl;
use App\Models\ComplianceControlException;
use App\Models\ComplianceControlTest;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One entity's internal controls: how each is defined, when it was tested, and what is still open. */
class InternalControlController extends Controller
{
    use AnswersForCompliance;

    private const WITH = ['owner:id,name', 'obligation.rule', 'risk', 'tests.tester:id,name', 'exceptions.legalEntity', 'exceptions.owner:id,name', 'exceptions.closer:id,name'];

    public function __construct(
        private readonly ControlRegister $register,
        private readonly InternalControls $controls,
    ) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $rows = ComplianceControl::query()
            ->where('legal_entity_id', $entity->id)
            ->when(! $request->boolean('include_retired'), fn ($q) => $q->active())
            ->with(self::WITH)
            ->orderBy('control_key')
            ->get();

        return response()->json([
            'data' => $rows->map(fn (ComplianceControl $control): array => $this->control($control, $request))->all(),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'coverage' => $this->controls->coverage((new EntityClock)->date($entity), entityId: (int) $entity->id),
                'window_days' => InternalControls::DEFAULT_WINDOW_DAYS,
                'words' => [
                    'frequencies' => self::choices(Words::frequencyLabels()),
                    'results' => self::choices(Words::resultLabels()),
                    'severities' => self::choices(Words::severityLabels()),
                    'exception_states' => self::choices(Words::exceptionLabels()),
                    'parts' => self::choices(Words::partLabels()),
                ],
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'control_key' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:255'],
            ...self::sharedRules(),
        ]);

        [$control, $problems] = $this->register->define($entity, $data, $this->reader($request));

        return $control === null ? $this->refused($problems) : $this->answer($request, $control, 201);
    }

    public function update(Request $request, LegalEntity $entity, ComplianceControl $control): JsonResponse
    {
        $this->sameEntity($entity, $control);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'max:16'],
            ...self::sharedRules(),
        ]);

        [$revised, $problems] = $this->register->revise($control, $data, $this->reader($request));

        return $revised === null ? $this->refused($problems) : $this->answer($request, $revised);
    }

    public function recordTest(Request $request, LegalEntity $entity, ComplianceControl $control): JsonResponse
    {
        $this->sameEntity($entity, $control);

        $data = $request->validate([
            'result' => ['required', 'string', 'max:16'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d'],
            'document_ids' => ['sometimes', 'array', 'max:50'],
            'document_ids.*' => ['integer'],
            'examined' => ['sometimes', 'array', 'max:50'],
            'examined.*' => ['nullable', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'severity' => ['sometimes', 'string', 'max:16'],
        ]);

        [$test, $problems] = $this->register->recordTest($control, $data, $this->reader($request));

        return $test === null ? $this->refused($problems) : $this->answer($request, $control->refresh(), 201);
    }

    public function planRemediation(Request $request, LegalEntity $entity, ComplianceControlException $exception): JsonResponse
    {
        $this->sameEntity($entity, $exception);

        $data = $request->validate([
            'owner_user_id' => ['sometimes', 'nullable', 'integer'],
            'remediation_plan' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'target_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'severity' => ['sometimes', 'string', 'max:16'],
        ]);

        [$planned, $problems] = $this->register->plan($exception, $data, $this->reader($request));

        return $planned === null ? $this->refused($problems) : $this->answer($request, $planned->control);
    }

    public function closeException(Request $request, LegalEntity $entity, ComplianceControlException $exception): JsonResponse
    {
        $this->sameEntity($entity, $exception);

        $data = $request->validate(['remediation_document_id' => ['required', 'integer']]);
        [$closed, $problems] = $this->register->close($exception, (int) $data['remediation_document_id'], $this->reader($request));

        return $closed === null ? $this->refused($problems) : $this->answer($request, $closed->control);
    }

    private function answer(Request $request, ComplianceControl $control, int $status = 200): JsonResponse
    {
        $body = [
            'data' => $this->control($control->load(self::WITH), $request),
            'meta' => ['legal_entity_id' => (int) $control->legal_entity_id],
        ];

        return $status === 201 ? response()->json($body, 201) : response()->json($body);
    }

    /** @return array<string, mixed> */
    private function control(ComplianceControl $control, Request $request): array
    {
        $documents = EvidenceDisclosure::visibleTo($this->reader($request));
        $tests = $control->tests->sortByDesc(static fn (ComplianceControlTest $test): string => $test->tested_on->toDateString().'#'.str_pad((string) $test->id, 20, '0', STR_PAD_LEFT));

        return [
            'id' => (int) $control->id,
            'control_key' => $control->control_key,
            'title' => $control->title,
            'title_ar' => $control->title_ar,
            'objective' => $control->objective,
            'objective_ar' => $control->objective_ar,
            'status' => $control->status,
            'missing' => $control->missingParts(),
            'complete' => $control->isComplete(),
            'obligation' => $control->obligation === null ? null : [
                'id' => (int) $control->obligation->id,
                'title' => $control->obligation->rule?->title,
                'title_ar' => $control->obligation->rule?->title_ar ?? $control->obligation->rule?->title,
            ],
            'risk' => $this->risk($control->risk, RiskDisclosure::visibleTo($this->reader($request))),
            'owner' => $control->owner === null ? null : ['id' => (int) $control->owner->id, 'name' => $control->owner->name],
            'required_evidence' => $control->required_evidence ?? [],
            'test_frequency' => $control->test_frequency,
            'tests' => $tests->take(24)->map(fn (ComplianceControlTest $test): array => [
                'id' => (int) $test->id,
                'result' => $test->result,
                'tested_on' => $test->tested_on->toDateString(),
                'tested_by' => $test->tester?->name,
                'period_start' => $test->period_start->toDateString(),
                'period_end' => $test->period_end->toDateString(),
                'examined' => $this->examined($test, $documents),
                'note' => $test->note,
            ])->values()->all(),
            'exceptions' => $control->exceptions->sortByDesc('id')->map(fn (ComplianceControlException $row): array => [
                'id' => (int) $row->id,
                'state' => $row->state,
                'severity' => $row->severity,
                'description' => $row->description,
                'description_ar' => $row->description_ar,
                'owner' => $row->owner === null ? null : ['id' => (int) $row->owner->id, 'name' => $row->owner->name],
                'remediation_plan' => $row->remediation_plan,
                'target_date' => $row->target_date?->toDateString(),
                'overdue' => $row->isOverdue(),
                'closed_by' => $row->closer?->name,
                'closed_at' => $row->closed_at?->toIso8601String(),
                'proof' => $this->proof($row, $documents),
                // Whoever ran the test may not close what it found, so the page says so to them.
                'may_close' => $row->isOpen() && (int) $row->tested_by !== (int) $this->reader($request)->id,
            ])->values()->all(),
        ];
    }

    /**
     * A risk's title says what happened and to whom, so it costs here what it costs in the risk register.
     *
     * @return array<string, mixed>|null
     */
    private function risk(?LegalRisk $risk, RiskDisclosure $may): ?array
    {
        return $risk === null ? null : [
            'id' => (int) $risk->id,
            'title' => $may->parties ? $risk->title : null,
            'title_ar' => $may->parties ? $risk->title_ar ?? $risk->title : null,
            'withheld' => ! $may->parties,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function examined(ComplianceControlTest $test, EvidenceDisclosure $documents): array
    {
        return array_values(array_map(function (mixed $item) use ($test, $documents): array {
            if (! is_array($item)) {
                return ['what' => (string) $item, 'document' => null, 'version' => null];
            }

            $id = (int) ($item['legal_document_id'] ?? 0);

            return [
                'what' => $item['what'] ?? null,
                'document' => $id === 0 ? null : $documents->document($this->documentOf((int) $test->legal_entity_id, $id)),
                'version' => $item['version'] ?? null,
            ];
        }, $test->evidence_examined ?? []));
    }

    /** @return array<string, mixed>|null */
    private function proof(ComplianceControlException $row, EvidenceDisclosure $documents): ?array
    {
        $cited = ControlRegister::documentIn($row->remediation_evidence_reference);

        if ($cited === null) {
            return $row->remediation_evidence_reference === null ? null : ['what' => $row->remediation_evidence_reference, 'document' => null];
        }

        return [
            'what' => null,
            'document' => $documents->document($this->documentOf((int) $row->legal_entity_id, $cited['id'])),
            'version' => $cited['version'],
        ];
    }

    private function documentOf(int $entityId, int $id): ?LegalDocument
    {
        return LegalDocument::query()->where('legal_entity_id', $entityId)->with('attachment')->find($id);
    }

    /** @return array<string, list<string>> */
    private static function sharedRules(): array
    {
        return [
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'objective' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'objective_ar' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'legal_obligation_id' => ['sometimes', 'nullable', 'integer'],
            'legal_risk_id' => ['sometimes', 'nullable', 'integer'],
            'owner_user_id' => ['sometimes', 'nullable', 'integer'],
            'required_evidence' => ['sometimes', 'array', 'max:20'],
            'required_evidence.*' => ['nullable', 'string', 'max:255'],
            'test_frequency' => ['sometimes', 'nullable', 'string', 'max:16'],
        ];
    }
}

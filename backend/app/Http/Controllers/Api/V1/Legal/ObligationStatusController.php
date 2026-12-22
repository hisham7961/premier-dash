<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\ControlTower;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Status\ConfirmedCritical;
use App\Domain\Legal\Status\EvaluationReplay;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Status\StatusJudgement;
use App\Domain\Legal\Status\StatusReport;
use App\Domain\Legal\Status\UncoveredRegister;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForAnObligation;
use App\Http\Controllers\Controller;
use App\Models\CountryPack;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What is met, on what evidence, since when, how fresh it is, and what nobody knows.
 */
final class ObligationStatusController extends Controller
{
    use AnswersForAnObligation;

    public function __construct(private readonly StatusReport $report) {}

    /** Every entity this reader reaches, with what is confirmed wrong ahead of any share. */
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->report->overview(), 'meta' => StatusReport::method()]);
    }

    public function show(Request $request, LegalEntity $legalEntity): JsonResponse
    {
        $only = $request->validate([
            'status' => ['sometimes', 'nullable', Rule::in(LegalObligation::STATUSES)],
            'topic' => ['sometimes', 'nullable', Rule::in(CountryPack::TOPICS)],
            'due' => ['sometimes', 'nullable', Rule::in(StatusReport::DUE)],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'activity_code' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $report = $this->report->of($legalEntity, $only);

        return response()->json([
            'data' => $report,
            'meta' => StatusReport::method() + [
                'limit' => StatusReport::LIMIT,
                'due' => StatusReport::DUE,
                'due_soon_days' => ControlTower::DUE_SOON_DAYS,
                // How far the texts behind each rule were checked, once per rule version.
                'rule_trust' => (object) RuleProvenance::of(array_map(
                    static fn (array $row): ?int => $row['rule_version']['id'] ?? null,
                    $report['rows'],
                )),
            ],
        ]);
    }

    /** What nobody has told this platform about one entity, and whose move each piece is. */
    public function missing(LegalEntity $legalEntity, MissingFacts $missing, ConfirmedCritical $critical): JsonResponse
    {
        return response()->json([
            'data' => ['confirmed_critical' => $critical->findings([(int) $legalEntity->id])] + $missing->register($legalEntity),
        ]);
    }

    /** Where there is no approved rule to say anything for one entity. */
    public function uncovered(
        LegalEntity $legalEntity,
        UncoveredRegister $uncovered,
        ConfirmedCritical $critical,
        EntityClock $clock,
    ): JsonResponse {
        return response()->json([
            'data' => ['confirmed_critical' => $critical->findings([(int) $legalEntity->id])]
                + $uncovered->of($legalEntity, $clock->today($legalEntity)->toDateString()),
        ]);
    }

    /** Every answer one obligation was given, newest first, each with what caused it. */
    public function history(int $obligation): JsonResponse
    {
        $row = $this->obligation($obligation);

        if (! $row instanceof LegalObligation) {
            return $this->notThere();
        }

        $rows = $row->evaluations()
            ->with(['actor:id,name', 'ruleVersion:id,legal_rule_id,version_label,status,effective_from,effective_to'])
            ->orderByDesc('sequence')
            ->paginate(50);

        return response()->json([
            'data' => array_map(self::entry(...), $rows->items()),
            'meta' => [
                'total' => $rows->total(),
                'per_page' => $rows->perPage(),
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'causes' => LegalObligationEvaluation::CAUSES,
            ],
        ]);
    }

    /** Works one old answer out again from what was kept with it. Writes nothing. */
    public function replay(int $obligation, int $evaluation, EvaluationReplay $replay): JsonResponse
    {
        $kept = $this->obligation($obligation)?->evaluations()->whereKey($evaluation)->first();

        if (! $kept instanceof LegalObligationEvaluation) {
            return $this->notThere();
        }

        $again = $replay->replay($kept);

        return response()->json([
            'data' => [
                'evaluation' => self::entry($kept),
                'verdict' => $again['verdict'],
                'said' => [
                    'en' => (string) __('monitoring.replay.'.$again['verdict'], [], 'en'),
                    'ar' => (string) __('monitoring.replay.'.$again['verdict'], [], 'ar'),
                ],
                'status' => $again['status'],
                'because' => $again['because'] === null ? null : StatusJudgement::explain($again['because']),
                'applicability' => $again['applicability'],
                'problems' => $again['problems'],
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private static function entry(LegalObligationEvaluation $kept): array
    {
        return [
            'id' => (int) $kept->id,
            'sequence' => (int) $kept->sequence,
            'evaluated_at' => $kept->evaluated_at?->toIso8601String(),
            'judged_on' => $kept->judged_on?->toDateString(),
            'cause' => (string) $kept->cause,
            'caused_by' => $kept->actor?->name,
            'applicability' => (string) $kept->applicability,
            'status' => (string) $kept->compliance_status,
            'worked_out_status' => (string) $kept->computed_status,
            'because' => StatusJudgement::explain((string) $kept->status_because),
            'due_on' => $kept->due_on?->toDateString(),
            'rule_version_id' => $kept->rule_version_id === null ? null : (int) $kept->rule_version_id,
            'rule_version' => $kept->ruleVersion?->version_label,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Risk\PenaltyEstimates;
use App\Domain\Legal\Risk\PenaltySchedule;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskProblems;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\LegalEntity;
use App\Models\LegalPenaltyEstimate;
use App\Models\LegalRisk;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What approved penalty rules say one risk could cost.
 *
 * A rule's own terms are public law and go to anybody who may read the register. How late this
 * company was, what it did not pay and what that comes to are its money: together with the terms
 * they are the amount, so without the grant for amounts none of them is sent.
 */
final class LegalPenaltyEstimateController extends Controller
{
    public function __construct(private readonly PenaltyEstimates $estimates) {}

    /** The penalty rules that governed on the day of the breach, and what each needs to be told. */
    public function rules(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate(['late_from' => ['sometimes', 'nullable', 'date_format:Y-m-d']]);

        return response()->json([
            'data' => $this->estimates->rulesFor($risk, $data['late_from'] ?? null),
            'meta' => [
                'legal_risk_id' => (int) $risk->id,
                'note' => 'Only rules that have been approved are listed, as they stood on the day named.',
                'note_ar' => 'لا تُدرج إلا القواعد المعتمدة، كما كانت في اليوم المذكور.',
            ],
        ]);
    }

    public function index(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $disclosure = RiskDisclosure::visibleTo($this->user($request));

        return response()->json([
            'data' => array_map(
                fn (array $row): array => $this->present($row['estimate'], $row['reproduces'], $disclosure),
                $this->estimates->historyOf($risk),
            ),
            'meta' => [
                'legal_risk_id' => (int) $risk->id,
                'may_read_financial_exposure' => $disclosure->exposure,
                ...self::note(),
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate([
            'legal_rule_version_id' => ['required', 'integer'],
            'late_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'late_until' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'times' => ['sometimes', 'nullable', 'integer', 'between:1,1000000'],
            'base_amount' => ['sometimes', 'nullable', 'decimal:0,6'],
            'base_currency' => ['sometimes', 'nullable', ...Currency::codeRules()],
        ]);

        [$estimate, $problems] = $this->estimates->estimate(
            $risk,
            (int) $data['legal_rule_version_id'],
            $data,
            $this->user($request),
        );

        if ($estimate === null) {
            return response()->json([
                'error' => 'unprocessable',
                'problems' => $problems,
                'details' => RiskProblems::explain($problems),
            ], 422);
        }

        $estimate->load(['ruleVersion.rule', 'ruleVersion.packVersion.pack', 'ruleVersion.sourceVersions', 'recorder:id,name']);

        return response()->json([
            'data' => $this->present(
                $estimate,
                $this->estimates->reproduces($estimate),
                RiskDisclosure::visibleTo($this->user($request)),
            ),
            'meta' => self::note(),
        ], 201);
    }

    /** @return array<string, mixed> */
    private function present(LegalPenaltyEstimate $estimate, ?bool $reproduces, RiskDisclosure $disclosure): array
    {
        $version = $estimate->ruleVersion;
        $rule = $version?->rule;
        $working = is_array($estimate->working) ? $estimate->working : [];
        [$schedule] = PenaltySchedule::read(is_array($version?->outcome) ? $version->outcome : []);

        return [
            'id' => (int) $estimate->id,
            'governed_on' => $estimate->governed_on?->toDateString(),
            'rule' => $version instanceof LegalRuleVersion && $rule instanceof LegalRule
                ? RuleCitation::of($rule, $version, (int) $version->packVersion?->pack?->jurisdiction_id)
                : null,
            'terms' => $schedule?->terms(),
            'figures' => $disclosure->exposure ? [
                'low' => Money::of((string) $estimate->low, (string) $estimate->currency)->toResponseString(),
                'high' => Money::of((string) $estimate->high, (string) $estimate->currency)->toResponseString(),
                'is_range' => bccomp((string) $estimate->low, (string) $estimate->high, 6) !== 0,
                'currency' => $estimate->currency,
                'base' => $working['base'] ?? null,
                'base_currency' => $working['base_currency'] ?? null,
                'late_from' => $working['late_from'] ?? null,
                'late_until' => $working['late_until'] ?? null,
                'days_late' => $working['days_late'] ?? null,
                'times' => $working['times'] ?? null,
                'periods' => $working['periods'] ?? null,
                'reached_the_cap' => $working['reached_the_cap'] ?? null,
            ] : null,
            'exposure_withheld' => ! $disclosure->exposure,

            // Worked out again as this answer was written, from the version it names. Null where the
            // way of reading a schedule has changed since, which is neither yes nor no.
            'comes_out_the_same' => $reproduces,
            'recorded_at' => $estimate->recorded_at?->toJSON(),
            'recorded_by' => $estimate->recorder?->name,
        ];
    }

    /** @return array{note: string, note_ar: string} */
    private static function note(): array
    {
        return [
            'note' => 'An estimate of what an approved rule would charge. No authority has imposed it, and it is not an admission of fault.',
            'note_ar' => 'تقدير لما تفرضه قاعدة معتمدة. لم تفرضه أي جهة، وليس إقراراً بخطأ.',
        ];
    }

    private function belongsTo(LegalRisk $risk, LegalEntity $entity): void
    {
        abort_unless((int) $risk->legal_entity_id === (int) $entity->id, 404);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

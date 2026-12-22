<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailPolicy;
use Carbon\CarbonImmutable;

/**
 * What the policies would answer, asked without anything happening.
 *
 * The same evaluator the gate uses, given the same policies, so that a preview cannot say one thing
 * and the gate another. It writes nothing, asks for no approval and tells nobody.
 *
 * A version nobody has approved can be tried here. It takes the place of the one it would replace,
 * and every other policy goes on speaking beside it, because that is what would happen.
 */
final class GuardrailPreview
{
    /** How many past operations one answer weighs. The rest are counted and said to be left out. */
    public const MOST = 300;

    /** How many answers are spelled out. */
    public const LISTED = 50;

    /** @var array<string, array{live: list<LivePolicy>, unrunnable: list<array{policy_id: int, version_number: int, title: string, title_ar: string, reason: string}>}> */
    private array $policiesFor = [];

    private readonly GuardrailEvaluator $now;

    private readonly GuardrailEvaluator $then;

    public function __construct(
        private readonly UnitReader $units,
        private readonly PolicyReader $policies,
        ReadsFindings $registers,
        IntegrationSignal $integration,
    ) {
        $once = new FindingsOnce($registers);

        $this->now = new GuardrailEvaluator($once, $integration);

        // Whether the accounts were arriving on a day last month is not recorded anywhere, so a past
        // operation is not judged on it. The answer says so.
        $this->then = new GuardrailEvaluator($once, new IntegrationSignal);
    }

    /**
     * What each operation would meet if somebody tried it this minute, for each company it can be
     * about.
     *
     * Companies of one legal person are asked separately, since a policy may cover one of them, and
     * those that answer alike are then said together.
     *
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @param  list<string>|null  $operations
     * @return list<array{operation: string, unit: GuardedUnit, assessment: Assessment}>
     */
    public function rightNow(array $companyIds, array $legalEntityIds, ?array $operations = null, ?TriedVersion $tried = null): array
    {
        $asOf = CarbonImmutable::now();
        $answers = [];

        foreach ($operations ?? GuardedOperation::keys() as $operation) {
            $perCompany = GuardedOperation::catalogue()[$operation]['scope'] === GuardedOperation::PER_COMPANY;

            foreach ($this->units->of($companyIds, $legalEntityIds) as $unit) {
                $asked = $perCompany && $unit->companyIds !== []
                    ? array_map(static fn (int $company): GuardedUnit => new GuardedUnit($unit->legalEntityId, [$company]), $unit->companyIds)
                    : [$unit];

                foreach ($this->alike($asked, $operation, $asOf, $tried) as $answer) {
                    $answers[] = $answer;
                }
            }
        }

        return $answers;
    }

    /**
     * What would have been answered to things that were really done.
     *
     * @param  list<PastOperation>  $operations  newest first
     * @return array{
     *     looked_at: int,
     *     left_out: int,
     *     by_operation: list<array{operation: string, looked_at: int, now: array<string, int>, tried: array<string, int>|null}>,
     *     different: int,
     *     answers: list<array{past: PastOperation, assessment: Assessment, before: string|null}>,
     *     not_listed: int
     * }
     */
    public function over(array $operations, ?TriedVersion $tried = null): array
    {
        $weighed = array_slice($operations, 0, self::MOST);
        $counts = [];
        $answers = [];
        $different = 0;
        $notListed = 0;

        foreach ($weighed as $past) {
            $today = $this->answersTo($past, null);
            $then = $tried === null ? $today : $this->answersTo($past, $tried);

            $counts[$past->operation] ??= ['looked_at' => 0, 'now' => self::none(), 'tried' => self::none()];
            $counts[$past->operation]['looked_at']++;
            $counts[$past->operation]['now'][self::firmest($today)]++;
            $counts[$past->operation]['tried'][self::firmest($then)]++;

            if (self::firmest($today) !== self::firmest($then)) {
                $different++;
            }

            foreach ($then as $index => $assessment) {
                $before = $today[$index]->effect;

                // Listed where there is something to read: it would not simply have gone ahead, or
                // it would have been answered otherwise than it is today.
                if ($assessment->effect === LegalGuardrailDecision::PROCEEDED && $before === $assessment->effect) {
                    continue;
                }

                if (! $past->listed || count($answers) >= self::LISTED) {
                    $notListed++;

                    continue;
                }

                $answers[] = ['past' => $past, 'assessment' => $assessment, 'before' => $tried === null ? null : $before];
            }
        }

        $byOperation = [];

        foreach (GuardedOperation::keys() as $operation) {
            if (isset($counts[$operation])) {
                $byOperation[] = [
                    'operation' => $operation,
                    'looked_at' => $counts[$operation]['looked_at'],
                    'now' => $counts[$operation]['now'],
                    'tried' => $tried === null ? null : $counts[$operation]['tried'],
                ];
            }
        }

        return [
            'looked_at' => count($weighed),
            'left_out' => count($operations) - count($weighed),
            'by_operation' => $byOperation,
            'different' => $different,
            'answers' => $answers,
            'not_listed' => $notListed,
        ];
    }

    /**
     * The companies and legal persons a policy reaches, within what this reader may see.
     *
     * @param  list<int>  $companyIds  what the reader has selected
     * @param  list<int>  $legalEntityIds
     * @return array{0: list<int>, 1: list<int>}
     */
    public function reachOf(LegalGuardrailPolicy $policy, array $companyIds, array $legalEntityIds): array
    {
        return match ($policy->scope_kind) {
            LegalGuardrailPolicy::SCOPE_COMPANY => [array_values(array_intersect($companyIds, [(int) $policy->company_id])), []],
            LegalGuardrailPolicy::SCOPE_LEGAL_ENTITY => [[], array_values(array_intersect($legalEntityIds, [(int) $policy->legal_entity_id]))],
            default => [$companyIds, $legalEntityIds],
        };
    }

    /**
     * @param  list<GuardedUnit>  $units
     * @return list<array{operation: string, unit: GuardedUnit, assessment: Assessment}>
     */
    private function alike(array $units, string $operation, CarbonImmutable $asOf, ?TriedVersion $tried): array
    {
        $groups = [];

        foreach ($units as $unit) {
            $assessment = $this->now->assess($unit, $operation, $this->policiesAbout($unit, $tried), $asOf);
            $key = implode('|', [
                $assessment->effect, $assessment->finding, $assessment->mode->policy?->versionId ?? 'none',
                $assessment->mode->policy?->policyId ?? 'none', $assessment->findingsDigest(),
            ]);

            $groups[$key] ??= ['companies' => [], 'entity' => $unit->legalEntityId, 'assessment' => $assessment];
            $groups[$key]['companies'] = [...$groups[$key]['companies'], ...$unit->companyIds];
        }

        return array_values(array_map(static fn (array $group): array => [
            'operation' => $operation,
            'unit' => new GuardedUnit($group['entity'], $group['companies']),
            'assessment' => $group['assessment'],
        ], $groups));
    }

    /** @return list<Assessment> */
    private function answersTo(PastOperation $past, ?TriedVersion $tried): array
    {
        return array_map(
            fn (GuardedUnit $unit): Assessment => $this->then->assess($unit, $past->operation, $this->policiesAbout($unit, $tried), $past->at),
            $this->units->of($past->companyIds, $past->legalEntityIds),
        );
    }

    /** @return array{live: list<LivePolicy>, unrunnable: list<array{policy_id: int, version_number: int, title: string, title_ar: string, reason: string}>} */
    private function policiesAbout(GuardedUnit $unit, ?TriedVersion $tried): array
    {
        $key = ($unit->legalEntityId ?? 'none').':'.implode(',', $unit->companyIds);

        $policies = $this->policiesFor[$key] ??= $this->policies->inForce(
            $unit->companyIds,
            $unit->legalEntityId === null ? [] : [$unit->legalEntityId],
        );

        if ($tried === null) {
            return $policies;
        }

        $others = static fn (LivePolicy $policy): bool => $policy->policyId !== $tried->policy->policyId;

        return [
            'live' => [
                ...array_values(array_filter($policies['live'], $others)),
                ...($tried->endsIt ? [] : [$tried->policy]),
            ],
            'unrunnable' => array_values(array_filter(
                $policies['unrunnable'],
                static fn (array $row): bool => $row['policy_id'] !== $tried->policy->policyId,
            )),
        ];
    }

    /** @param  list<Assessment>  $assessments */
    private static function firmest(array $assessments): string
    {
        $firmest = LegalGuardrailDecision::PROCEEDED;

        foreach ($assessments as $assessment) {
            if (array_search($assessment->effect, LegalGuardrailDecision::EFFECTS, true) > array_search($firmest, LegalGuardrailDecision::EFFECTS, true)) {
                $firmest = $assessment->effect;
            }
        }

        return $firmest;
    }

    /** @return array<string, int> */
    private static function none(): array
    {
        return [
            LegalGuardrailDecision::PROCEEDED => 0,
            LegalGuardrailDecision::WARNED => 0,
            LegalGuardrailDecision::HELD => 0,
            LegalGuardrailDecision::BLOCKED => 0,
        ];
    }
}

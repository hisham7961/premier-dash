<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Approvals\ApprovalDigest;
use App\Models\LegalGuardrailDecision;

/**
 * What the policies answer about one attempt, for one company or one legal person, and the whole of
 * how they got there. Nothing has been written yet.
 */
final readonly class Assessment
{
    public const EVERY_TIME = 'every_time';

    public const ONLY_SUGGESTED = 'only_suggested';

    public const REGISTERS_UNREAD = 'registers_could_not_be_read';

    public const POLICIES_UNREAD = 'policies_could_not_be_read';

    /** How many records a trace spells out. The rest are counted, so none is dropped in silence. */
    private const SPELLED_OUT = 50;

    /**
     * @param  list<array<string, mixed>>  $considered  every record that was read, and what came of it
     * @param  list<array{policy_id: int, version_number: int, title: string, title_ar: string, reason: string}>  $unrunnable
     * @param  list<Finding>  $relied  the records this answer rests on
     */
    public function __construct(
        public GuardedUnit $unit,
        public string $finding,
        public string $effect,
        public string $posture,
        public EffectiveMode $mode,
        public ?Finding $governing = null,
        public array $relied = [],
        public array $considered = [],
        public array $unrunnable = [],
        public ?string $detail = null,
        public ?int $ruleVersionId = null,
        public ?string $ruleVersionLabel = null,
    ) {}

    public function stops(): bool
    {
        return in_array($this->effect, LegalGuardrailDecision::STOPPED, true);
    }

    /**
     * Whether there is anything here worth writing down.
     *
     * An operation nothing concerned and no policy named is most of them, and a table of those would
     * bury the ones that matter.
     */
    public function isWorthRecording(): bool
    {
        return $this->finding !== FindingKind::NONE
            || $this->mode->policy !== null
            || $this->unrunnable !== [];
    }

    /**
     * What a release is given against, besides the policy version it names on its own.
     *
     * Only the records the answer rests on. A record nothing stops over can arrive overnight without
     * undoing what somebody agreed to in the afternoon; one that would itself have stopped the
     * operation cannot.
     */
    public function findingsDigest(): string
    {
        $records = array_map(static fn (Finding $finding): array => $finding->identity(), $this->relied);

        usort($records, static fn (array $a, array $b): int => [$a['source'], $a['id']] <=> [$b['source'], $b['id']]);

        return ApprovalDigest::of(['finding' => $this->finding, 'detail' => $this->detail, 'records' => $records]);
    }

    /** @return array<string, mixed> */
    public function toTrace(string $operation): array
    {
        return [
            'operation' => $operation,
            'legal_entity_id' => $this->unit->legalEntityId,
            'company_ids' => $this->unit->companyIds,
            'mode' => $this->mode->mode,
            'posture' => $this->posture,
            'finding' => $this->finding,
            'effect' => $this->effect,
            'policy' => $this->mode->policy?->toTrace(),
            'because' => $this->mode->because,
            'dimensions' => $this->mode->dimensions,
            'overruled' => $this->mode->overruled,
            'softens_a_firmer_policy' => $this->mode->softensAFirmerPolicy(),
            'rule_version' => $this->ruleVersionId === null ? null : [
                'id' => $this->ruleVersionId,
                'label' => $this->ruleVersionLabel,
            ],
            'governing_record' => $this->governing?->toTrace(),
            'considered' => array_slice($this->considered, 0, self::SPELLED_OUT),
            'considered_total' => count($this->considered),
            'could_not_be_run' => $this->unrunnable,
            'detail' => $this->detail,
            'vocabulary' => PolicyDefinition::VERSION,
        ];
    }

    public function released(string $by): self
    {
        return new self(
            $this->unit, $this->finding, LegalGuardrailDecision::RELEASED, $this->posture, $this->mode, $this->governing,
            $this->relied, $this->considered, $this->unrunnable, $by, $this->ruleVersionId, $this->ruleVersionLabel,
        );
    }
}

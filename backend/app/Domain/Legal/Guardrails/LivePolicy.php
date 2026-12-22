<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;

/**
 * One policy in force, held in memory so that resolving asks the database nothing.
 *
 * Built from a policy and its live version, or from a version nobody has approved yet when somebody
 * wants to know what it would do.
 */
final readonly class LivePolicy
{
    /** @param  array<string, string>  $behaviours  one of {@see Degradation::BEHAVIOURS} per situation */
    public function __construct(
        public int $policyId,
        public int $versionId,
        public int $versionNumber,
        public string $scopeKind,
        public ?int $companyId,
        public ?int $legalEntityId,
        public ?int $jurisdictionId,
        public ?string $operation,
        public ?string $violationType,
        public ?string $activityCode,
        public ?string $severity,
        public ?int $ruleVersionId,
        public ?string $ruleVersionLabel,
        public string $mode,
        public string $advice,
        public string $trigger,
        public string $title,
        public string $titleAr,
        public array $behaviours,
        public ?int $escalateAfterHours = null,
    ) {}

    public static function from(LegalGuardrailPolicy $policy, LegalGuardrailPolicyVersion $version, ?string $ruleVersionLabel = null): self
    {
        return new self(
            policyId: (int) $policy->id,
            versionId: (int) $version->id,
            versionNumber: (int) $version->version_number,
            scopeKind: (string) $policy->scope_kind,
            companyId: $policy->company_id,
            legalEntityId: $policy->legal_entity_id,
            jurisdictionId: $policy->jurisdiction_id,
            operation: $policy->operation,
            violationType: $policy->violation_type,
            activityCode: $policy->activity_code,
            severity: $policy->severity,
            ruleVersionId: $policy->legal_rule_version_id,
            ruleVersionLabel: $ruleVersionLabel,
            mode: (string) $version->mode,
            advice: (string) $version->advice,
            trigger: (string) $version->trigger,
            title: (string) $version->title,
            titleAr: (string) $version->title_ar,
            behaviours: [
                Degradation::OUTAGE => (string) $version->on_outage,
                Degradation::STALE_RULE => (string) $version->on_stale_rule,
                Degradation::INTEGRATION_UNAVAILABLE => (string) $version->on_integration_unavailable,
                Degradation::MISSING_EVIDENCE => (string) $version->on_missing_evidence,
            ],
            escalateAfterHours: $version->escalate_after_hours,
        );
    }

    public function posture(): string
    {
        return GuardrailMode::posture($this->mode, $this->advice);
    }

    /**
     * What this policy does in a situation it named, never firmer than the mode it was approved at.
     *
     * Going ahead under a policy that would otherwise have stopped somebody is told to the person
     * acting. A gap nobody hears about is how one becomes permanent.
     */
    public function postureWhen(string $situation): string
    {
        $declared = match ($this->behaviours[$situation] ?? Degradation::PROCEED) {
            Degradation::BLOCK => GuardrailMode::BLOCK,
            Degradation::HOLD => GuardrailMode::HOLD,
            default => GuardrailMode::WARN,
        };

        return GuardrailMode::gentler($declared, $this->posture());
    }

    public function speaksEveryTime(): bool
    {
        return $this->trigger === LegalGuardrailPolicyVersion::EVERY_TIME;
    }

    /** @return array<string, mixed> */
    public function toTrace(): array
    {
        return [
            'policy_id' => $this->policyId,
            'policy_version_id' => $this->versionId,
            'version_number' => $this->versionNumber,
            'title' => $this->title,
            'title_ar' => $this->titleAr,
            'scope_kind' => $this->scopeKind,
            'company_id' => $this->companyId,
            'legal_entity_id' => $this->legalEntityId,
            'jurisdiction_id' => $this->jurisdictionId,
            'operation' => $this->operation,
            'violation_type' => $this->violationType,
            'activity_code' => $this->activityCode,
            'severity' => $this->severity,
            'legal_rule_version_id' => $this->ruleVersionId,
            'rule_version_label' => $this->ruleVersionLabel,
            'mode' => $this->mode,
            'posture' => $this->posture(),
            'trigger' => $this->trigger,
            'behaviours' => $this->behaviours,
        ];
    }
}

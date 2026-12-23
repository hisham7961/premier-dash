<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;

/**
 * A version somebody wants to try before anybody agrees to it. Saved or not.
 */
final readonly class TriedVersion
{
    private function __construct(public LivePolicy $policy, public bool $endsIt) {}

    public static function of(LegalGuardrailPolicy $policy, LegalGuardrailPolicyVersion $version): self
    {
        return new self(LivePolicy::from($policy, $version, PolicyDefinition::ruleLabel($policy)), (bool) $version->ends_policy);
    }

    /**
     * What somebody has typed and not saved.
     *
     * @param  array<string, mixed>  $selectors
     * @param  array<string, mixed>  $content
     */
    public static function typed(array $selectors, array $content, ?LegalGuardrailPolicy $existing = null): self
    {
        $policy = $existing ?? new LegalGuardrailPolicy($selectors);

        return self::of($policy, new LegalGuardrailPolicyVersion([
            'version_number' => 0,
            'mode' => $content['mode'] ?? LegalGuardrailPolicyVersion::ADVISORY,
            'advice' => $content['advice'] ?? GuardrailMode::DEFAULT_ADVICE,
            'trigger' => $content['trigger'] ?? LegalGuardrailPolicyVersion::ON_FINDING,
            'title' => (string) ($content['title'] ?? ''),
            'title_ar' => (string) ($content['title_ar'] ?? ''),
            'on_outage' => $content['on_outage'] ?? Degradation::PROCEED,
            'on_stale_rule' => $content['on_stale_rule'] ?? Degradation::PROCEED,
            'on_integration_unavailable' => $content['on_integration_unavailable'] ?? Degradation::PROCEED,
            'on_missing_evidence' => $content['on_missing_evidence'] ?? Degradation::PROCEED,
        ]));
    }
}

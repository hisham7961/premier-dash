<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\Scopes\GuardrailScope;
use App\Models\Scopes\ThroughGuardrailPolicyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The policies in force that could speak about some companies and legal persons.
 *
 * Read past the reader's own scope, and bounded by the ids it is given instead. A policy governs
 * people who may not read it, and one that stopped applying because somebody narrowed their company
 * selector would be a policy anybody could switch off.
 *
 * Read from the database on every call. Nothing here is remembered between requests, because a
 * policy switched off has to stop on the next one.
 */
final class PolicyReader
{
    /**
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @return array{live: list<LivePolicy>, unrunnable: list<array{policy_id: int, version_number: int, title: string, title_ar: string, reason: string}>}
     */
    public function inForce(array $companyIds, array $legalEntityIds): array
    {
        $policies = LegalGuardrailPolicy::query()
            ->withoutGlobalScope(GuardrailScope::class)
            ->where(static function (Builder $whose) use ($companyIds, $legalEntityIds): void {
                $whose->where('scope_kind', LegalGuardrailPolicy::SCOPE_GROUP)
                    ->orWhere(static fn (Builder $q) => $q
                        ->where('scope_kind', LegalGuardrailPolicy::SCOPE_COMPANY)
                        ->whereIn('company_id', $companyIds))
                    ->orWhere(static fn (Builder $q) => $q
                        ->where('scope_kind', LegalGuardrailPolicy::SCOPE_LEGAL_ENTITY)
                        ->whereIn('legal_entity_id', $legalEntityIds));
            })
            ->with([
                'live' => static fn (HasOne $version) => $version->withoutGlobalScope(ThroughGuardrailPolicyScope::class),
                'ruleVersion.rule',
            ])
            ->orderBy('id')
            ->get();

        $live = [];
        $unrunnable = [];

        foreach ($policies as $policy) {
            /** @var LegalGuardrailPolicy $policy */
            $version = $policy->live;

            if (! $version instanceof LegalGuardrailPolicyVersion || $version->ends_policy) {
                continue;
            }

            $reason = PolicyDefinition::unrunnable($policy, $version);

            if ($reason !== null) {
                $unrunnable[] = [
                    'policy_id' => (int) $policy->id,
                    'version_number' => (int) $version->version_number,
                    'title' => (string) $version->title,
                    'title_ar' => (string) $version->title_ar,
                    'reason' => $reason,
                ];

                continue;
            }

            $live[] = LivePolicy::from($policy, $version, PolicyDefinition::ruleLabel($policy));
        }

        return ['live' => $live, 'unrunnable' => $unrunnable];
    }
}

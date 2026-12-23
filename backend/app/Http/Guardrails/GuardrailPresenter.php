<?php

declare(strict_types=1);

namespace App\Http\Guardrails;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Guardrails\Assessment;
use App\Domain\Legal\Guardrails\GuardedUnit;
use App\Domain\Legal\Guardrails\GuardrailMode;
use App\Domain\Legal\Guardrails\GuardrailVocabulary;
use App\Domain\Legal\Guardrails\ModeResolver;
use App\Domain\Legal\Guardrails\PolicyDefinition;
use App\Domain\Legal\Guardrails\PolicyState;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleName;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalGuardrailRelease;
use App\Models\LegalRuleVersion;
use App\Models\User;

/**
 * Guardrail records as a reader sees them.
 *
 * Every value that is a code goes out as the code: the words for all of them are published once, by
 * `GuardrailVocabulary`. What goes out beside them is what a client cannot know, which is the name
 * of a company, an entity or a place.
 *
 * A company is named only to a reader who holds it. One legal person can have a company its reader
 * does not, and a decision about both says that there is another without saying which.
 */
final class GuardrailPresenter
{
    /** @var array<int, array{id: int, name: string, name_ar: string}|null> */
    private array $places = [];

    /** @var array<int, array{en: string, ar: string}|null> */
    private array $rules = [];

    /** @var array<int, array{id: int, name: string, name_ar: string}>|null */
    private ?array $companies = null;

    /** @var array<int, array{id: int, name: string, name_ar: string}|null> */
    private array $entities = [];

    /** @var array<string, string>|null */
    private ?array $activities = null;

    /** @var array<string, array<string, array{en: string, ar: string}>>|null */
    private ?array $words = null;

    /** Whom the names above were read for. */
    private ?string $for = null;

    public function __construct(
        private readonly CompanyContext $scope,
        private readonly LegalEntityContext $entityScope,
    ) {}

    /**
     * One answer nobody has asked for yet.
     *
     * @return array<string, mixed>
     */
    public function answer(string $operation, GuardedUnit $unit, Assessment $assessment): array
    {
        $trace = $assessment->toTrace($operation);

        return [
            'entity' => $this->entity($unit->legalEntityId),
            ...$this->companiesOf($unit->companyIds),
            ...$this->reasoning($trace),
        ];
    }

    /** @return array<string, mixed> */
    public function decision(LegalGuardrailDecision $decision): array
    {
        $trace = is_array($decision->trace) ? $decision->trace : [];

        return [
            'id' => (int) $decision->id,
            'decided_at' => $decision->decided_at?->toIso8601String(),
            'operation' => (string) $decision->operation,
            'subject' => (string) $decision->subject_key,
            'summary' => $decision->request_summary ?? [],
            'what' => WhatItWasAbout::named((string) $decision->operation, $decision->request_summary ?? []),
            'made_by' => (string) $decision->made_by,
            'actor' => self::person($decision->actor),
            'effect' => (string) $decision->effect,
            'finding' => (string) $decision->finding,
            'posture' => (string) $decision->posture,
            'reason_en' => (string) $decision->reason_en,
            'reason_ar' => (string) $decision->reason_ar,
            'policy' => self::policyInTrace($trace),
            'rule_version' => $trace['rule_version']['label'] ?? null,
            'rule_called' => $this->ruleCalled($trace['rule_version']['id'] ?? null),
            'entity' => $this->entity($decision->legal_entity_id),
            ...$this->companiesOf($decision->company_id === null ? (array) ($trace['company_ids'] ?? []) : [$decision->company_id]),
            'releases' => $decision->releases->map(fn (LegalGuardrailRelease $release): array => $this->release($release))->all(),
        ];
    }

    /**
     * The whole of how a decision was reached, as it was written down then.
     *
     * Read from the stored trace and nothing else. What the policy says today is another question,
     * and answering this one with it would rewrite what somebody was told.
     *
     * @return array<string, mixed>
     */
    public function trace(LegalGuardrailDecision $decision): array
    {
        return $this->reasoning(is_array($decision->trace) ? $decision->trace : []);
    }

    /** @return array<string, mixed> */
    public function release(LegalGuardrailRelease $release): array
    {
        return [
            'id' => (int) $release->id,
            'kind' => (string) $release->kind,
            'reason' => (string) $release->reason,
            'basis' => $release->basis,
            'granted_by' => self::person($release->granter),
            'granted_to' => self::person($release->holder),
            'granted_at' => $release->granted_at?->toIso8601String(),
            'expires_at' => $release->expires_at?->toIso8601String(),
            'revoked_at' => $release->revoked_at?->toIso8601String(),
            'revoked_by' => self::person($release->revoker),
            'revoked_reason' => $release->revoked_reason,
            'standing' => $release->isStanding(),
        ];
    }

    /**
     * A policy, what governs, and what is waiting to.
     *
     * @return array<string, mixed>
     */
    public function policy(LegalGuardrailPolicy $policy, ?LegalGuardrailPolicyVersion $live, ?LegalGuardrailPolicyVersion $newest): array
    {
        $proposed = $newest !== null && $newest->state === LegalGuardrailPolicyVersion::PROPOSED ? $newest : null;
        $governing = PolicyState::governing($policy, $live);
        $why = $live === null ? null : PolicyDefinition::unrunnable($policy, $live);

        return [
            'id' => (int) $policy->id,
            'about' => [
                'scope_kind' => (string) $policy->scope_kind,
                'company' => $policy->company_id === null ? null : ($this->companyNames()[$policy->company_id] ?? null),
                'entity' => $this->entity($policy->legal_entity_id),
                'operation' => $policy->operation,
                'jurisdiction' => $this->place($policy->jurisdiction_id),
                'violation_type' => $policy->violation_type,
                'severity' => $policy->severity,
                'activity_code' => $policy->activity_code,
                'activity' => $policy->activity_code === null ? null : $this->activity((string) $policy->activity_code),
                'rule_version' => $policy->legal_rule_version_id === null ? null : [
                    'id' => (int) $policy->legal_rule_version_id,
                    'label' => PolicyDefinition::ruleLabel($policy),
                    'called' => $this->ruleCalled($policy->legal_rule_version_id),
                ],
            ],
            // What governs now. Null while nothing ever has.
            'state' => $governing ?? ($proposed === null ? PolicyState::NOT_AGREED : PolicyState::ofProposal($proposed->approval)),
            'in_force' => $live === null ? null : $this->version($live),
            'proposed' => $proposed === null ? null : $this->version($proposed),
            'cannot_run_because' => $why === null ? null : GuardrailVocabulary::problem($why),
        ];
    }

    /** @return array<string, mixed> */
    public function version(LegalGuardrailPolicyVersion $version): array
    {
        $approval = $version->approval;

        return [
            'id' => (int) $version->id,
            ...PolicyDefinition::said($version),
            'posture' => GuardrailMode::posture((string) $version->mode, (string) $version->advice),
            'state' => (string) $version->state,
            'restores_version' => $version->restores?->version_number,
            'proposed_by' => self::person($version->proposer),
            'proposed_at' => $version->proposed_at?->toIso8601String(),
            'in_force_from' => $version->in_force_from?->toIso8601String(),
            'in_force_until' => $version->in_force_until?->toIso8601String(),
            'put_in_force_by' => self::person($version->activator),
            'approval' => $approval === null ? null : self::approval($approval),
        ];
    }

    /** @return array<string, mixed> */
    public static function approval(Approval $approval): array
    {
        return [
            'id' => (int) $approval->id,
            'operation' => (string) $approval->operation,
            'status' => (string) $approval->status,
            'state' => PolicyState::ofProposal($approval),
            'asked_by' => self::person($approval->requester),
            'asked_at' => $approval->requested_at?->toIso8601String(),
            'decided_by' => self::person($approval->decider),
            'decided_at' => $approval->decided_at?->toIso8601String(),
            'expires_at' => $approval->expires_at?->toIso8601String(),
            'needs' => GuardrailVocabulary::decisionNeeds((string) $approval->operation),
        ];
    }

    /** @return array{id: int, name: string, name_ar: string}|null */
    public function entity(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $this->forgetSomebodyElse();

        if (! array_key_exists($id, $this->entities)) {
            /** @var LegalEntity|null $entity */
            $entity = LegalEntity::query()->find($id);

            $this->entities[$id] = $entity === null ? null : [
                'id' => (int) $entity->id,
                'name' => (string) $entity->displayName('en'),
                'name_ar' => (string) $entity->displayName('ar'),
            ];
        }

        return $this->entities[$id];
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return array{companies: list<array{id: int, name: string, name_ar: string}>, companies_not_named: int}
     */
    public function companiesOf(array $ids): array
    {
        $names = $this->companyNames();
        $named = [];

        foreach ($ids as $id) {
            if (isset($names[(int) $id])) {
                $named[] = $names[(int) $id];
            }
        }

        return ['companies' => $named, 'companies_not_named' => count($ids) - count($named)];
    }

    /**
     * The half of a trace a person can follow: which policy, why it and not another, each of the
     * seven questions with its answer, and every record that was read.
     *
     * @param  array<string, mixed>  $trace
     * @return array<string, mixed>
     */
    private function reasoning(array $trace): array
    {
        return [
            'effect' => $trace['effect'] ?? null,
            'finding' => $trace['finding'] ?? null,
            'posture' => $trace['posture'] ?? null,
            'detail' => $trace['detail'] ?? null,
            'policy' => self::policyInTrace($trace),
            'because' => $trace['because'] ?? null,
            'dimensions' => $this->dimensions((array) ($trace['dimensions'] ?? [])),
            'overruled' => array_values((array) ($trace['overruled'] ?? [])),
            'softens_a_firmer_policy' => (bool) ($trace['softens_a_firmer_policy'] ?? false),
            'rule_version' => $trace['rule_version']['label'] ?? null,
            'rule_called' => $this->ruleCalled($trace['rule_version']['id'] ?? null),
            'governing_record' => $this->record($trace['governing_record'] ?? null),
            'considered' => array_values(array_filter(array_map($this->record(...), (array) ($trace['considered'] ?? [])))),
            'considered_total' => (int) ($trace['considered_total'] ?? 0),
            'could_not_be_run' => array_values((array) ($trace['could_not_be_run'] ?? [])),
        ];
    }

    /**
     * @param  array<string, mixed>  $trace
     * @return array<string, mixed>|null
     */
    private static function policyInTrace(array $trace): ?array
    {
        $policy = $trace['policy'] ?? null;

        return is_array($policy) ? [
            'id' => $policy['policy_id'] ?? null,
            'version_id' => $policy['policy_version_id'] ?? null,
            'version_number' => $policy['version_number'] ?? null,
            'title' => $policy['title'] ?? null,
            'title_ar' => $policy['title_ar'] ?? null,
            'posture' => $policy['posture'] ?? null,
            'scope_kind' => $policy['scope_kind'] ?? null,
        ] : null;
    }

    /** @return array<string, mixed>|null */
    private function record(mixed $record): ?array
    {
        if (! is_array($record)) {
            return null;
        }

        $record['jurisdiction'] = $this->place(isset($record['jurisdiction_id']) ? (int) $record['jurisdiction_id'] : null);
        $record['rule_called'] = $this->ruleCalled($record['legal_rule_version_id'] ?? null);
        unset($record['jurisdiction_id']);

        return $record;
    }

    /**
     * A rule by its title, as every sentence names one. What was kept of a decision has its key, which
     * is for whoever compares two decisions and is nobody's name for a rule.
     *
     * @return array{en: string, ar: string}|null
     */
    private function ruleCalled(mixed $version): ?array
    {
        if ($version === null) {
            return null;
        }

        if (! array_key_exists((int) $version, $this->rules)) {
            $found = LegalRuleVersion::query()->with('rule')->find((int) $version);
            [$en, $ar] = $found?->rule === null ? [null, null] : RuleName::of($found->rule, (string) $found->version_label);
            $this->rules[(int) $version] = $en === null ? null : ['en' => $en, 'ar' => $ar];
        }

        return $this->rules[(int) $version];
    }

    /**
     * The seven questions in the order they are asked, what the policy wants and what was on
     * record, each as something to read.
     *
     * @param  array<string, array{state: string, wanted: mixed, had: mixed}>  $dimensions
     * @return list<array{key: string, state: string, wanted: array{en: string, ar: string}|null, had: array{en: string, ar: string}|null}>
     */
    private function dimensions(array $dimensions): array
    {
        $lines = [];

        foreach (ModeResolver::ORDER as $key) {
            if (! isset($dimensions[$key])) {
                continue;
            }

            $lines[] = [
                'key' => $key,
                'state' => (string) $dimensions[$key]['state'],
                'wanted' => $this->inWords($key, $dimensions[$key]['wanted'] ?? null, true),
                'had' => $this->inWords($key, $dimensions[$key]['had'] ?? null, false),
            ];
        }

        return $lines;
    }

    /** @return array{en: string, ar: string}|null */
    private function inWords(string $dimension, mixed $value, bool $wanted): ?array
    {
        if ($value === null || $value === []) {
            return null;
        }

        $this->words ??= GuardrailVocabulary::words();
        $word = fn (string $kind): array => $this->words[$kind][(string) $value] ?? self::same((string) $value);

        return match ($dimension) {
            'operation' => GuardrailVocabulary::operation((string) $value),
            'violation_type' => $word('violation_type'),
            'severity' => $word($wanted ? 'severity_threshold' : 'severity'),
            'jurisdiction' => $this->placeInWords(is_array($value) ? ($value[0] ?? null) : $value),
            'activity' => self::same(implode(', ', array_map(fn (mixed $code): string => $this->activity((string) $code), (array) $value))),
            // Which company or entity, and which rule, are said beside the table by name.
            default => null,
        };
    }

    /** @return array{en: string, ar: string}|null */
    private function placeInWords(mixed $id): ?array
    {
        $place = $this->place($id === null ? null : (int) $id);

        return $place === null ? null : ['en' => $place['name'], 'ar' => $place['name_ar']];
    }

    /** @return array{en: string, ar: string} */
    private static function same(string $text): array
    {
        return ['en' => $text, 'ar' => $text];
    }

    /** @return array{id: int, name: string, name_ar: string}|null */
    public function place(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        if (! array_key_exists($id, $this->places)) {
            /** @var Jurisdiction|null $place */
            $place = Jurisdiction::query()->find($id);

            $this->places[$id] = $place === null ? null : [
                'id' => (int) $place->id,
                'name' => (string) $place->displayName('en'),
                'name_ar' => (string) $place->displayName('ar'),
            ];
        }

        return $this->places[$id];
    }

    /**
     * What a record this reader can open calls an activity, in the language it was written in.
     *
     * A policy and a record are matched on the code, which is nobody's word for what they do. It is
     * said where no such record names it.
     */
    private function activity(string $code): string
    {
        $this->forgetSomebodyElse();

        $this->activities ??= LegalEntityFact::query()
            ->whereIn('fact_key', [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY])
            ->authoritative()
            ->orderBy('id')
            ->get()
            ->filter(static fn (LegalEntityFact $fact): bool => is_string($fact->value['code'] ?? null) && is_string($fact->value['label'] ?? null) && $fact->value['label'] !== '')
            ->mapWithKeys(static fn (LegalEntityFact $fact): array => [$fact->value['code'] => $fact->value['label']])
            ->all();

        return $this->activities[$code] ?? $code;
    }

    /** @return array<int, array{id: int, name: string, name_ar: string}> */
    private function companyNames(): array
    {
        $this->forgetSomebodyElse();

        if ($this->companies === null) {
            $this->companies = [];

            foreach (Company::query()->whereKey($this->scope->nameableCompanyIds())->get() as $company) {
                $this->companies[(int) $company->id] = [
                    'id' => (int) $company->id,
                    'name' => $company->displayName(),
                    'name_ar' => $company->displayName(),
                ];
            }
        }

        return $this->companies;
    }

    /**
     * Drop every name that was read for another reader.
     *
     * A controller can outlive the request it was built for, and this with it: in a long-lived
     * worker, and in a test. What one person may be told is no answer to the next.
     */
    private function forgetSomebodyElse(): void
    {
        $now = $this->scope->cacheFingerprint().'|'.$this->entityScope->cacheFingerprint();

        if ($this->for !== $now) {
            $this->for = $now;
            $this->companies = null;
            $this->activities = null;
            $this->entities = [];
        }
    }

    /** @return array{id: int, name: string}|null */
    private static function person(?User $user): ?array
    {
        return $user === null ? null : ['id' => (int) $user->id, 'name' => (string) $user->name];
    }
}

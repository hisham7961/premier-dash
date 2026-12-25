<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only thing that writes a guardrail policy.
 *
 * Every change is a new version, and every version waits. Saving one asks for an approval of its
 * exact words; somebody with the authority gives it or does not; and only then can it be put in
 * force. What governs in the meantime is whatever governed before.
 *
 * ## Which approval a change needs
 *
 * Turning a refusal on needs a qualified second person. So does everything that would take one off,
 * because a protection two people put in place is not one person's to remove: a gentler version of a
 * refusing policy, its end, or a new policy close enough to speak before it. Any other change needs
 * somebody who may manage these settings, which may be the person who wrote it.
 *
 * ## The owner is one of them
 *
 * Refusing people their work is the owner's decision. A change that turns it on or off is put in
 * force only where the owner asked for it, agreed to it, or puts it in force themselves.
 *
 * ## What a refusal may rest on is checked twice
 *
 * When it is proposed and again when it is put in force, because a rule can be superseded in the
 * days between.
 */
final class PolicyRegistry
{
    public function __construct(
        private readonly ApprovalGate $gate,
        private readonly CompanyContext $companies,
        private readonly LegalEntityContext $entities,
        private readonly PolicyReader $policies,
        private readonly GuardrailAudit $audit,
    ) {}

    /**
     * Write a policy about something no policy covers yet. It governs nothing until it is approved.
     *
     * @param  array<string, mixed>  $selectors
     * @param  array<string, mixed>  $content
     * @return array{0: LegalGuardrailPolicyVersion|null, 1: list<string>}
     */
    public function propose(array $selectors, array $content, User $by, ?string $note = null): array
    {
        $selectors = self::onlySelectors($selectors);
        $problems = [
            ...$this->authorityProblems($selectors, $by),
            ...PolicyDefinition::problems($selectors, $content),
            ...self::groundsProblems($selectors, $content),
        ];

        if ($problems === [] && $this->existing($selectors) !== null) {
            $problems[] = 'a_policy_for_exactly_this_exists';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        return $this->write(new LegalGuardrailPolicy($selectors + ['created_by' => $by->id]), $content, $by, $note);
    }

    /**
     * Write the next version of a policy.
     *
     * @param  array<string, mixed>  $content
     * @return array{0: LegalGuardrailPolicyVersion|null, 1: list<string>}
     */
    public function revise(LegalGuardrailPolicy $policy, array $content, User $by, ?string $note = null): array
    {
        $selectors = self::onlySelectors($policy->getAttributes());
        $problems = [
            ...$this->authorityProblems($selectors, $by),
            ...PolicyDefinition::problems($selectors, $content),
            ...self::groundsProblems($selectors, $content),
        ];

        return $problems === [] ? $this->write($policy, $content, $by, $note) : [null, $problems];
    }

    /**
     * Go back to what an earlier version said, as a new version that says it.
     *
     * The earlier one is not revived: a decision made under version 2 goes on naming version 2, and
     * the history reads as what happened rather than as though version 2 had never been.
     *
     * @return array{0: LegalGuardrailPolicyVersion|null, 1: list<string>}
     */
    public function restore(LegalGuardrailPolicy $policy, LegalGuardrailPolicyVersion $earlier, User $by, ?string $note = null): array
    {
        if ((int) $earlier->legal_guardrail_policy_id !== (int) $policy->id) {
            return [null, ['version_belongs_to_another_policy']];
        }

        $reason = PolicyDefinition::unrunnable($policy, $earlier);

        if ($reason !== null) {
            return [null, [$reason]];
        }

        $content = PolicyDefinition::said($earlier);

        return $this->revise($policy, $content + ['restores_version_id' => (int) $earlier->id], $by, $note);
    }

    /**
     * Ask for a policy to stop applying. It goes on applying until that is approved.
     *
     * @return array{0: LegalGuardrailPolicyVersion|null, 1: list<string>}
     */
    public function end(LegalGuardrailPolicy $policy, string $rationale, User $by): array
    {
        $live = $policy->live()->first();

        if (! $live instanceof LegalGuardrailPolicyVersion || $live->ends_policy) {
            return [null, ['policy_is_not_in_force']];
        }

        $content = [...PolicyDefinition::said($live), 'rationale' => $rationale, 'ends_policy' => true];

        return $this->revise($policy, $content, $by, $rationale);
    }

    /**
     * Put an approved version in force, in place of the one before it.
     *
     * @return array{0: LegalGuardrailPolicyVersion|null, 1: list<string>}
     */
    public function putInForce(LegalGuardrailPolicyVersion $version, User $by): array
    {
        /** @var LegalGuardrailPolicy|null $policy */
        $policy = $version->policy()->first();

        if ($policy === null) {
            return [null, ['unknown:policy']];
        }

        $problems = $this->authorityProblems(self::onlySelectors($policy->getAttributes()), $by);

        if ($version->state !== LegalGuardrailPolicyVersion::PROPOSED) {
            $problems[] = 'version_is_not_waiting';
        }

        if (($unrunnable = PolicyDefinition::unrunnable($policy, $version)) !== null) {
            $problems[] = $unrunnable;
        }

        /** @var Approval|null $approval */
        $approval = $version->approval_id === null ? null : Approval::query()->whereKey($version->approval_id)->first();

        if ($approval === null) {
            $problems[] = 'not_approved';
        }

        if ($version->enforces()) {
            $problems = [...$problems, ...RuleStanding::problemsAsGrounds($policy->ruleVersion()->first(), self::today($policy->legal_entity_id))];
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        /** @var Approval $approval */
        if ($approval->isApproved()) {
            $problems = [...$this->ownerProblems($approval, $by), ...$this->deciderProblems($policy, $approval)];

            if ($problems !== []) {
                return [null, $problems];
            }
        }

        return DB::transaction(function () use ($policy, $version, $approval, $by): array {
            LegalGuardrailPolicy::query()->whereKey($policy->id)->lockForUpdate()->first();

            $live = $policy->live()->first();
            $behind = $this->firmerPoliciesBehind($policy, $version);

            [$spent, $refused] = $this->gate->consume(
                // What it takes now, which is not what it took when it was asked where the policy it replaces has begun to refuse since.
                self::approvalNeeded($version, $live, $behind),
                (int) $approval->id,
                $by,
                PolicyDefinition::payload($policy, $version, $live, $behind),
                'guardrail version '.$version->version_number,
            );

            if ($spent === null) {
                return [null, $refused];
            }

            $now = now();

            if ($live instanceof LegalGuardrailPolicyVersion) {
                $live->forceFill(['state' => LegalGuardrailPolicyVersion::SUPERSEDED, 'in_force_until' => $now])->save();
            }

            $version->forceFill([
                'state' => LegalGuardrailPolicyVersion::LIVE,
                'approved_digest' => $spent->payload_digest,
                'in_force_from' => $now,
                'put_in_force_by' => $by->id,
            ])->save();

            $this->audit->recordPolicy(match (true) {
                $version->enforces() => GuardrailAudit::ENFORCEMENT_ON,
                $live?->enforces() === true => GuardrailAudit::ENFORCEMENT_OFF,
                default => GuardrailAudit::POLICY_IN_FORCE,
            }, $policy, [
                'version_number' => (int) $version->version_number,
                'mode' => (string) $version->mode,
                'replaced_version' => $live === null ? null : (int) $live->version_number,
                'replaced_mode' => $live?->mode,
                'approval_id' => (int) $spent->id,
                'approved_by' => $spent->decided_by === null ? null : (int) $spent->decided_by,
                'ends_policy' => (bool) $version->ends_policy,
            ], $by);

            return [$version->fresh(), []];
        });
    }

    /**
     * Policies firmer than this one that it would speak before, because it is closer.
     *
     * @return list<LivePolicy>
     */
    public function firmerPoliciesBehind(LegalGuardrailPolicy $policy, LegalGuardrailPolicyVersion $version): array
    {
        if ($version->ends_policy) {
            return [];
        }

        $mine = LivePolicy::from($policy, $version);

        // A policy of one company stands in front of its legal person's as well as the group's.
        $entityIds = match ($policy->scope_kind) {
            LegalGuardrailPolicy::SCOPE_COMPANY => $this->entities->entityIdsForCompanies([(int) $policy->company_id]),
            LegalGuardrailPolicy::SCOPE_LEGAL_ENTITY => [(int) $policy->legal_entity_id],
            default => [],
        };

        $companyIds = $policy->scope_kind === LegalGuardrailPolicy::SCOPE_COMPANY ? [(int) $policy->company_id] : [];

        $behind = [];

        foreach ($this->policies->inForce($companyIds, $entityIds)['live'] as $other) {
            if ($other->policyId === $mine->policyId
                || ! GuardrailMode::isFirmer($mine->posture(), $other->posture())
                || ! self::couldMeet($mine, $other)
                || ! ModeResolver::standsBefore($mine, $other)) {
                continue;
            }

            $behind[] = $other;
        }

        return $behind;
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array{0: LegalGuardrailPolicyVersion|null, 1: list<string>}
     */
    private function write(LegalGuardrailPolicy $policy, array $content, User $by, ?string $note): array
    {
        try {
            return DB::transaction(fn (): array => $this->writeWhole($policy, $content, $by, $note));
        } catch (WriteRefused $refused) {
            return [null, $refused->problems];
        }
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array{0: LegalGuardrailPolicyVersion, 1: list<string>}
     */
    private function writeWhole(LegalGuardrailPolicy $policy, array $content, User $by, ?string $note): array
    {
        if (! $policy->exists) {
            $policy->save();
        }

        LegalGuardrailPolicy::query()->whereKey($policy->id)->lockForUpdate()->first();

        $live = $policy->live()->first();

        $version = new LegalGuardrailPolicyVersion([
            'legal_guardrail_policy_id' => $policy->id,
            'version_number' => 1 + (int) $policy->versions()->max('version_number'),
            'mode' => $content['mode'] ?? LegalGuardrailPolicyVersion::ADVISORY,
            'advice' => $content['advice'] ?? GuardrailMode::DEFAULT_ADVICE,
            'trigger' => $content['trigger'] ?? LegalGuardrailPolicyVersion::ON_FINDING,
            'title' => trim((string) $content['title']),
            'title_ar' => trim((string) $content['title_ar']),
            'rationale' => trim((string) $content['rationale']),
            'on_outage' => $content['on_outage'],
            'on_stale_rule' => $content['on_stale_rule'],
            'on_integration_unavailable' => $content['on_integration_unavailable'],
            'on_missing_evidence' => $content['on_missing_evidence'],
            'escalate_after_hours' => $content['escalate_after_hours'] ?? null,
            'ends_policy' => (bool) ($content['ends_policy'] ?? false),
            'restores_version_id' => $content['restores_version_id'] ?? null,
            'definition_version' => PolicyDefinition::VERSION,
            'proposed_by' => $by->id,
            'proposed_at' => now(),
        ]);

        $behind = $this->firmerPoliciesBehind($policy, $version);
        $payload = PolicyDefinition::payload($policy, $version, $live, $behind);
        $version->definition_digest = PolicyDefinition::digest($payload);
        $version->save();

        $this->supersedeWaiting($policy, $version, $by);

        [$approval, $problems] = $this->gate->request(
            operation: self::approvalNeeded($version, $live, $behind),
            by: $by,
            payload: $payload,
            companyId: $policy->company_id,
            legalEntityId: $policy->legal_entity_id,
            subjectType: 'legal_guardrail_policy_version',
            subjectId: (int) $version->id,
            subjectVersion: (string) $version->version_number,
            note: $note,
        );

        if ($approval === null) {
            // Nothing half-written: a policy waiting for an approval nobody was asked for would
            // wait for ever.
            throw new WriteRefused($problems);
        }

        $version->forceFill(['approval_id' => $approval->id])->save();

        $this->audit->recordPolicy(GuardrailAudit::POLICY_PROPOSED, $policy, [
            'version_number' => (int) $version->version_number,
            'mode' => (string) $version->mode,
            'approval_id' => (int) $approval->id,
            'ends_policy' => (bool) $version->ends_policy,
            'speaks_before_firmer_policies' => array_map(static fn (LivePolicy $other): int => $other->policyId, $behind),
        ], $by);

        return [$version->fresh() ?? $version, []];
    }

    /** @param  list<LivePolicy>  $behind */
    private static function approvalNeeded(LegalGuardrailPolicyVersion $version, ?LegalGuardrailPolicyVersion $live, array $behind): string
    {
        $refusing = $version->enforces()
            || $live?->enforces() === true
            || array_filter($behind, static fn (LivePolicy $other): bool => $other->mode === GuardrailMode::ENFORCEMENT) !== [];

        return $refusing ? ApprovalOperation::ENFORCEMENT_ACTIVATE : ApprovalOperation::POLICY_CHANGE;
    }

    /** One change waits at a time. A newer one takes the older one's place in the queue. */
    private function supersedeWaiting(LegalGuardrailPolicy $policy, LegalGuardrailPolicyVersion $newer, User $by): void
    {
        $waiting = $policy->versions()
            ->where('state', LegalGuardrailPolicyVersion::PROPOSED)
            ->whereKeyNot($newer->id)
            ->whereNotNull('approval_id')
            ->pluck('approval_id');

        foreach (Approval::query()->whereKey($waiting)->pending()->get() as $approval) {
            $this->gate->supersede((int) $approval->id, $by, 'a newer version of this policy was proposed');
        }
    }

    /**
     * @param  array<string, mixed>  $selectors
     * @return list<string>
     */
    private function authorityProblems(array $selectors, User $by): array
    {
        $company = $selectors['company_id'] ?? null;
        $entity = $selectors['legal_entity_id'] ?? null;

        if ($company !== null && ! $this->companies->isGranted((int) $company)) {
            return ['unknown:company'];
        }

        if ($entity !== null && ! $this->entities->isGranted((int) $entity)) {
            return ['unknown:legal_entity'];
        }

        if (($selectors['scope_kind'] ?? null) === LegalGuardrailPolicy::SCOPE_GROUP && ! GroupAuthority::holds($by)) {
            return ['a_group_policy_needs_somebody_who_holds_every_company'];
        }

        return [];
    }

    /**
     * Whether a refusal has something approved and official to rest on. Asked before anything is
     * written, so that a draft or the assistant's reading is turned away by name.
     *
     * @param  array<string, mixed>  $selectors
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    private static function groundsProblems(array $selectors, array $content): array
    {
        if (($content['mode'] ?? null) !== GuardrailMode::ENFORCEMENT || ($content['ends_policy'] ?? false)) {
            return [];
        }

        $id = $selectors['legal_rule_version_id'] ?? null;

        return RuleStanding::problemsAsGrounds(
            $id === null ? null : LegalRuleVersion::query()->whereKey($id)->first(),
            self::today($selectors['legal_entity_id'] ?? null),
        );
    }

    /** @return list<string> */
    private function ownerProblems(Approval $approval, User $by): array
    {
        if ($approval->operation !== ApprovalOperation::ENFORCEMENT_ACTIVATE || $by->actsAsOwner()) {
            return [];
        }

        $people = array_filter([$approval->requested_by, $approval->decided_by]);

        return User::query()->whereKey($people)->where('is_owner', true)->exists() ? [] : ['needs_the_owner'];
    }

    /** @return list<string> */
    private function deciderProblems(LegalGuardrailPolicy $policy, Approval $approval): array
    {
        if ($policy->scope_kind !== LegalGuardrailPolicy::SCOPE_GROUP) {
            return [];
        }

        /** @var User|null $decider */
        $decider = $approval->decided_by === null ? null : User::query()->whereKey($approval->decided_by)->first();

        return GroupAuthority::holds($decider) ? [] : ['approved_by_somebody_who_does_not_hold_every_company'];
    }

    /** @param  array<string, mixed>  $selectors */
    private function existing(array $selectors): ?LegalGuardrailPolicy
    {
        $query = LegalGuardrailPolicy::query();

        foreach (self::onlySelectors($selectors) as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }

        return $query->first();
    }

    /**
     * Whether one attempt could ever be about both policies.
     */
    private static function couldMeet(LivePolicy $a, LivePolicy $b): bool
    {
        foreach (['operation', 'violationType', 'ruleVersionId'] as $selector) {
            if ($a->{$selector} !== null && $b->{$selector} !== null && $a->{$selector} !== $b->{$selector}) {
                return false;
            }
        }

        if ($a->jurisdictionId === null || $b->jurisdictionId === null || $a->jurisdictionId === $b->jurisdictionId) {
            return true;
        }

        return in_array($a->jurisdictionId, self::placesAbove($b->jurisdictionId), true)
            || in_array($b->jurisdictionId, self::placesAbove($a->jurisdictionId), true);
    }

    /** @return list<int> */
    private static function placesAbove(int $jurisdictionId): array
    {
        return array_map(
            static fn (Jurisdiction $place): int => (int) $place->id,
            Jurisdiction::query()->with('parent.parent.parent')->find($jurisdictionId)?->lineage() ?? [],
        );
    }

    /**
     * The eight columns that say what a policy is about, all present, null where it does not mind.
     *
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>
     */
    private static function onlySelectors(array $given): array
    {
        $kept = [];

        foreach ([
            'scope_kind', 'company_id', 'legal_entity_id', 'jurisdiction_id', 'operation',
            'violation_type', 'activity_code', 'severity', 'legal_rule_version_id',
        ] as $column) {
            $value = $given[$column] ?? null;
            $kept[$column] = $value === '' ? null : $value;
        }

        return $kept;
    }

    /** The day it is for the entity a policy is about, or for the business where it is about no single one. */
    private static function today(int|string|null $entityId): string
    {
        $entity = $entityId === null ? null : LegalEntity::query()->find((int) $entityId);

        return ($entity instanceof LegalEntity ? (new EntityClock)->today($entity) : BusinessTime::today())->toDateString();
    }
}

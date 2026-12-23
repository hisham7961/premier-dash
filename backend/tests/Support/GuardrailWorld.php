<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Domain\Legal\Guardrails\PolicyRegistry;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\Company;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Two companies, each with its own legal person, an owner, and somebody who gets stopped.
 *
 * Everything is written through the services that write it in the product: an approved rule through
 * the pack registries, an established risk through the register, a policy through its registry and
 * the approval gate. A policy inserted straight into the table would test a state nobody can reach.
 */
trait GuardrailWorld
{
    use BuildsAnApprovedRule;

    protected User $owner;

    protected Company $company;

    protected Company $otherCompany;

    protected LegalEntity $entity;

    protected LegalEntity $otherEntity;

    protected Jurisdiction $country;

    protected function buildGuardrailWorld(): void
    {
        $this->seedPermissions();
        [, $this->company, $this->otherCompany] = $this->seedCompanies();

        /** @var Jurisdiction $country */
        $country = Jurisdiction::query()->create([
            'code' => 'XA', 'level' => 'country', 'country_code' => 'XA', 'name' => 'Example country', 'name_ar' => 'بلد تجريبي',
        ]);
        $this->country = $country;

        $this->owner = $this->userWith([], isOwner: true);
        $this->entity = $this->legalPersonFor($this->company, 'Cedarline Trading', 'سيدارلاين للتجارة');
        $this->otherEntity = $this->legalPersonFor($this->otherCompany, 'Larkspur Foods', 'لاركسبور للأغذية');
    }

    protected function legalPersonFor(Company $company, string $name, string $nameAr): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name, 'name_ar' => $nameAr, 'country_code' => 'XA',
            'jurisdiction_id' => $this->country->id, 'status' => 'active',
        ]);

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => 'verified',
            'verified_by' => $this->owner->id,
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }

    /** Somebody who works in the first company and holds these keys. */
    protected function staff(array $permissions = [], ?array $companyIds = null): User
    {
        return $this->userWith(
            array_values(array_unique([Permissions::LEGAL_VIEW, ...$permissions])),
            $companyIds ?? [$this->company->id],
        );
    }

    /** Take this person's place, as the middleware does at the start of a request. */
    protected function actAs(User $user, ?array $companyIds = null): User
    {
        $user = $user->fresh() ?? $user;
        $this->contextFor($user, $companyIds ?? ($user->is_owner ? Company::query()->withoutGlobalScopes()->pluck('id')->all() : null));
        app(LegalEntityContext::class)->resolve($user);

        return $user;
    }

    private int $packs = 0;

    /** A rule that was reviewed, cited to official text and approved, in force since January 2026. */
    protected function ruleInForce(string $key = 'fixture.records', array $expression = ['always' => true], array $inputs = []): LegalRuleVersion
    {
        $version = $this->approvedRule(
            $this->country,
            RuleOutcome::RECORD_KEEPING,
            ['years' => 5, 'scope' => 'the fixture papers'],
            key: $key,
            packCode: 'XA.'.$key,
            // One pack covers one subject in one place, so each rule here brings its own.
            topic: CountryPack::TOPICS[$this->packs++],
            expression: $expression,
            inputs: $inputs,
        );

        return $version;
    }

    /**
     * A breach a named person looked at and established, on an authority's document where the rule
     * cannot be shown to apply from what is on record.
     */
    protected function establishedBreach(?LegalRuleVersion $rule = null, ?LegalEntity $entity = null, string $severity = RiskVocabulary::HIGH, ?string $decidedIn = null): LegalRisk
    {
        $risk = $this->suspectedBreach($rule, $entity, $severity);
        $register = app(RiskRegister::class);

        $register->attachEvidence($risk, [
            'kind' => LegalRiskEvidence::FILING_RECEIPT, 'reference' => 'FIX-1', 'provenance' => 'fixture',
        ], $this->owner);

        [$promoted, $problems] = $register->promote($risk->fresh() ?? $risk, RiskVocabulary::ESTABLISHED, $this->owner, $decidedIn);
        self::assertSame([], $problems);

        /** @var LegalRisk $promoted */
        return $promoted;
    }

    protected function suspectedBreach(?LegalRuleVersion $rule = null, ?LegalEntity $entity = null, string $severity = RiskVocabulary::HIGH, string $provenance = 'observed'): LegalRisk
    {
        $this->actAs($this->owner);

        [$risk, $problems] = app(RiskRegister::class)->record([
            'legal_entity_id' => ($entity ?? $this->entity)->id,
            'title' => 'Zephyr papers were not kept',
            'title_ar' => 'لم تُحفظ أوراق زفير',
            'description' => 'Quillfeather confidential detail.',
            'description_ar' => 'تفصيل سري عن كويلفيذر.',
            'severity' => $severity,
            'likelihood' => RiskVocabulary::ALMOST_CERTAIN,
            'provenance' => $provenance,
            'detected_on' => now()->subDays(3)->toDateString(),
            'jurisdiction_id' => $this->country->id,
            'legal_rule_version_id' => $rule?->id,
        ], $this->owner);

        self::assertSame([], $problems);

        /** @var LegalRisk $risk */
        return $risk;
    }

    /**
     * What a policy says, with every behaviour stated.
     *
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    protected static function says(string $mode = 'advisory', array $over = []): array
    {
        return $over + [
            'mode' => $mode,
            'advice' => 'observe',
            'trigger' => 'on_finding',
            'title' => 'Export control',
            'title_ar' => 'ضبط التصدير',
            'rationale' => 'So that a report does not leave while a breach is open.',
            'on_outage' => 'proceed',
            'on_stale_rule' => 'proceed',
            'on_integration_unavailable' => 'proceed',
            'on_missing_evidence' => 'proceed',
        ];
    }

    /** @return array<string, mixed> */
    protected function about(string $operation = 'export.produce', array $over = []): array
    {
        return $over + [
            'scope_kind' => LegalGuardrailPolicy::SCOPE_LEGAL_ENTITY,
            'legal_entity_id' => $this->entity->id,
            'operation' => $operation,
        ];
    }

    /** A policy written, approved and put in force. */
    protected function policyInForce(array $about, array $says): LegalGuardrailPolicyVersion
    {
        $this->actAs($this->owner);

        [$version, $problems] = app(PolicyRegistry::class)->propose($about, $says, $this->owner);
        self::assertSame([], $problems);

        /** @var LegalGuardrailPolicyVersion $version */
        return $this->putInForce($version);
    }

    protected function putInForce(LegalGuardrailPolicyVersion $version): LegalGuardrailPolicyVersion
    {
        $this->approveAs($this->officer(), (int) $version->approval_id);
        $this->actAs($this->owner);

        [$live, $problems] = app(PolicyRegistry::class)->putInForce($version->fresh() ?? $version, $this->owner);
        self::assertSame([], $problems);

        /** @var LegalGuardrailPolicyVersion $live */
        return $live;
    }

    private ?User $officer = null;

    /** The second person: may approve rules, settings and held operations, everywhere. */
    protected function officer(): User
    {
        return $this->officer ??= $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES,
            Permissions::LEGAL_APPROVE_ACTIONS, Permissions::LEGAL_MANAGE_SETTINGS,
        ], [$this->company->id, $this->otherCompany->id]);
    }

    protected function approveAs(User $by, int $approvalId): Approval
    {
        $by = $this->actAs($by, [$this->company->id, $this->otherCompany->id]);

        /** @var Approval $approval */
        $approval = Approval::query()->findOrFail($approvalId);

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            $approvalId, $by, (string) $approval->payload_digest, null, 'fixture qualification',
        );
        self::assertSame([], $problems);

        /** @var Approval $decided */
        return $decided;
    }

    /** Somebody in the first company asking for a report. */
    protected function exportBy(User $actor, string $report = 'sales_summary', array $request = ['format' => 'csv']): GuardrailAttempt
    {
        return new GuardrailAttempt(
            operation: 'export.produce',
            actor: $actor,
            companyIds: [(int) $this->company->id],
            legalEntityIds: [],
            subjectKey: 'report:'.$report,
            request: ['report' => $report] + $request,
            summary: ['report' => $report, 'format' => $request['format'] ?? null],
        );
    }

    protected function guardrails(): GuardrailGate
    {
        return app(GuardrailGate::class);
    }
}

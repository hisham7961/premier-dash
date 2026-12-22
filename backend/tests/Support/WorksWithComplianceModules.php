<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\AiAttachment;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** One entity, the people who work on it, and approved rules of a compliance module to put to it. */
trait WorksWithComplianceModules
{
    use SupersedesAnApprovedRule;

    private ?LegalEntity $entity = null;

    /** @var array<string, User> */
    private array $people = [];

    private function entity(): LegalEntity
    {
        return $this->entity ??= $this->entityIn($this->country(), 'Fixture Trading FZ-LLC');
    }

    private function entityIn(Jurisdiction $country, string $name): LegalEntity
    {
        return LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name, 'country_code' => $country->country_code, 'jurisdiction_id' => $country->id,
        ]);
    }

    private function country(string $code = 'AE', string $name = 'United Arab Emirates', string $zone = 'Asia/Dubai'): Jurisdiction
    {
        return Jurisdiction::query()->firstOrCreate(['code' => $code], [
            'level' => 'country', 'country_code' => $code, 'name' => $name, 'name_ar' => 'دولة '.$code,
            'timezone' => $zone, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /** Somebody granted the entity, with these permissions. Kept by name so a test reads as people. */
    private function person(string $name, array $permissions, ?LegalEntity $entity = null): User
    {
        if (! isset($this->people[$name])) {
            if ($this->people === [] && $this->ruleCurator === null) {
                $this->seedPermissions();
            }

            $user = $this->userWith($permissions);
            $this->grant($user, $entity ?? $this->entity());
            $this->people[$name] = $user;
        }

        return $this->people[$name];
    }

    private function grant(User $user, LegalEntity $entity): void
    {
        UserLegalEntityAccess::query()->firstOrCreate(['user_id' => $user->id, 'legal_entity_id' => $entity->id]);
    }

    /** Runs the registers and sees everything in them. */
    private function manager(): User
    {
        return $this->person('manager', [
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_MANAGE_DOCUMENTS,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::FINANCE_VIEW, Permissions::LEGAL_MANAGE_SETTINGS,
        ]);
    }

    /** Sees the legal centre and nothing beyond it. */
    private function reader(): User
    {
        return $this->person('reader', [Permissions::LEGAL_VIEW]);
    }

    private function signer(): User
    {
        return $this->person('signer', [Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
    }

    /** Sets both scopes as the middlewares do, for a test that calls a service itself. */
    private function runAs(User $user): void
    {
        app(CompanyContext::class)->resolve($user);
        app(LegalEntityContext::class)->resolve($user);
    }

    private function fact(string $key, array $value, string $provenance = LegalFactKey::VERIFIED, ?LegalEntity $entity = null): LegalEntityFact
    {
        return LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => ($entity ?? $this->entity())->id, 'fact_key' => $key, 'value' => $value,
            'provenance' => $provenance, 'effective_from' => '2026-01-01', 'recorded_at' => now(),
            ...($provenance === LegalFactKey::VERIFIED ? ['verified_by' => $this->ruleCurator()->id, 'verified_at' => now()] : []),
        ]);
    }

    /** An activity the entity has been verified to carry on. */
    private function activity(string $code, ?LegalEntity $entity = null): LegalEntityFact
    {
        return $this->fact(LegalFactKey::ACTUAL_ACTIVITY, ['label' => 'What it does', 'code' => $code], entity: $entity);
    }

    /**
     * An approved rule whose key says which module it belongs to.
     *
     * @param  array<string, mixed>|null  $expression  Null means it covers everybody.
     * @param  array<string, mixed>  $inputs
     * @param  array<string, mixed>  $outcome
     */
    private function rule(
        string $key,
        ?array $expression = null,
        array $inputs = [],
        ?Jurisdiction $country = null,
        string $kind = RuleOutcome::APPLICABILITY,
        array $outcome = [],
        bool $approved = true,
    ): LegalRuleVersion {
        $country ??= $this->country();

        // One pack a topic and a rule a pack: publishing a pack closes it. The module is read from
        // the key, so which topic a fixture borrows decides nothing.
        $taken = CountryPack::query()->where('jurisdiction_id', $country->id)->pluck('topic')->all();
        $topic = array_values(array_diff(CountryPack::TOPICS, $taken))[0] ?? self::fail('No pack topic is left for another fixture rule.');

        return $this->approvedRule(
            $country, $kind, $outcome, $key, $country->code.'.'.str_replace('_', '', $topic), $topic,
            expression: $expression ?? ['always' => true], inputs: $inputs, activate: $approved, publish: $approved,
        );
    }

    /** A rule for one line of business only. */
    private function ruleForActivity(string $key, string $code, ?Jurisdiction $country = null): LegalRuleVersion
    {
        return $this->rule(
            $key,
            ['compare' => ['input' => 'activity', 'op' => '=', 'value' => $code]],
            ['activity' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::ACTUAL_ACTIVITY]],
            $country,
        );
    }

    /** How many days a country gives, counted from a notice. */
    private function clock(string $key, int $days, ?Jurisdiction $country = null): LegalRuleVersion
    {
        return $this->rule($key, country: $country, kind: RuleOutcome::DUE_DATE, outcome: ['anchor' => 'notice_date', 'offset_days' => $days]);
    }

    /** @param  int|null  $file  The stored file it holds. One of its own is made where none is named. */
    private function documentOnFile(string $title = 'Fixture paper', ?LegalEntity $entity = null, string $kind = DocumentCategory::UNCLASSIFIED, ?int $file = null): LegalDocument
    {
        $entity ??= $this->entity();
        $file ??= AiAttachment::query()->create([
            'legal_entity_id' => $entity->id, 'user_id' => $this->manager()->id, 'company_ids' => [], 'original_name' => 'fixture.pdf',
            'mime' => 'application/pdf', 'extension' => 'pdf', 'bytes' => 7, 'sha256' => hash('sha256', $title),
            'path' => 'legal-documents/fixture.pdf', 'kind' => 'pdf', 'state' => AiAttachment::EXTRACTED, 'created_at' => now(),
        ])->id;

        return LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'classification' => $kind, 'ai_attachment_id' => $file,
            'title' => $title, 'title_ar' => 'مستند تجريبي', 'state' => LegalDocument::ACTIVE,
        ]);
    }

    /** A duty of one period: what an approved rule asks for, or one entered by hand where there is no rule. */
    private function owes(LegalEntity $entity, ?LegalRuleVersion $rule): int
    {
        return (int) DB::table('legal_obligations')->insertGetId([
            'legal_entity_id' => $entity->id, 'jurisdiction_id' => $this->country()->id,
            'obligation_key' => ($rule === null ? 'manual' : 'data_and_privacy').':privacy.notice', 'topic' => 'data_and_privacy',
            'period_key' => $rule === null ? '2026-05' : '2026-06',
            'period_start' => $rule === null ? '2026-05-01' : '2026-06-01', 'period_end' => $rule === null ? '2026-05-31' : '2026-06-30', 'trigger_key' => '', 'recurrence' => 'periodic',
            'origin' => $rule === null ? 'manual' : 'derived', 'manual_provenance' => $rule === null ? 'Entered by the fixture.' : null,
            'legal_rule_id' => $rule?->legal_rule_id, 'determined_rule_version_id' => $rule?->id, 'determined_at' => now(),
            'applicability' => 'yes', 'applicability_reason' => '{}', 'compliance_status' => 'pending', 'lifecycle_state' => 'draft',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Approve as somebody else, the way the approvals page does. */
    private function approve(int $approvalId, ?User $by = null): void
    {
        $by ??= $this->signer();
        $this->runAs($by);

        $approval = Approval::query()->findOrFail($approvalId);
        [, $problems] = app(ApprovalGate::class)->approve($approvalId, $by, (string) $approval->payload_digest, null, 'fixture');

        self::assertSame([], $problems);
    }

    /**
     * A request with a real token, whose password was said again just now or was not.
     *
     * `actingAs` carries no token, and the check for a recent password lets that through.
     *
     * @param  array<string, mixed>  $payload
     */
    private function signedInAs(User $user, string $method, string $url, array $payload, bool $confirmed = true): TestResponse
    {
        $issued = $user->createToken('fixture');
        $issued->accessToken->forceFill(['reauth_confirmed_at' => $confirmed ? now() : null])->save();
        $this->app['auth']->forgetGuards();

        try {
            return $this->json($method, $url, $payload, ['Authorization' => 'Bearer '.$issued->plainTextToken]);
        } finally {
            $this->app['auth']->forgetGuards();
        }
    }

    private function url(string $path, ?LegalEntity $entity = null): string
    {
        return '/api/v1/legal/entities/'.($entity ?? $this->entity())->id.'/'.ltrim($path, '/');
    }

    /**
     * Record an entry in a register and hand back its id. An empty title is sent as none.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $more
     */
    private function record(string $kind, string $label, array $fields = [], array $more = [], ?LegalEntity $entity = null, ?User $by = null): int
    {
        $made = $this->recording($kind, $label === '' ? null : $label, $fields, $more, $entity, $by);
        self::assertSame(201, $made->status(), $kind.' was refused: '.json_encode($made->json('problems') ?? $made->json('message')));

        return (int) $made->json('data.id');
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $more
     */
    private function recording(string $kind, ?string $label, array $fields = [], array $more = [], ?LegalEntity $entity = null, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->manager())->postJson($this->url('compliance-records', $entity), [
            'kind' => $kind, ...($label === null ? [] : ['label' => $label]), 'fields' => $fields, ...$more,
        ]);
    }

    /**
     * What one module of the controls workspace holds, as its front page is told.
     *
     * @return array{requirements: array<string, int>, entries: array<string, int>, waiting: array<string, int>}
     */
    private function waitingIn(string $module, ?LegalEntity $entity = null): array
    {
        $listed = $this->actingAs($this->manager())
            ->getJson('/api/v1/legal/compliance-modules?workspace=controls&legal_entity_id='.($entity ?? $this->entity())->id)->assertOk();

        return collect($listed->json('data.modules'))->firstWhere('key', $module)['standing'];
    }

    /** The value a register field was answered with. */
    private static function fieldOf(TestResponse $response, string $key, string $from = 'data.fields'): mixed
    {
        return collect($response->json($from))->firstWhere('key', $key)['value'] ?? null;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;

/**
 * A company, its places on the map, and the decisions behind it, for tests of an entity's record.
 *
 * Every name, number and place here is invented. The acts are written straight to the table with the
 * approval the database demands, because what is under test is what follows from a recorded decision
 * and not the recording, which `GovernanceRegistryTest` covers.
 */
trait RecordsALegalEntity
{
    /** What the entries of a company that is not on Odoo open with: everything the general ledger asks for. */
    private const READS_OWN_BOOKS = [
        Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES, Permissions::FINANCE_VIEW_PROFIT,
        Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_BANK_BALANCES,
        Permissions::FINANCE_VIEW_TAX, Permissions::INVENTORY_VIEW_VALUATION, Permissions::FINANCE_VIEW_COST_OF_SALES, Permissions::FINANCE_VIEW_TAX_JOURNALS,
        Permissions::FINANCE_VIEW_STOCK_JOURNALS, Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS, Permissions::FINANCE_VIEW_JOURNAL_DETAILS,
    ];

    private int $numbers = 0;

    /** An entity with a verified link to a company, so that whoever holds the company reaches it. */
    private function entityOf(?Company $company, array $attributes = []): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create($attributes + [
            'name' => 'Example Trading',
            'country_code' => 'AE',
            'functional_currency' => 'AED',
        ]);

        if ($company !== null) {
            LegalEntityCompany::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id,
                'company_id' => $company->id,
                'odoo_connection_id' => $company->odoo_connection_id,
                'link_state' => LegalEntityCompany::VERIFIED,
                'verified_by' => $this->someone()->id,
                'verified_at' => now(),
            ]);
            NothingSoldBefore::of((int) $entity->id);
        }

        return $entity->refresh();
    }

    /** Somebody who can write an entity's record and read the names in it. */
    private function clerkOf(Company|LegalEntity ...$held): User
    {
        return $this->granted(
            [
                Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_ENTITIES,
                Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_MANAGE_REGISTRATIONS,
            ],
            ...$held,
        );
    }

    /** Somebody who may open the legal centre and not the names in it. */
    private function readerOf(Company|LegalEntity ...$held): User
    {
        return $this->granted([Permissions::LEGAL_VIEW], ...$held);
    }

    /** @param  list<string>  $permissions */
    private function granted(array $permissions, Company|LegalEntity ...$held): User
    {
        $companies = array_values(array_filter($held, static fn ($each): bool => $each instanceof Company));
        $user = $this->userWith(
            [...$permissions, Permissions::REPORTS_VIEW_COMBINED],
            array_map(static fn (Company $company): int => (int) $company->id, $companies),
        );

        foreach ($held as $each) {
            if ($each instanceof LegalEntity) {
                $this->let($user, $each);
            }
        }

        return $user;
    }

    /** Give somebody an entity directly, as one with no company in the ERP has to be given. */
    private function let(User $user, LegalEntity $entity): LegalEntity
    {
        DB::table('user_legal_entity_access')->insert([
            'user_id' => $user->id, 'legal_entity_id' => $entity->id, 'granted_by' => $user->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $entity;
    }

    /** Make what follows happen as this person, for a test that calls a service and not a route. */
    private function actingIn(User $user): User
    {
        $this->actingAs($user);
        app(CompanyContext::class)->resolve($user, $user->companies()->pluck('companies.id')->map(intval(...))->all());
        app(LegalEntityContext::class)->resolveAll($user);

        return $user;
    }

    /** The entity is named beside the companies, so that one given directly is reached as well. */
    private function entityUrl(LegalEntity $entity, string $path = '', string $query = ''): string
    {
        return '/api/v1/legal/entities/'.$entity->id.($path === '' ? '' : '/'.$path)
            .'?companies='.ScopeSelection::ALL.'&entities=all'.($query === '' ? '' : '&'.$query);
    }

    private function placeOnTheMap(string $code, string $country = 'AE', string $level = 'country', ?Jurisdiction $above = null): Jurisdiction
    {
        return Jurisdiction::query()->firstOrCreate(['code' => $code], [
            'level' => $level, 'country_code' => $country, 'name' => 'Place '.$code, 'name_ar' => 'مكان '.$code,
            'parent_id' => $above?->id,
        ]);
    }

    private function authorityIn(Jurisdiction $place, string $code = 'TAX'): LegalAuthority
    {
        return LegalAuthority::query()->firstOrCreate(
            ['jurisdiction_id' => $place->id, 'code' => $code],
            ['name' => 'Example Authority '.$code, 'name_ar' => 'جهة مثال '.$code, 'kind' => 'tax'],
        );
    }

    /** A holding, or any other fact, already on record. */
    private function factOn(LegalEntity $entity, string $key, array $value, string $from = '2024-01-01', array $more = []): LegalEntityFact
    {
        return LegalEntityFact::query()->withoutLegalEntityScope()->create($more + [
            'legal_entity_id' => $entity->id,
            'fact_key' => $key,
            'value' => $value,
            'provenance' => 'asserted',
            'effective_from' => $from,
            'recorded_at' => now(),
        ]);
    }

    private function paperOf(LegalEntity $entity, string $classification = 'tax_certificate', string $title = 'Example certificate'): LegalDocument
    {
        return LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'classification' => $classification,
            'title' => $title,
            'title_ar' => 'شهادة مثال',
        ])->refresh();
    }

    /**
     * A decision on record, with the approval behind it.
     *
     * @param  array<string, mixed>  $particulars
     * @param  array<string, mixed>  $more
     */
    private function recordedAct(LegalEntity $entity, string $kind, array $particulars, array $more = []): LegalGovernanceAct
    {
        $this->numbers++;

        $columns = $more + [
            'legal_entity_id' => (int) $entity->id,
            'kind' => $kind,
            'title' => 'Example decision '.$this->numbers,
            'title_ar' => null,
            'particulars' => $particulars,
            'decided_by_body' => 'board',
            'decision_mode' => 'meeting',
            'decided_on' => '2024-02-01',
            'decided_on_is_unknown' => false,
            'minute_reference' => 'EX-'.$this->numbers,
        ];
        $digest = GovernanceActKind::digestOf($columns);

        $act = LegalGovernanceAct::query()->withoutLegalEntityScope()->create($columns + [
            'record_state' => LegalGovernanceAct::DRAFTED,
            'content_digest' => $digest,
            'recorded_at' => now(),
        ]);

        $act->forceFill([
            'record_state' => LegalGovernanceAct::RECORDED,
            'recorded_by' => $this->someone()->id,
            'approval_id' => $this->spentApproval($entity, ApprovalOperation::GOVERNANCE_ACT_RECORD, [
                'content_digest' => $digest, 'act_kind' => $kind,
            ]),
        ])->save();

        return $act->refresh();
    }

    /** What an authority issued for a decision, with its paper where the test has one. */
    private function proofOf(LegalGovernanceAct $act, string $on = '2024-02-10', ?LegalDocument $paper = null): LegalGovernanceActRegistration
    {
        $this->numbers++;

        return LegalGovernanceActRegistration::query()->withoutLegalEntityScope()->create([
            'legal_governance_act_id' => $act->id,
            'legal_entity_id' => $act->legal_entity_id,
            'external_party' => 'Example Registrar',
            'requirement' => 'required',
            'outcome' => LegalGovernanceActRegistration::REGISTERED,
            'filed_on' => $on,
            'registered_on' => $on,
            'authority_reference' => 'EX-REG-'.$this->numbers,
            'instrument_kind' => 'certificate',
            'evidence_document_id' => $paper?->id,
            'approval_id' => $this->spentApproval(
                LegalEntity::query()->withoutLegalEntityScope()->findOrFail($act->legal_entity_id),
                ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST,
                ['content_digest' => $act->content_digest, 'legal_governance_act_id' => (string) $act->id],
            ),
            'recorded_at' => now(),
        ]);
    }

    /** A second person says yes to what is waiting, having seen exactly what is in it. */
    private function agreeTo(int $approvalId, LegalEntity $entity): void
    {
        $second = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::LEGAL_APPROVE_ACTIONS], $entity);
        $this->actingIn($second);
        $asked = Approval::query()->findOrFail($approvalId);

        [$decided, $problems] = app(ApprovalGate::class)->approve($approvalId, $second, (string) $asked->payload_digest, null, 'Example qualification');

        Assert::assertSame([], $problems);
        Assert::assertNotNull($decided);
    }

    /** @param  array<string, string>  $payload */
    private function spentApproval(LegalEntity $entity, string $operation, array $payload): int
    {
        $by = $this->someone()->id;

        return (int) DB::table('approvals')->insertGetId([
            'operation' => $operation,
            'scope_kind' => 'legal_entity',
            'legal_entity_id' => $entity->id,
            'status' => 'approved',
            'payload' => json_encode($payload),
            'payload_digest' => hash('sha256', (string) json_encode($payload)),
            'requested_by' => $by, 'requested_at' => now(),
            'decided_by' => $by, 'decided_at' => now(),
            'consumed_by' => $by, 'consumed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function someone(): User
    {
        return User::query()->where('email', 'recorder@premier-dash.test')->first() ?? User::query()->create([
            'name' => 'Example Recorder',
            'email' => 'recorder@premier-dash.test',
            'password' => 'not-a-password-anybody-uses',
            'is_active' => true,
            'locale' => 'en',
        ]);
    }
}

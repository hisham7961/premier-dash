<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Audit\AuditPeriod;
use App\Domain\Legal\Audit\FindingConfidence;
use App\Domain\Legal\Audit\FindingType;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalEntityDirectory;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary;
use App\Domain\Legal\Restore\EntityRestore;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\ClosingBlocker;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\ComplianceControl;
use App\Models\ComplianceControlException;
use App\Models\ComplianceControlTest;
use App\Models\Concerns\CompanyScoped;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalAuditFinding;
use App\Models\LegalAuditPeriod;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalAuditRun;
use App\Models\LegalAuthority;
use App\Models\LegalCase;
use App\Models\LegalCaseRisk;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceEvent;
use App\Models\LegalCost;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalGuardrailRelease;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationException;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\LegalRule;
use App\Models\LegalRuleMergeReview;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceVersion;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxProvision;
use App\Models\Product;
use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use App\Models\SanctionsListVersion;
use App\Models\SanctionsPotentialMatch;
use App\Models\SanctionsScreeningRun;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RestoresFromACopy;
use Tests\TestCase;

/**
 * V4 §29's isolation gate, proved rather than asserted in a document.
 *
 * §33 puts this milestone's tests before its features — "isolation tests first" — and §29 is
 * specific about what has to hold: "Legal entities without Odoo must have the same fail-closed
 * authorization, not an unscoped exception", and "shared source IDs are never globally unique".
 *
 * The fixtures here deliberately collide. Both Odoo accounts hold a company with `odoo_id` 1, both
 * have a legal entity, and the test asks whether a grant on one account reaches the other's legal
 * records. Nothing proves isolation unless the ids actually clash: a test with distinct ids passes
 * on a system with no isolation at all.
 */
final class LegalEntityIsolationTest extends TestCase
{
    use RefreshDatabase;
    use RestoresFromACopy;

    /**
     * Every model carrying `LegalEntityScoped`, with the entity-id column the scope applies.
     *
     * The data set exists so that a model added later with the trait and no test is caught by
     * `every_scoped_model_is_in_this_data_set` below, rather than shipping with nobody having
     * checked it fails closed.
     *
     * @return iterable<string, array{class-string, string}>
     */
    public static function scopedModels(): iterable
    {
        yield 'legal entity' => [LegalEntity::class, 'id'];
        yield 'company link' => [LegalEntityCompany::class, 'legal_entity_id'];
        yield 'dated fact' => [LegalEntityFact::class, 'legal_entity_id'];
        yield 'establishment' => [LegalEntityEstablishment::class, 'legal_entity_id'];
        yield 'registration' => [LegalEntityRegistration::class, 'legal_entity_id'];
        yield 'obligation' => [LegalObligation::class, 'legal_entity_id'];
        yield 'obligation evidence' => [LegalObligationEvidence::class, 'legal_entity_id'];
        yield 'obligation contribution' => [LegalObligationContribution::class, 'legal_entity_id'];
        yield 'obligation exception' => [LegalObligationException::class, 'legal_entity_id'];
        yield 'legal risk' => [LegalRisk::class, 'legal_entity_id'];
        yield 'risk evidence' => [LegalRiskEvidence::class, 'legal_entity_id'];
        yield 'legal case' => [LegalCase::class, 'legal_entity_id'];
        yield 'what a case concerns' => [LegalCaseRisk::class, 'legal_entity_id'];
        yield 'governance act' => [LegalGovernanceAct::class, 'legal_entity_id'];
        yield 'governance proof' => [LegalGovernanceActRegistration::class, 'legal_entity_id'];
        yield 'tax provision' => [LegalTaxProvision::class, 'legal_entity_id'];
        yield 'tax credit' => [LegalTaxCredit::class, 'legal_entity_id'];
        yield 'tax period result' => [LegalTaxPeriodResult::class, 'legal_entity_id'];
        yield 'audit run' => [LegalAuditRun::class, 'legal_entity_id'];
        yield 'audit period' => [LegalAuditPeriod::class, 'legal_entity_id'];
        yield 'audit finding' => [LegalAuditFinding::class, 'legal_entity_id'];
        yield 'audit remediation request' => [LegalAuditRemediationRequest::class, 'legal_entity_id'];
        yield 'product compliance file' => [ProductComplianceProfile::class, 'legal_entity_id'];
        yield 'product compliance record' => [ProductComplianceRecord::class, 'legal_entity_id'];

        // §22 and §23. `LegalCorrespondenceEvent` is deliberately absent: it carries a
        // `legal_entity_id` for the composite foreign key that pins each event to its own thread's
        // entity, but it is not itself scoped — it is reached only through the scoped relation, so
        // scoping it would add a second filter over rows the first one already decided.
        yield 'legal document' => [LegalDocument::class, 'legal_entity_id'];
        yield 'correspondence' => [LegalCorrespondence::class, 'legal_entity_id'];
        yield 'a move in the correspondence' => [LegalCorrespondenceEvent::class, 'legal_entity_id'];

        yield 'screening run' => [SanctionsScreeningRun::class, 'legal_entity_id'];
        yield 'potential match' => [SanctionsPotentialMatch::class, 'legal_entity_id'];
        yield 'internal control' => [ComplianceControl::class, 'legal_entity_id'];
        yield 'control test' => [ComplianceControlTest::class, 'legal_entity_id'];
        yield 'control exception' => [ComplianceControlException::class, 'legal_entity_id'];
        yield 'legal cost' => [LegalCost::class, 'legal_entity_id'];
    }

    #[Test]
    public function every_scoped_model_is_in_this_data_set(): void
    {
        $withTrait = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Models')));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (! str_contains($source, 'use LegalEntityScoped;')) {
                continue;
            }

            $withTrait[] = 'App\\Models\\'.$file->getBasename('.php');
        }

        sort($withTrait);

        $covered = array_map(static fn (array $case): string => $case[0], iterator_to_array(self::scopedModels()));
        sort($covered);

        $this->assertSame(
            $withTrait,
            $covered,
            "A model carries LegalEntityScoped and is not in this test's data set, or the other way\n"
            .'round. Every scoped model must be proved to fail closed; adding the row is the cheap '
            .'half of adding the trait.',
        );
    }

    #[Test]
    #[DataProvider('scopedModels')]
    public function a_caller_with_no_legal_entities_reads_nothing(string $model, string $column): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $entity = $this->entityLinkedTo($first);
        $this->factFor($entity);
        $this->establishmentFor($entity);
        $this->registrationFor($entity);
        $obligation = $this->obligationFor($entity);
        $this->obligationEvidenceFor($obligation);
        $this->obligationContributionFor($obligation);
        $this->obligationExceptionFor($obligation);
        $this->riskEvidenceFor($this->riskFor($entity));
        $this->caseRiskFor($this->caseFor($entity), $this->riskFor($entity));
        $this->governanceProofFor($entity);
        $this->provisionFor($entity);
        $this->taxCreditFor($entity);
        $this->taxPeriodResultFor($entity);
        $this->auditSweepFor($entity);
        $this->productComplianceFileFor($entity, $first);
        $this->documentFor($entity);
        $this->correspondenceEventFor($this->correspondenceFor($entity));
        $this->potentialMatchFor($this->screeningRunFor($entity));
        $this->controlExceptionFor($this->controlTestFor($this->controlFor($entity)));
        $this->legalCostFor($entity);
        $this->assertGreaterThan(0, $this->unscopedCount($model), 'the fixture wrote no rows');

        // A user with no company access and no direct grant. Not an anonymous caller: the
        // dangerous case is a real, authenticated member of staff whose grants reach nothing here.
        $stranger = $this->userWith([]);
        $this->resolveFor($stranger);

        $this->assertSame(0, $model::query()->count(), $model.' answered a caller with no grants');
    }

    #[Test]
    #[DataProvider('scopedModels')]
    public function the_scope_is_the_only_filter_the_query_needs(string $model, string $column): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $mine = $this->entityLinkedTo($first);
        $theirs = $this->entityLinkedTo($second);

        foreach ([$mine, $theirs] as $entity) {
            $this->factFor($entity);
            $this->establishmentFor($entity);
            $this->registrationFor($entity);
            $obligation = $this->obligationFor($entity);
            $this->obligationEvidenceFor($obligation);
            $this->obligationContributionFor($obligation);
            $this->obligationExceptionFor($obligation);
            $this->riskEvidenceFor($this->riskFor($entity));
            $this->caseRiskFor($this->caseFor($entity), $this->riskFor($entity));
            $this->governanceProofFor($entity);
            $this->provisionFor($entity);
            $this->taxCreditFor($entity);
            $this->taxPeriodResultFor($entity);
            $this->auditSweepFor($entity);
            $this->productComplianceFileFor($entity, $entity->is($mine) ? $first : $second);
            $this->documentFor($entity);
            $this->correspondenceEventFor($this->correspondenceFor($entity));
            $this->potentialMatchFor($this->screeningRunFor($entity));
            $this->controlExceptionFor($this->controlTestFor($this->controlFor($entity)));
            $this->legalCostFor($entity);
        }

        $reader = $this->userWith([], [$first->id]);
        $this->resolveFor($reader);

        $rows = $model::query()->get();

        $this->assertGreaterThan(0, $rows->count(), $model.' returned nothing for a granted reader');

        foreach ($rows as $row) {
            $this->assertSame(
                $mine->id,
                (int) $row->{$column},
                $model.' returned a row belonging to an entity the reader does not hold',
            );
        }
    }

    #[Test]
    public function a_grant_on_one_odoo_account_does_not_reach_the_other_accounts_legal_entity(): void
    {
        $this->seedPermissions();
        [, $alphaFirst, , , $betaFirst] = $this->seedTwoConnections();

        // The collision that matters: both accounts number their first company 1.
        $this->assertSame(1, (int) $alphaFirst->odoo_id);
        $this->assertSame(1, (int) $betaFirst->odoo_id);
        $this->assertNotSame((int) $alphaFirst->odoo_connection_id, (int) $betaFirst->odoo_connection_id);

        $alphaEntity = $this->entityLinkedTo($alphaFirst, 'Alpha Holdings');
        $betaEntity = $this->entityLinkedTo($betaFirst, 'Beta Holdings');

        $this->factFor($alphaEntity);
        $this->factFor($betaEntity);

        $reader = $this->userWith([], [$alphaFirst->id]);
        $this->resolveFor($reader);

        $this->assertSame([$alphaEntity->id], LegalEntity::query()->pluck('id')->map(intval(...))->all());
        $this->assertSame(
            [$alphaEntity->id],
            LegalEntityFact::query()->pluck('legal_entity_id')->unique()->map(intval(...))->values()->all(),
        );

        // And the provenance answers the same way: the reader reaches alpha's database and not
        // beta's, which is what §29 means by carrying "any source connection/database provenance".
        $context = app(LegalEntityContext::class);
        $this->assertSame(
            [(int) $alphaFirst->odoo_connection_id],
            $context->connectionIds(),
        );
    }

    #[Test]
    public function a_proposed_link_grants_nothing(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Proposed Only Ltd',
            'country_code' => 'KW',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $first->id,
            'odoo_connection_id' => $first->odoo_connection_id,
            'link_state' => LegalEntityCompany::PROPOSED,
            'proposed_at' => now(),
        ]);

        $reader = $this->userWith([], [$first->id]);
        $this->resolveFor($reader);

        $this->assertSame(
            [],
            app(LegalEntityContext::class)->grantedIds(),
            'a link awaiting a person granted access before one looked at it',
        );
        $this->assertSame(0, LegalEntity::query()->count());
    }

    #[Test]
    public function an_unlinked_link_grants_nothing(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $entity = $this->entityLinkedTo($first);
        $reader = $this->userWith([], [$first->id]);

        $this->resolveFor($reader);
        $this->assertSame([$entity->id], app(LegalEntityContext::class)->grantedIds());

        LegalEntityCompany::query()
            ->withoutLegalEntityScope()
            ->where('legal_entity_id', $entity->id)
            ->update(['link_state' => LegalEntityCompany::UNLINKED, 'unlinked_at' => now()]);

        $this->resolveFor($reader->fresh());

        $this->assertSame([], app(LegalEntityContext::class)->grantedIds());
        $this->assertSame(0, LegalEntity::query()->count());
    }

    #[Test]
    public function a_standalone_entity_needs_a_direct_grant_and_is_invisible_without_one(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $standalone = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'No ERP At All LLC',
            'country_code' => 'US',
        ]);

        $withoutGrant = $this->userWith([], [$first->id]);
        $this->resolveFor($withoutGrant);
        $this->assertSame(0, LegalEntity::query()->count(), 'a standalone entity was readable with no grant');

        $withGrant = $this->userWith([], [$first->id]);
        $withGrant->legalEntities()->attach($standalone->id);
        $this->resolveFor($withGrant->fresh());

        $this->assertSame(
            [$standalone->id],
            LegalEntity::query()->pluck('id')->map(intval(...))->all(),
        );
    }

    #[Test]
    public function narrowing_the_company_scope_narrows_the_legal_scope_but_keeps_unattached_entities(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $firstEntity = $this->entityLinkedTo($first, 'First Legal');
        $secondEntity = $this->entityLinkedTo($second, 'Second Legal');

        $planned = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Planned Expansion LLC',
            'country_code' => 'AE',
            'kind' => LegalEntity::KIND_PLANNED,
            'status' => 'draft',
        ]);

        $reader = $this->userWith([], [$first->id, $second->id]);
        $reader->legalEntities()->attach($planned->id);
        $reader = $reader->fresh();

        // Both companies in scope: both entities, plus the planned one no company reaches.
        $this->resolveFor($reader, [$first->id, $second->id]);
        $this->assertSame(
            $this->sorted([$firstEntity->id, $planned->id, $secondEntity->id]),
            $this->sorted(LegalEntity::query()->pluck('id')->map(intval(...))->all()),
        );

        // Narrowed to one company: that company's entity, and still the planned one — no company
        // selection can speak to an entity that belongs to no company, so narrowing by company
        // must not be the thing that hides it.
        $this->resolveFor($reader, [$first->id]);
        $this->assertSame(
            $this->sorted([$firstEntity->id, $planned->id]),
            $this->sorted(LegalEntity::query()->pluck('id')->map(intval(...))->all()),
        );
        $this->assertSame(0, LegalEntity::query()->whereKey($secondEntity->id)->count());
    }

    #[Test]
    public function the_owner_reaches_every_entity_including_the_ones_no_company_reaches(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $linked = $this->entityLinkedTo($first);
        $standalone = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Standalone', 'country_code' => 'US',
        ]);

        $owner = $this->userWith([], [], true);
        $this->resolveFor($owner);

        $this->assertSame(
            $this->sorted([$linked->id, $standalone->id]),
            $this->sorted(LegalEntity::query()->pluck('id')->map(intval(...))->all()),
        );
    }

    #[Test]
    public function an_explicit_request_for_an_entity_the_reader_does_not_hold_resolves_to_nothing(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $mine = $this->entityLinkedTo($first);
        $theirs = $this->entityLinkedTo($second);

        $reader = $this->userWith([], [$first->id]);
        $this->resolveFor($reader);

        $context = app(LegalEntityContext::class);
        $context->resolve($reader, [$theirs->id]);

        // Not a 403 naming the entity: a refusal that distinguishes "exists but not yours" from
        // "does not exist" is itself a disclosure. The intersection answers nothing, and the
        // caller cannot tell which it was.
        $this->assertSame([], $context->ids());
        $this->assertFalse($context->allows($theirs->id));
        $this->assertSame(0, LegalEntity::query()->count());

        $context->resolve($reader, [$mine->id, $theirs->id]);
        $this->assertSame([$mine->id], $context->ids());
    }

    #[Test]
    public function the_cache_fingerprint_separates_two_readers_of_the_same_entity_set(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->entityLinkedTo($first);

        $one = $this->userWith([], [$first->id]);
        $two = $this->userWith([], [$first->id]);

        // Both contexts, in middleware order. Resolving the legal one alone yields an empty
        // scope — correct, and documented on the class — but it is not the state a request is in.
        $this->resolveFor($one);
        $first_print = app(LegalEntityContext::class)->cacheFingerprint();

        $this->resolveFor($two);
        $second_print = app(LegalEntityContext::class)->cacheFingerprint();

        $this->assertNotSame($first_print, $second_print, '§29 requires cache isolation; two readers share a key');
        $this->assertStringContainsString((string) $entity->id, $first_print);
    }

    #[Test]
    public function the_database_refuses_a_second_live_link_on_one_company(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $this->entityLinkedTo($first, 'The Real One');

        $other = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'A Duplicate Claim', 'country_code' => 'KW',
        ]);

        // §5: "Do not duplicate a real company". Enforced by Postgres rather than by a controller,
        // because the controller is not the only writer.
        $this->expectException(QueryException::class);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $other->id,
            'company_id' => $first->id,
            'odoo_connection_id' => $first->odoo_connection_id,
            'link_state' => LegalEntityCompany::PROPOSED,
            'proposed_at' => now(),
        ]);
    }

    #[Test]
    public function one_legal_entity_may_hold_companies_in_two_odoo_accounts(): void
    {
        $this->seedPermissions();
        [, $alphaFirst, , , $betaFirst] = $this->seedTwoConnections();

        // §5's "multiple-source companies": the same legal person mirrored in two accounts. This
        // is the case `companies` cannot express and the reason the link table exists, so it has to
        // be provable rather than merely allowed.
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'One Company, Two Databases LLC', 'country_code' => 'AE',
        ]);

        foreach ([$alphaFirst, $betaFirst] as $company) {
            LegalEntityCompany::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id,
                'company_id' => $company->id,
                'odoo_connection_id' => $company->odoo_connection_id,
                'link_state' => LegalEntityCompany::VERIFIED,
                'verified_by' => $this->linkVerifier()->id,
                'verified_at' => now(),
            ]);
        }

        $owner = $this->userWith([], [], true);
        $this->resolveFor($owner);

        $this->assertCount(2, $entity->fresh()->linkedCompanyIds());
        $this->assertSame(
            $this->sorted([(int) $alphaFirst->odoo_connection_id, (int) $betaFirst->odoo_connection_id]),
            app(LegalEntityContext::class)->connectionIds(),
        );

        // And a reader holding only one of the two companies still reaches the entity — it is one
        // legal person — but reaches only the database they hold.
        $reader = $this->userWith([], [$alphaFirst->id]);
        $this->resolveFor($reader);

        $this->assertSame([$entity->id], LegalEntity::query()->pluck('id')->map(intval(...))->all());
        $this->assertSame(
            [(int) $alphaFirst->odoo_connection_id],
            app(LegalEntityContext::class)->connectionIds(),
            'a grant on one account exposed the other account as a legitimate evidence source',
        );
    }

    #[Test]
    public function the_database_refuses_a_planned_entity_carrying_a_registration_number(): void
    {
        // §5: "Do not duplicate a real company or use dummy Odoo IDs." A planned entity with a
        // registration number is a dummy identifier whatever the intention, so the constraint is in
        // the schema rather than in a form.
        $this->expectException(QueryException::class);

        LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Not Yet Formed LLC',
            'country_code' => 'US',
            'kind' => LegalEntity::KIND_PLANNED,
            'registration_number' => 'WY-2027-000123',
        ]);
    }

    #[Test]
    public function a_registration_number_already_held_in_that_country_is_reported_rather_than_crashed(): void
    {
        $this->seedPermissions();

        LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'The Entity That Already Holds It',
            'country_code' => 'AE',
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => 'CN-1234567',
        ]);

        $directory = app(LegalEntityDirectory::class);

        // `legal_entities_registration_unique` would refuse this insert, and a unique-index violation
        // reaches the owner as a 500 carrying a constraint name. §30 asks for identity conflicts to be
        // *detected*; this is the detection, reported as a sentence they can act on.
        $this->assertContains('already_registered_in_that_country:registration_number', $directory->problemsWith([
            'name' => 'A Second Entity Claiming The Same Number',
            'country_code' => 'ae',
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => ' CN-1234567 ',
        ]), 'the comparison must survive case and surrounding space, because the index does');

        // The same number in another country is not a conflict: a registration number is issued by a
        // jurisdiction and means nothing outside it, which is why the index is on the pair.
        $this->assertSame([], $directory->problemsWith([
            'name' => 'A Kuwaiti Entity That Happens To Share A Number',
            'country_code' => 'KW',
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => 'CN-1234567',
        ]));
    }

    #[Test]
    public function the_duplicate_check_sees_an_entity_this_reader_cannot(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        // The holder is linked to a company this reader does not reach, so the legal-entity scope
        // hides it. That is the case a 500 would have hidden too — and the one that matters, because
        // an owner resolving a duplicate needs to know the number is taken even when they cannot see
        // by whom.
        $hidden = $this->entityLinkedTo($first, 'Hidden Holder');
        $hidden->forceFill(['country_code' => 'AE', 'registration_number' => 'CN-7654321'])->save();

        $stranger = $this->userWith([], [], false);
        $this->resolveFor($stranger, []);

        $this->assertSame(0, LegalEntity::query()->count(), 'the scope really is hiding it');

        $problems = app(LegalEntityDirectory::class)->problemsWith([
            'name' => 'Another Claimant',
            'country_code' => 'AE',
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => 'CN-7654321',
        ]);

        $this->assertContains('already_registered_in_that_country:registration_number', $problems);

        // And it says only that the number is claimed. A registration number is a public identifier;
        // which entity in this installation holds it is a company fact, and §29 does not let a reader
        // learn one through a validation message.
        $this->assertSame(['already_registered_in_that_country:registration_number'], $problems);
        $this->assertStringNotContainsString('Hidden Holder', implode(' ', $problems));
    }

    #[Test]
    public function an_entity_is_not_its_own_duplicate(): void
    {
        $this->seedPermissions();

        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'An Entity Being Edited',
            'country_code' => 'AE',
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => 'CN-1111111',
        ]);

        // Editing anything else about a registered entity must not report its own number as taken.
        $this->assertSame([], app(LegalEntityDirectory::class)->problemsWith(
            ['name' => 'Renamed, Same Registration'],
            $entity,
        ));
    }

    #[Test]
    public function a_proposal_is_never_authoritative(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->entityLinkedTo($first);

        $owner = $this->userWith([], [], true);
        $this->resolveFor($owner);

        LegalEntityFact::query()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => 'A Person', 'percentage' => 100],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-01-01',
        ]);

        LegalEntityFact::query()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => 'Extracted By A Model', 'percentage' => 60],
            'provenance' => LegalFactKey::AI_PROPOSED,
            'confidence' => '0.8200',
            'effective_from' => '2026-01-01',
        ]);

        $this->assertSame(2, LegalEntityFact::query()->count());
        $this->assertSame(1, LegalEntityFact::query()->authoritative()->count());
        $this->assertSame(1, LegalEntityFact::query()->proposals()->count());

        // §7 draws this line, and it must hold in SQL rather than only in an agent's prompt.
        $this->assertSame(
            'A Person',
            LegalEntityFact::query()->authoritative()->first()?->value['name'],
        );
    }

    /**
     * What a legal route may open by its number without asking whose it is: the law itself, which is
     * public and the same for every reader.
     *
     * @var list<class-string>
     */
    private const PUBLIC_KNOWLEDGE = [
        CountryPack::class, CountryPackVersion::class, Jurisdiction::class, LegalAuthority::class,
        LegalRule::class, LegalRuleMergeReview::class, LegalRuleVersion::class,
        LegalSource::class, LegalSourceCheck::class, LegalSourceVersion::class,
    ];

    /** What an action that takes the bare number looks up with it. */
    private const LOOKED_UP_BY_HAND = [
        'jurisdiction' => Jurisdiction::class, 'authority' => LegalAuthority::class, 'source' => LegalSource::class, 'check' => LegalSourceCheck::class,
        'sourceVersion' => LegalSourceVersion::class, 'pack' => CountryPack::class, 'review' => LegalRuleMergeReview::class, 'rule' => LegalRule::class,
        'version' => LegalRuleVersion::class, 'entity' => LegalEntity::class, 'legalEntity' => LegalEntity::class, 'link' => LegalEntityCompany::class,
        'obligation' => LegalObligation::class, 'task' => Task::class,
    ];

    /**
     * Every legal route that opens something by its number, walked up to by somebody who holds every
     * permission there is and not that company.
     *
     * The answer has to be the one a number nobody ever used gets, word for word. A different
     * refusal, or a validation message, is a way of counting another company's records. The second
     * walk uses the reader's own legal person in the address and somebody else's record under it,
     * which is the shape a check on the parent alone lets through.
     *
     * The routes are read from the router, so a new one is walked up to on the day it is added. One
     * that opens a kind of record this has none of fails and says so.
     */
    #[Test]
    public function every_legal_route_answers_for_somebody_elses_record_as_for_one_that_never_was(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $mine = $this->entityLinkedTo($first);
        $theirs = $this->entityLinkedTo($second);
        $record = $this->strangersRecords($theirs, $second);

        // Three hundred requests in a few seconds is what the limit is for, and not what is asked here.
        $this->withoutMiddleware(ThrottleRequests::class);
        $reader = $this->userWithEverything([$first->id]);
        $walked = 0;

        foreach ($this->routesByNumber($record) as [$route, $private]) {
            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $never = array_map(static fn (): int => 2_000_000_000, $private);
                $walks = [[$private, $never]];

                if (isset($private['entity']) && count($private) > 1) {
                    $own = ['entity' => (int) $mine->id];
                    $walks[] = [$own + $private, $own + $never];
                }

                foreach ($walks as [$somebodyElses, $nobodys]) {
                    $answer = $this->actingAs($reader)->json($verb, self::address($route, $somebodyElses), []);
                    $blank = $this->actingAs($reader)->json($verb, self::address($route, $nobodys), []);

                    self::assertSame(404, $answer->status(), $verb.' '.self::address($route, $somebodyElses).' answered '.$answer->status().' '.mb_substr((string) $answer->getContent(), 0, 200));
                    self::assertSame($blank->json(), $answer->json(), $verb.' '.$route->uri().' tells somebody else\'s record from one that is not there');
                    $walked++;
                }
            }
        }

        self::assertGreaterThan(120, $walked);
    }

    /**
     * The same walk by somebody who may read both legal persons, with one's record under the other's
     * address.
     *
     * Nothing leaks here. What goes wrong is quieter: a case closed, a document held or a resolution
     * recorded on the file of one company while the address, the trail and the reader say another.
     */
    #[Test]
    public function a_record_is_never_opened_under_another_legal_persons_address(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $one = $this->entityLinkedTo($first);
        $other = $this->entityLinkedTo($second);
        $record = $this->strangersRecords($other, $second);

        $this->withoutMiddleware(ThrottleRequests::class);
        $reader = $this->userWithEverything([$first->id, $second->id]);
        $this->actingAs($reader)->getJson('/api/v1/legal/entities/'.$other->id.'?companies=all')->assertOk();
        $walked = 0;

        foreach ($this->routesByNumber($record) as [$route, $private]) {
            if (! isset($private['entity']) || count($private) < 2) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $answer = $this->actingAs($reader)->json($verb, self::address($route, ['entity' => (int) $one->id] + $private).'?companies=all', []);

                self::assertSame(404, $answer->status(), $verb.' '.$route->uri().' answered '.$answer->status().' '.mb_substr((string) $answer->getContent(), 0, 200));
                $walked++;
            }
        }

        self::assertGreaterThan(25, $walked);
    }

    /**
     * What a reader is told only with an authority of its own, by the table it is kept in.
     *
     * @var array<string, list<string>>
     */
    private const WITHHELD = [
        'legal_entity_facts' => ['value', 'source_note'],
        'legal_cases' => ['title', 'title_ar', 'description', 'description_ar', 'counterparty', 'reference'],
        'legal_case_risks' => ['note'],
        'legal_risks' => ['title', 'title_ar', 'description', 'description_ar', 'remediation_plan', 'penalty_amount', 'financial_impact'],
        'legal_risk_evidence' => ['reference', 'description'],
        'legal_documents' => ['title', 'title_ar', 'reference'],
        'legal_governance_acts' => ['title', 'title_ar', 'particulars', 'body_detail', 'minute_reference'],
        'legal_correspondence' => ['subject', 'subject_ar', 'authority_reference', 'requested_action', 'requested_action_ar'],
        'legal_tax_provisions' => ['amount'],
        'legal_tax_credits' => ['amount'],
        'legal_costs' => ['amount'],
        'tasks' => ['title', 'detail', 'progress_note'],
        'sanctions_screening_runs' => ['subject_label'],
    ];

    /**
     * Two readings of everything a reader can open, with every withheld value replaced in between.
     *
     * A value can be missing from its own field and still be told: by a total it is part of, by where
     * its row stands in a list, by a sentence that rests on it. Whatever the way, an answer that
     * depends on it changes when it does, and none may.
     */
    #[Test]
    public function what_a_reader_is_not_told_changes_nothing_else_they_are_told(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->entityLinkedTo($first);
        $record = $this->strangersRecords($entity, $first);
        $this->factFor($entity)->forceFill(['fact_key' => LegalFactKey::SHAREHOLDER])->save();
        $this->legalCostFor($entity);
        $this->screeningRunFor($entity);
        $this->riskEvidenceFor($risk = LegalRisk::query()->withoutLegalEntityScope()->findOrFail($record[LegalRisk::class]));
        $this->caseRiskFor(LegalCase::query()->withoutLegalEntityScope()->findOrFail($record[LegalCase::class]), $risk);
        // The recorded act is frozen by its own table, so the one that changes is a draft of it.
        DB::table('legal_governance_acts')->insert(['record_state' => 'drafted', 'minute_reference' => 'Draft'] + array_diff_key((array) DB::table('legal_governance_acts')->find($record[LegalGovernanceAct::class]), ['id' => 0]));
        $risk->forceFill(['penalty_amount' => '1', 'penalty_basis' => 'expected', 'penalty_currency' => 'KWD', 'financial_impact' => '1', 'financial_impact_currency' => 'KWD'])->save();
        DB::table('tasks')->where('id', $record[Task::class])->update([
            'kind' => Task::RISK_CORRECTIVE_ACTION, 'subject_type' => LegalRisk::class, 'subject_id' => $risk->id,
            'assigned_to' => $this->linkVerifier()->id, 'assigned_by' => $this->linkVerifier()->id, 'assigned_at' => now(),
        ]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2026-06-15 09:00:00');

        DB::table('legal_documents')->where('id', $record[LegalDocument::class])->update(['classification' => DocumentCategory::NAMES_A_PARTY[0], 'expires_on' => null, 'expiry_provenance' => null]);
        $reader = $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), [
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX,
        ])), [$first->id]);
        $owner = $this->userWithEverything([$first->id]);

        foreach ([$reader, $owner] as $person) {
            DB::table('user_legal_entity_access')->insert(['user_id' => $person->id, 'legal_entity_id' => $entity->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Asked in an order as well. No register offers one, and a reader who tries learns nothing from it.
        $asked = '?from=2026-01-01&to=2026-06-30&tax=vat&currency=KWD&sort=title&order_by=counterparty&dir=desc';
        $this->replaceWithheld($entity, 'Qamar', '7310.250');
        $this->everyAnswer($reader, $record, $asked);
        $before = $this->everyAnswer($reader, $record, $asked);
        $told = $this->everyAnswer($owner, $record, $asked);

        $this->replaceWithheld($entity, 'Zumurrud', '918220.750');
        $after = $this->everyAnswer($reader, $record, $asked);
        $toldAfter = $this->everyAnswer($owner, $record, $asked);

        self::assertGreaterThan(8, count(self::moved($told, $toldAfter)), 'little changed for the reader who may see it, so little was tried');
        self::assertSame([], self::moved($before, $after), 'answers that change when something they withhold does');
    }

    /**
     * The numbers a legal page can be narrowed by, and whose number is tried there. A page that
     * learns to take another one is asked about until it is here.
     *
     * @var array<string, class-string|null> null for what belongs to nobody
     */
    private const NARROWED_BY = [
        'entities' => LegalEntity::class,
        'entity' => LegalEntity::class,
        'legal_entity_id' => LegalEntity::class,
        'companies' => Company::class,
        'closing_period_id' => ClosingPeriod::class,
        'policy' => LegalGuardrailPolicy::class,
        'jurisdiction_id' => null,
        'authority_id' => null,
        'parent_id' => null,
        'assigned_to' => null,
    ];

    /** Numbers that name nothing. */
    private const HOW_MUCH = ['per_page', 'limit', 'horizon', 'horizon_months', 'history_months', 'within_days', 'expiring_within_days'];

    /**
     * An address is not the only place to put somebody else's number. Asked of a page as something
     * to narrow it by, it is answered like a number nobody has.
     */
    #[Test]
    public function a_number_in_a_question_opens_no_more_than_one_in_an_address(): void
    {
        // Numbers that cannot be taken for a count of something.
        foreach (['companies', 'legal_entities', 'legal_closing_periods', 'legal_guardrail_policies'] as $place => $table) {
            DB::select("select setval(pg_get_serial_sequence('{$table}', 'id'), ?)", [7_700_000 + 10_000 * $place]);
        }

        $this->travelTo('2026-06-15 09:00:00');
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $mine = $this->entityLinkedTo($first);
        $record = $this->strangersRecords($mine, $first);
        $theirs = $this->entityLinkedTo($second, 'Zumurrud Holding');
        $strangers = $this->strangersRecords($theirs, $second) + [LegalEntity::class => $theirs->id, Company::class => $second->id];
        $this->withoutMiddleware(ThrottleRequests::class);
        $reader = $this->userWithEverything([$first->id]);
        $tried = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'api/v1/legal/')) {
                continue;
            }

            foreach (['entities', 'companies', ...$this->numbersAskedFor($route)] as $name) {
                self::assertArrayHasKey($name, self::NARROWED_BY, $route->uri()." is narrowed by {$name}: say in NARROWED_BY whose number that is");

                if (self::NARROWED_BY[$name] === null) {
                    continue;
                }

                $number = $strangers[self::NARROWED_BY[$name]];
                $said = function (int $with) use ($reader, $record, $route, $name): string {
                    [$answer] = array_values($this->everyAnswer($reader, $record, "?from=2026-01-01&to=2026-06-30&tax=vat&{$name}={$with}", $route->uri()));
                    self::assertLessThan(500, $answer[0], "{$route->uri()} breaks when it is narrowed by {$name}");

                    return str_replace((string) $with, 'the number asked for', json_encode($answer, JSON_THROW_ON_ERROR));
                };

                self::assertSame($said(987654321), $said($number), "{$route->uri()} says something of somebody else's {$name}");
                $tried[$name] = ($tried[$name] ?? 0) + 1;
            }
        }

        self::assertEqualsCanonicalizing(array_keys(array_filter(self::NARROWED_BY)), array_keys($tried));
    }

    /** @return list<string> the names a page looks for a number under */
    private function numbersAskedFor(RoutingRoute $route): array
    {
        $action = new \ReflectionMethod(...explode('@', $route->getActionName()));
        $source = implode('', array_slice((array) file((string) $action->getFileName()), $action->getStartLine() - 1, $action->getEndLine() - $action->getStartLine() + 1));
        preg_match_all("/'([a-z_]+)'\s*=>\s*\[[^\]]*'(?:integer|exists)/", $source, $checked);
        preg_match_all("/->(?:query|integer|input)\('([a-z_]+)'/", $source, $read);
        $numbers = array_filter([...$checked[1], ...$read[1]], static fn (string $name): bool => in_array($name, [...array_keys(self::NARROWED_BY), ...self::HOW_MUCH], true)
            || str_ends_with($name, '_id') || in_array($name, $checked[1], true));

        return array_values(array_unique(array_diff($numbers, self::HOW_MUCH)));
    }

    /** @return iterable<string, array{0: bool}> */
    public static function howAReaderAsks(): iterable
    {
        yield 'about everything they reach' => [false];
        yield 'about one country, which is not a grant to what is filed in it' => [true];
    }

    /**
     * The same question of somebody else's records: a total, a count or an order over the whole group
     * that includes a legal person the reader does not hold says something about it.
     */
    #[Test]
    #[DataProvider('howAReaderAsks')]
    public function what_belongs_to_somebody_else_changes_nothing_a_reader_is_told(bool $oneCountry): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $mine = $this->entityLinkedTo($first);
        $record = $this->strangersRecords($mine, $first);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2026-06-15 09:00:00');
        $reader = $this->userWithEverything([$first->id]);
        DB::table('user_legal_entity_access')->insert(['user_id' => $reader->id, 'legal_entity_id' => $mine->id, 'created_at' => now(), 'updated_at' => now()]);
        $asked = '?companies=all&entities=all&from=2026-01-01&to=2026-06-30&tax=vat&currency=KWD'
            .($oneCountry ? '&jurisdiction_id='.Jurisdiction::query()->value('id') : '');

        $this->everyAnswer($reader, $record, $asked);
        $before = $this->everyAnswer($reader, $record, $asked);
        $theirs = $this->entityLinkedTo($second, 'Zumurrud Holding');
        $this->strangersRecords($theirs, $second);
        $after = $this->everyAnswer($reader, $record, $asked);

        self::assertSame([], self::moved($before, $after), 'answers that change with the records of a legal person the reader does not hold');

        // Whoever holds both is told more, or there was nothing here to be told.
        $both = $this->userWithEverything([$first->id, $second->id]);
        self::assertGreaterThan(10, count(self::moved($before, $this->everyAnswer($both, $record, $asked))));
    }

    /**
     * A database is backed up whole, and one company's records come back out of it without the
     * others. One of everything is lost here, so a register added later is put back or asked about.
     */
    #[Test]
    public function what_one_entity_lost_comes_back_and_nothing_of_anybody_elses_is_touched(): void
    {
        Storage::fake('local');
        $this->seedPermissions();
        [, $its, $theirs] = $this->seedCompanies();
        $lost = $this->entityLinkedTo($its, 'Harbour Holding');
        $other = $this->entityLinkedTo($theirs, 'Saltmarsh Holding');
        $owner = $this->linkVerifier();

        foreach ([[$lost, $its], [$other, $theirs]] as [$entity, $company]) {
            $record = $this->strangersRecords($entity, $company);
            $this->alsoOf($entity, $company, $record);
            Storage::disk('local')->put($path = "legal-documents/{$entity->id}/licence.pdf", 'The licence of '.$entity->name);
            DB::table('legal_documents')->where('id', $record[LegalDocument::class])->update(['ai_attachment_id' => DB::table('ai_attachments')->insertGetId([
                'legal_entity_id' => $entity->id, 'user_id' => $owner->id, 'company_ids' => '[]', 'original_name' => 'licence.pdf', 'mime' => 'application/pdf', 'extension' => 'pdf',
                'bytes' => 20, 'sha256' => hash('sha256', 'The licence of '.$entity->name), 'path' => $path, 'kind' => 'document', 'state' => 'ready', 'created_at' => now(),
            ])]);
        }

        $this->takeACopy();
        $before = $this->rowsOf($lost->id);
        self::assertGreaterThan(30, count(array_filter($before)));
        $this->lose($lost->id);
        // Another entity has lost something too, and that is not what is being put back.
        DB::table('legal_costs')->where('legal_entity_id', $other->id)->delete();
        $others = $this->everythingBut($lost->id);
        self::assertSame([], array_filter($this->rowsOf($lost->id)));

        // Without --write it says what would happen, and nothing has.
        [$code, $said] = $this->restoreEntity($lost->id, ['--files' => $this->restoredFiles()]);
        self::assertSame(0, $code, $said);
        self::assertStringContainsString('would be put back. Nothing was changed.', $said);
        self::assertStringContainsString('1 to copy', $said);
        self::assertSame([], array_filter($this->rowsOf($lost->id)));
        self::assertSame([], Storage::disk('local')->files("legal-documents/{$lost->id}"));

        [$code, $said] = $this->restoreEntity($lost->id, ['--files' => $this->restoredFiles(), '--write' => true, '--by' => $owner->email]);
        self::assertSame(0, $code, $said);
        self::assertStringNotContainsString('Harbour', $said, 'what is printed is numbers, and never what a record says');

        // What gives access, and what could still be used, is not the copy's to give.
        $kept = array_diff_key($before, EntityRestore::LEFT_ALONE);
        $after = $this->rowsOf($lost->id);
        $different = array_keys(array_filter($kept, static fn (array $rows, string $table): bool => $rows !== $after[$table], ARRAY_FILTER_USE_BOTH));
        self::assertSame(['approvals', 'legal_guardrail_releases'], $different);
        self::assertSame([], array_diff($after['approvals'], $before['approvals']));
        self::assertSame(0, DB::table('approvals')->where('legal_entity_id', $lost->id)->whereNull('consumed_at')->count());
        self::assertGreaterThan(0, count($after['approvals']), 'an approval that was used is part of the record it was used for');
        self::assertSame([], $after['legal_entity_companies']);
        self::assertSame('The licence of Harbour Holding', Storage::disk('local')->get("legal-documents/{$lost->id}/licence.pdf"));
        self::assertSame($others, $this->everythingBut($lost->id));
        self::assertSame(0, DB::table('pg_trigger')->where('tgenabled', 'D')->count(), 'the rules of a table were left asleep');

        // Nobody who could open it before can now, until somebody matches its company again.
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$its->id]);
        $this->actingAs($reader)->getJson("/api/v1/legal/entities/{$lost->id}")->assertNotFound();

        $entry = AuditLog::query()->where('action', 'legal.entity.put_back')->sole();
        self::assertSame($owner->id, (int) $entry->user_id);
        self::assertSame($lost->id, (int) $entry->legal_entity_id);

        // A second time finds nothing to do.
        [, $said] = $this->restoreEntity($lost->id, ['--files' => $this->restoredFiles(), '--write' => true, '--by' => $owner->email]);
        self::assertStringContainsString("\n0 row(s) put back", $said);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<string>
     */
    private static function moved(array $before, array $after): array
    {
        self::assertGreaterThan(60, count(array_filter($before, static fn (array $answer): bool => $answer[0] === 200)));

        return array_keys(array_filter($before, static fn (array $answer, string $address): bool => $answer !== $after[$address], ARRAY_FILTER_USE_BOTH));
    }

    /** @param  array<string, int>  $record
     * @return array<string, mixed> every legal page that can be read, and what it answers this reader */
    private function everyAnswer(User $reader, array $record, string $asked = '', ?string $of = null): array
    {
        $private = [];

        foreach ($this->routesByNumber($record) as [$route, $numbers]) {
            $private[$route->uri()] = $numbers;
        }

        $answers = [];
        // What belongs to nobody still has to be there: a page about a country can count what is on file in it.
        $public = ['jurisdiction' => Jurisdiction::query()->value('id'), 'pack' => CountryPack::query()->value('id')];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'api/v1/legal/') || ($of !== null && $of !== $route->uri())) {
                continue;
            }

            $address = self::address($route, ($private[$route->uri()] ?? []) + $public).$asked;
            $answer = $this->actingAs($reader)->getJson($address);
            $answers[$address] = [$answer->status(), str_contains((string) $answer->headers->get('Content-Type'), 'json') ? $answer->json() : null];
        }

        return $answers;
    }

    private function replaceWithheld(LegalEntity $entity, string $word, string $figure): void
    {
        foreach (self::WITHHELD as $table => $columns) {
            $kinds = collect(DB::select('select column_name, data_type from information_schema.columns where table_schema = current_schema() and table_name = ?', [$table]))->pluck('data_type', 'column_name');
            $rows = DB::table($table)->where($kinds->has('legal_entity_id') ? 'legal_entity_id' : 'id', $kinds->has('legal_entity_id') ? $entity->id : 0);
            $values = [];

            if ($table === 'legal_governance_acts') {
                $rows->where('record_state', 'drafted');
            }

            foreach ($columns as $column) {
                $values[$column] = match ($kinds[$column]) {
                    'numeric' => $figure,
                    'jsonb', 'json' => json_encode(['name' => $word]),
                    default => $word,
                };
            }

            self::assertGreaterThan(0, $rows->update($values), "there is nothing in {$table} to withhold");
        }
    }

    /**
     * The legal routes that open something private by its number, each with the numbers to walk up
     * to it with.
     *
     * @param  array<string, int>  $record
     * @return list<array{0: RoutingRoute, 1: array<string, int>}>
     */
    private function routesByNumber(array $record): array
    {
        $found = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/legal/') || $route->parameterNames() === []) {
                continue;
            }

            [$class, $method] = explode('@', $route->getActionName());
            $signature = [];

            foreach ((new \ReflectionMethod($class, $method))->getParameters() as $parameter) {
                $type = $parameter->getType();
                $signature[$parameter->getName()] = $type instanceof \ReflectionNamedType && ! $type->isBuiltin() ? $type->getName() : null;
            }

            $private = [];

            foreach ($route->parameterNames() as $name) {
                self::assertArrayHasKey($name, $signature, $route->uri().' has a number in its address that its action never looks at');
                $kind = $signature[$name] ?? self::LOOKED_UP_BY_HAND[$name] ?? $name;

                if (in_array($kind, self::PUBLIC_KNOWLEDGE, true)) {
                    continue;
                }

                self::assertArrayHasKey($kind, $record, $route->uri().' opens a '.$kind.' and this test has none of another company\'s to offer it. Add one to strangersRecords(), or to PUBLIC_KNOWLEDGE if it belongs to nobody.');
                $private[$name] = $record[$kind];
            }

            if ($private !== []) {
                $found[] = [$route, $private];
            }
        }

        return $found;
    }

    /** @param  array<string, int>  $numbers */
    private static function address(RoutingRoute $route, array $numbers): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\??\}/', static fn (array $found): string => (string) ($numbers[$found[1]] ?? 1), $route->uri());
    }

    /**
     * One of everything a legal route opens, all of it that company's.
     *
     * Written straight to the tables. What is being asked is whether a reader can reach the row, and
     * a writer with rules of its own would only make a refusal harder to read.
     *
     * @return array<string, int>
     */
    private function strangersRecords(LegalEntity $entity, Company $company): array
    {
        $owned = ['legal_entity_id' => $entity->id, 'created_at' => now(), 'updated_at' => now()];
        $books = ['company_id' => $company->id, 'created_at' => now(), 'updated_at' => now()];
        $digest = str_repeat('a', 64);
        $proof = $this->governanceProofFor($entity);
        $finding = $this->auditSweepFor($entity);

        $period = DB::table('legal_closing_periods')->insertGetId($books + [
            'scope' => 'month', 'period_start' => '2026-01-01', 'period_end' => '2026-01-31', 'label' => '2026-01', 'opened_at' => now(),
        ]);
        $policy = DB::table('legal_guardrail_policies')->insertGetId($owned + ['scope_kind' => 'legal_entity']);
        $decision = DB::table('legal_guardrail_decisions')->insertGetId([
            'legal_entity_id' => $entity->id, 'scope_kind' => 'legal_entity', 'attempt_key' => (string) Str::uuid(), 'operation' => 'export.produce',
            'subject_key' => 'report:x', 'made_by' => 'person', 'finding' => 'none', 'posture' => 'observe', 'effect' => 'proceeded',
            'reason_en' => 'Fixture', 'reason_ar' => 'تجربة', 'request_summary' => '{}', 'trace' => '{}', 'request_digest' => $digest,
            'findings_digest' => $digest, 'decided_at' => now(),
        ]);

        return [
            LegalEntity::class => (int) $entity->id,
            LegalEntityCompany::class => (int) LegalEntityCompany::query()->withoutLegalEntityScope()->where('legal_entity_id', $entity->id)->value('id'),
            LegalDocument::class => (int) $this->documentFor($entity)->id,
            LegalCorrespondence::class => (int) $this->correspondenceFor($entity)->id,
            LegalGovernanceActRegistration::class => (int) $proof->id,
            LegalGovernanceAct::class => (int) $proof->legal_governance_act_id,
            LegalRisk::class => (int) $this->riskFor($entity)->id,
            LegalCase::class => (int) $this->caseFor($entity)->id,
            LegalAuditFinding::class => (int) $finding->id,
            LegalAuditRun::class => (int) $finding->legal_audit_run_id,
            LegalObligation::class => (int) $this->obligationFor($entity)->id,
            LegalTaxProvision::class => (int) $this->provisionFor($entity)->id,
            LegalTaxCredit::class => (int) $this->taxCreditFor($entity)->id,
            LegalTaxPeriodResult::class => (int) $this->taxPeriodResultFor($entity)->id,
            Approval::class => DB::table('approvals')->insertGetId($owned + [
                'operation' => ApprovalOperation::GUARDRAIL_RELEASE, 'scope_kind' => 'legal_entity', 'payload' => '{}', 'payload_digest' => $digest,
            ]),
            Task::class => DB::table('tasks')->insertGetId($owned + ['kind' => 'general', 'scope_kind' => 'legal_entity', 'title' => 'Fixture', 'jurisdiction_id' => $this->jurisdictionForIsolation()->id]),
            ClosingPeriod::class => $period,
            ClosingBlocker::class => DB::table('legal_closing_blockers')->insertGetId($books + [
                'closing_period_id' => $period, 'subject' => 'Fixture', 'subject_ar' => 'تجربة', 'affects' => 'Fixture', 'affects_ar' => 'تجربة', 'raised_at' => now(),
            ]),
            'item' => 1,
            'grant' => DB::table('user_legal_entity_access')->insertGetId($owned + ['user_id' => $this->userWith([])->id]),
            LegalGuardrailPolicy::class => $policy,
            LegalGuardrailPolicyVersion::class => DB::table('legal_guardrail_policy_versions')->insertGetId([
                'legal_guardrail_policy_id' => $policy, 'version_number' => 1, 'title' => 'Fixture', 'title_ar' => 'تجربة', 'rationale' => 'Fixture',
                'on_outage' => 'proceed', 'on_stale_rule' => 'proceed', 'on_integration_unavailable' => 'proceed', 'on_missing_evidence' => 'proceed',
                'definition_version' => 1, 'definition_digest' => $digest, 'proposed_at' => now(),
            ]),
            LegalGuardrailDecision::class => $decision,
            LegalGuardrailRelease::class => DB::table('legal_guardrail_releases')->insertGetId([
                'legal_entity_id' => $entity->id, 'legal_guardrail_decision_id' => $decision, 'scope_kind' => 'legal_entity', 'kind' => 'correction', 'operation' => 'export.produce',
                'subject_key' => 'report:x', 'findings_digest' => $digest, 'reason' => 'Fixture', 'granted_at' => now(), 'expires_at' => now()->addDay(),
            ]),
            'study' => DB::table('expansion_studies')->insertGetId($owned + [
                'title' => 'Fixture', 'title_ar' => 'تجربة', 'definition_version' => 1, 'reporting_currency' => 'KWD', 'jurisdiction_ids' => '[1,2]', 'recorded_at' => now(),
            ]),
            'scenario' => DB::table('what_if_scenarios')->insertGetId($owned + [
                // Shared, or it would be nobody else's to open whatever entity it is about.
                'user_id' => $this->linkVerifier()->id, 'name' => 'Fixture '.$entity->id, 'shared' => true, 'definition' => '{}', 'legal_scenario_type' => 'growth', 'legal_definition' => '{}', 'legal_definition_version' => 1,
            ]),
        ];
    }

    /** A verified link from one legal entity to one company, with an entity created for it. */
    private function entityLinkedTo(Company $company, string $name = 'Linked Entity'): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) ($company->country_code ?: 'KW'),
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->linkVerifier()->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }

    private ?User $verifier = null;

    private function linkVerifier(): User
    {
        return $this->verifier ??= $this->userWith([], [], true);
    }

    private function factFor(LegalEntity $entity): LegalEntityFact
    {
        return LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
            'value' => ['label' => 'General trading'],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-01-01',
        ]);
    }

    private function establishmentFor(LegalEntity $entity): LegalEntityEstablishment
    {
        return LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'kind' => 'branch',
            'name' => 'A branch',
        ]);
    }

    /**
     * One governance act of this entity's, and the proof an authority registered it.
     *
     * Left `drafted` on purpose. This file is about the scope and nothing else, and a recorded act
     * needs an approved, consumed approval bound to its content digest — a fixture this test has no
     * reason to build, and building it would make an isolation test depend on the approval gate.
     * The proof's own trigger does require a recorded act, so the two are written in order: the act
     * is recorded through the approval only here, where the proof needs it.
     */
    private function governanceActFor(LegalEntity $entity, string $state = 'drafted'): LegalGovernanceAct
    {
        $particulars = ['business' => 'A decision of the board'];
        $digest = GovernanceActKind::digestOf([
            'legal_entity_id' => $entity->id,
            'kind' => GovernanceActKind::RESOLUTION_OTHER,
            'title' => 'A resolution',
            'particulars' => $particulars,
        ]);

        /** @var LegalGovernanceAct $act */
        $act = LegalGovernanceAct::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'kind' => GovernanceActKind::RESOLUTION_OTHER,
            'record_state' => LegalGovernanceAct::DRAFTED,
            'title' => 'A resolution',
            'particulars' => $particulars,
            'content_digest' => $digest,
            'decision_mode' => 'meeting',
            'decided_on' => '2026-12-01',
            'minute_reference' => 'BM-ISO-'.$entity->id,
        ]);

        if ($state === LegalGovernanceAct::RECORDED) {
            $approval = $this->governanceApprovalFor(
                $entity,
                ApprovalOperation::GOVERNANCE_ACT_RECORD,
                ['content_digest' => $digest, 'act_kind' => GovernanceActKind::RESOLUTION_OTHER],
            );

            DB::table('legal_governance_acts')->where('id', $act->id)->update([
                'record_state' => LegalGovernanceAct::RECORDED,
                'decided_by_body' => 'board',
                'recorded_by' => $this->linkVerifier()->id,
                'approval_id' => $approval,
            ]);

            $act->refresh();
        }

        return $act;
    }

    /**
     * §22's document, written straight through the scope.
     *
     * Deliberately not through `DocumentRegister`: this test is about whether the *global scope*
     * fails closed, and routing it through a writer with its own validation would make a scope
     * failure and a validation failure look the same from here. The register's own suite covers
     * the gates.
     */
    private function documentFor(LegalEntity $entity): LegalDocument
    {
        /** @var LegalDocument $document */
        $document = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'classification' => DocumentCategory::COMMERCIAL_LICENCE,
            'title' => 'Commercial licence '.$entity->id,
            'title_ar' => 'رخصة تجارية '.$entity->id,
            'reference' => 'CL-ISO-'.$entity->id,
            'issued_on' => '2026-01-04',
            'expires_on' => '2027-01-03',
            'expiry_provenance' => LegalDocument::ASSERTED,
            'state' => LegalDocument::ACTIVE,
        ]);

        return $document;
    }

    /** §23's exchange, written the same way and for the same reason. */
    private function correspondenceFor(LegalEntity $entity): LegalCorrespondence
    {
        /** @var LegalCorrespondence $thread */
        $thread = LegalCorrespondence::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'direction' => CorrespondenceVocabulary::INCOMING,
            'classification' => CorrespondenceVocabulary::INFORMATION_REQUEST,
            'subject' => 'Request for records '.$entity->id,
            'subject_ar' => 'طلب سجلات '.$entity->id,
            'received_on' => '2026-12-01',
            'state' => CorrespondenceVocabulary::RECEIVED,
            'response_due_state' => CorrespondenceVocabulary::DEADLINE_NOT_READ,
        ]);

        return $thread;
    }

    private function governanceProofFor(LegalEntity $entity): LegalGovernanceActRegistration
    {
        $act = $this->governanceActFor($entity, LegalGovernanceAct::RECORDED);

        $approval = $this->governanceApprovalFor(
            $entity,
            ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST,
            [
                'content_digest' => (string) $act->content_digest,
                'legal_governance_act_id' => (string) $act->id,
            ],
        );

        /** @var LegalGovernanceActRegistration $proof */
        $proof = LegalGovernanceActRegistration::query()->withoutLegalEntityScope()->create([
            'legal_governance_act_id' => $act->id,
            'legal_entity_id' => $entity->id,
            'external_party' => 'Department of Economic Development',
            'requirement' => GovernanceActKind::REGISTRATION_REQUIRED,
            'outcome' => LegalGovernanceActRegistration::REGISTERED,
            'filed_on' => '2026-12-02',
            'registered_on' => '2026-12-04',
            'authority_reference' => 'CR-ISO-'.$entity->id,
            'instrument_kind' => 'certificate',
            'approval_id' => $approval,
        ]);

        return $proof;
    }

    /** @param array<string, string> $payload */
    private function governanceApprovalFor(LegalEntity $entity, string $operation, array $payload): int
    {
        return (int) DB::table('approvals')->insertGetId([
            'operation' => $operation,
            'scope_kind' => 'legal_entity',
            'legal_entity_id' => $entity->id,
            'status' => 'approved',
            'payload' => json_encode($payload),
            'payload_digest' => hash('sha256', (string) json_encode($payload)),
            'requested_by' => $this->linkVerifier()->id,
            'requested_at' => now(),
            'decided_by' => $this->linkVerifier()->id,
            'decided_at' => now(),
            'consumed_at' => now(),
            'consumed_by' => $this->linkVerifier()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function registrationFor(LegalEntity $entity): LegalEntityRegistration
    {
        return LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'kind' => 'vat',
            'number' => 'VAT-'.$entity->id,
            'status' => 'active',
        ]);
    }

    /**
     * One obligation this entity owes.
     *
     * `origin` is `manual` with its provenance stated, because a derived obligation must name the
     * rule version that decided it and this fixture has no pack behind it — writing one anyway would
     * mean either a dangling rule id or a CHECK the schema would rightly refuse. The applicability is
     * `unknown`, which is what an obligation nobody has evaluated honestly says.
     */
    private function obligationFor(LegalEntity $entity): LegalObligation
    {
        return LegalObligation::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'obligation_key' => 'value_added_tax:vat.return',
            'period_key' => '2026-Q4',
            'trigger_key' => '',
            'topic' => 'value_added_tax',
            'recurrence' => 'periodic',
            'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'Written by the isolation fixture, with no pack behind it.',
            'applicability' => 'unknown',
            'compliance_status' => LegalObligation::UNKNOWN,
            'lifecycle_state' => LegalObligation::DRAFT,
            'determined_at' => now(),
        ]);
    }

    /**
     * One piece of evidence against that obligation.
     *
     * The entity is copied from the obligation rather than passed separately: the composite foreign
     * key onto `legal_obligations (id, legal_entity_id)` refuses a mismatched pair, which is the
     * protection this fixture would otherwise be the first thing to work around.
     */
    private function obligationEvidenceFor(LegalObligation $obligation): LegalObligationEvidence
    {
        return LegalObligationEvidence::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'kind' => LegalObligationEvidence::DOCUMENT,
            'reference' => 'ISO-'.$obligation->id,
            'recorded_at' => now(),
        ]);
    }

    /**
     * One rule's line against that obligation — §15's merged provenance.
     *
     * The entity is copied from the obligation for the same reason the evidence fixture copies it:
     * the composite foreign key onto `legal_obligations (id, legal_entity_id)` refuses a mismatched
     * pair, and a fixture that passed the entity separately would be the first thing to work around
     * the protection this suite exists to prove.
     */
    private function obligationContributionFor(LegalObligation $obligation): LegalObligationContribution
    {
        $version = $this->ruleVersionForIsolation();

        return LegalObligationContribution::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'legal_rule_id' => $version->legal_rule_id,
            'legal_rule_version_id' => $version->id,
            'activity_code' => 'trading',
            'applicability' => 'unknown',
            'determined_at' => now(),
        ]);
    }

    /**
     * One approved exemption standing against that obligation — §15's R15.11.
     *
     * Partial, so the fixture does not have to satisfy
     * `legal_obligations_exempt_rests_on_an_exception` by also moving the obligation's
     * applicability. This suite is about scope, not about what an exemption does.
     */
    private function obligationExceptionFor(LegalObligation $obligation): LegalObligationException
    {
        $version = $this->ruleVersionForIsolation();

        return LegalObligationException::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'legal_rule_id' => $version->legal_rule_id,
            'legal_rule_version_id' => $version->id,
            'scope' => 'Written by the isolation fixture',
            'is_full' => false,
            'effective_from' => '2026-01-01',
            'activity_code' => 'trading',
            'determined_at' => now(),
        ]);
    }

    /**
     * One tax provision under that entity — R10.18's estimate, scoped like everything else here.
     *
     * Written as a proposal: the lifecycle is not what this test is about, and a proposal is as
     * scoped as an approved one. If the entity scope leaked, it would leak a figure this business
     * asserted about its own unsettled tax, which is among the more private rows in the schema.
     */
    private function provisionFor(LegalEntity $entity): LegalTaxProvision
    {
        return LegalTaxProvision::query()->withoutLegalEntityScope()->create([
            ...$this->taxEntryFor($entity, 'vat'),
            'amount' => '1000.000000',
            'basis' => 'Written by the isolation fixture.',
            'basis_ar' => 'كتبه تثبيت العزل التجريبي.',
        ]);
    }

    /** One credit claimed against that entity's tax — R10.16's register. */
    private function taxCreditFor(LegalEntity $entity): LegalTaxCredit
    {
        return LegalTaxCredit::query()->withoutLegalEntityScope()->create([
            ...$this->taxEntryFor($entity, 'vat'),
            'amount' => '1000.000000',
            'eligibility' => LegalTaxCredit::UNCERTAIN,
            'eligibility_basis' => 'Written by the isolation fixture.',
            'eligibility_basis_ar' => 'كتبه تثبيت العزل التجريبي.',
        ]);
    }

    /** What that entity's taxable result came to for one period — R10.17's recorded half. */
    private function taxPeriodResultFor(LegalEntity $entity): LegalTaxPeriodResult
    {
        return LegalTaxPeriodResult::query()->withoutLegalEntityScope()->create([
            ...$this->taxEntryFor($entity, 'corporate_income'),
            'result' => '-1000.000000',
            'basis' => 'Written by the isolation fixture.',
            'basis_ar' => 'كتبه تثبيت العزل التجريبي.',
        ]);
    }

    /**
     * What a row on any of §10's three tax registers has in common with the others.
     *
     * @return array<string, mixed>
     */
    private function taxEntryFor(LegalEntity $entity, string $tax): array
    {
        return [
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'tax_type' => $tax,
            'period_from' => '2026-01-01',
            'period_to' => '2026-12-31',
            'currency_code' => 'KWD',
            'status' => LegalTaxProvision::PROPOSED,
            'content_digest' => hash('sha256', 'the isolation fixture'),
            'proposed_by' => $this->linkVerifier()->id,
            'proposed_at' => now(),
        ];
    }

    /**
     * One §11 audit sweep: a run, a period, a finding and a remediation request.
     *
     * Written directly rather than through `HistoricalAudit`, because the engine's own reads go
     * through this very scope — a fixture that ran a sweep would need a reader who reaches the
     * entity, which is the thing under test. The four rows are what a settled period looks like,
     * and the finding deliberately carries both a period and an `affected_periods` list so the row
     * exercises the nullable-period foreign key from its non-null side.
     */
    private function auditSweepFor(LegalEntity $entity): LegalAuditFinding
    {
        /** @var LegalAuditRun $run */
        $run = LegalAuditRun::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'scope_from' => '2026-01-01',
            'scope_to' => '2026-12-31',
            'requested_to' => '2026-12-31',
            'period_frequency' => AuditPeriod::YEAR,
            'company_ids' => [],
            'currency_code' => 'KWD',
            'state' => LegalAuditRun::COMPLETE,
            'periods_total' => 1,
            'periods_examined' => 1,
            'opened_at' => now(),
            'finished_at' => now(),
        ]);

        /** @var LegalAuditPeriod $period */
        $period = LegalAuditPeriod::query()->withoutLegalEntityScope()->create([
            'legal_audit_run_id' => $run->id,
            'legal_entity_id' => $entity->id,
            'period_key' => '2026',
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
            'state' => LegalAuditPeriod::EXAMINED,
            'rule_version_ids' => [],
            'rules_resolved_on' => '2026-01-01',
            'findings_count' => 1,
            'settled_at' => now(),
        ]);

        /** @var LegalAuditFinding $finding */
        $finding = LegalAuditFinding::query()->withoutLegalEntityScope()->create([
            'legal_audit_run_id' => $run->id,
            'legal_entity_id' => $entity->id,
            'legal_audit_period_id' => $period->id,
            'finding_type' => FindingType::SALES_WITHOUT_A_DECIDED_RATE,
            'scope' => ['legal_entity_id' => (int) $entity->id],
            'evidence' => [],
            'methodology' => 'Written by the isolation fixture.',
            'methodology_ar' => 'كتبه تثبيت العزل التجريبي.',
            'confidence' => FindingConfidence::INCOMPLETE_EVIDENCE,
            'affected_periods' => ['2026'],
            'remediation' => 'Written by the isolation fixture.',
            'remediation_ar' => 'كتبه تثبيت العزل التجريبي.',
            'figures' => [],
            'rule_version_ids' => [],
            'recorded_at' => now(),
        ]);

        LegalAuditRemediationRequest::query()->withoutLegalEntityScope()->create([
            'legal_audit_finding_id' => $finding->id,
            'legal_entity_id' => $entity->id,
            'note' => 'Written by the isolation fixture.',
            'state' => LegalAuditRemediationRequest::REQUESTED,
            'requested_at' => now(),
        ]);

        return $finding;
    }

    /**
     * One legal risk on that entity — §21's register.
     *
     * `possible` and with no penalty, so the fixture satisfies every CHECK without claiming a
     * finding nobody made. This suite is about scope, not about what a risk may say.
     */
    private function riskFor(LegalEntity $entity): LegalRisk
    {
        return LegalRisk::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'title' => 'Written by the isolation fixture',
            'title_ar' => 'كتبه تثبيت العزل التجريبي',
            'description' => 'Written by the isolation fixture.',
            'description_ar' => 'كتبه تثبيت العزل التجريبي.',
            'severity' => RiskVocabulary::LOW,
            'likelihood' => RiskVocabulary::RARE,
            'provenance' => 'observed',
            'detected_on' => '2026-01-01',
            'recorded_at' => now(),
        ]);
    }

    /**
     * One product compliance file of this entity's, and one document held against it — §16.
     *
     * The mirrored product deliberately carries a NULL `company_id`: that is how Odoo leaves a
     * product shared between the companies of one account, and a profile that inherited the
     * product's scope rather than carrying its own would be visible to every reader of that
     * account. `ProductComplianceProfile` is the first model in this codebase carrying both
     * `LegalEntityScoped` and `CompanyScoped`, so writing one here needs both opt-outs.
     */
    private function productComplianceFileFor(LegalEntity $entity, Company $company): ProductComplianceProfile
    {
        static $sequence = 0;
        $sequence++;

        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'KW'],
            [
                'level' => 'country',
                'country_code' => 'KW',
                'name' => 'Kuwait',
                'name_ar' => 'الكويت',
                'coverage_status' => 'active',
            ],
        );

        $mirrored = Product::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => 9000 + $sequence,
            'name' => 'Isolation fixture product '.$sequence,
            'active' => true,
        ]);

        $profile = ProductComplianceProfile::query()
            ->withoutLegalEntityScope()
            ->withoutCompanyScope()
            ->create([
                'legal_entity_id' => $entity->id,
                'company_id' => $company->id,
                'product_id' => $mirrored->id,
                'jurisdiction_id' => $jurisdiction->id,
                'role' => 'importer',
                'research_state' => 'not_researched',
            ]);

        ProductComplianceRecord::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'product_compliance_profile_id' => $profile->id,
            'kind' => 'market_registration',
            'status' => 'not_submitted',
            'recorded_at' => now(),
        ]);

        return $profile;
    }

    /** One case under that entity — §21's file, scoped like everything else here. */
    /**
     * What no address opens by its own number, and is this entity's all the same.
     *
     * @param  array<string, int>  $record
     */
    private function alsoOf(LegalEntity $entity, Company $company, array $record): void
    {
        $risk = LegalRisk::query()->withoutLegalEntityScope()->findOrFail($record[LegalRisk::class]);
        $duty = LegalObligation::query()->withoutLegalEntityScope()->findOrFail($record[LegalObligation::class]);
        $this->factFor($entity);
        $this->legalCostFor($entity);
        $this->productComplianceFileFor($entity, $company);
        $this->riskEvidenceFor($risk);
        $this->caseRiskFor(LegalCase::query()->withoutLegalEntityScope()->findOrFail($record[LegalCase::class]), $risk);
        $this->correspondenceEventFor(LegalCorrespondence::query()->withoutLegalEntityScope()->findOrFail($record[LegalCorrespondence::class]));
        $this->obligationEvidenceFor($duty);
        $this->obligationContributionFor($duty);
        $this->obligationExceptionFor($duty);
        $this->potentialMatchFor($this->screeningRunFor($entity));
        $this->controlExceptionFor($this->controlTestFor($this->controlFor($entity)));
    }

    private function caseFor(LegalEntity $entity): LegalCase
    {
        return LegalCase::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'type' => CaseVocabulary::DISPUTE,
            'forum' => CaseVocabulary::BETWEEN_THE_PARTIES,
            'posture' => CaseVocabulary::BROUGHT_AGAINST_US,
            'title' => 'Written by the isolation fixture',
            'title_ar' => 'كتبه تثبيت العزل التجريبي',
            'description' => 'Written by the isolation fixture.',
            'description_ar' => 'كتبه تثبيت العزل التجريبي.',
            'recorded_at' => now(),
        ]);
    }

    /** What that case concerns. The entity is copied from the case, as every child here copies its parent's. */
    private function caseRiskFor(LegalCase $case, LegalRisk $risk): LegalCaseRisk
    {
        return LegalCaseRisk::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $case->legal_entity_id,
            'legal_case_id' => $case->id,
            'legal_risk_id' => $risk->id,
            'link' => CaseVocabulary::CONTESTS_PENALTY,
            'recorded_at' => now(),
        ]);
    }

    /** The first thing that happened to that letter. */
    private function correspondenceEventFor(LegalCorrespondence $thread): LegalCorrespondenceEvent
    {
        return LegalCorrespondenceEvent::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $thread->legal_entity_id,
            'legal_correspondence_id' => $thread->id,
            'to_state' => CorrespondenceVocabulary::RECEIVED,
            'acted_at' => now(),
            'proof_reference' => 'ISO-'.$thread->id,
            'proof_party' => 'Written by the isolation fixture',
            'proof_received_on' => '2026-12-01',
        ]);
    }

    /**
     * One piece of evidence under that risk.
     *
     * The entity is copied from the risk, for the reason the obligation's evidence copies it: the
     * composite foreign key refuses a mismatched pair, and a fixture passing it separately would
     * be the first thing to work around the protection this suite exists to prove.
     */
    private function riskEvidenceFor(LegalRisk $risk): LegalRiskEvidence
    {
        return LegalRiskEvidence::query()->withoutLegalEntityScope()->create([
            'legal_risk_id' => $risk->id,
            'legal_entity_id' => $risk->legal_entity_id,
            'kind' => LegalRiskEvidence::DOCUMENT,
            'reference' => 'ISO-RISK-'.$risk->id,
            'provenance' => 'the isolation fixture',
            'recorded_at' => now(),
        ]);
    }

    /**
     * One sanctions-screening run under that entity — §24's R24.10.
     *
     * Deliberately a run that searched a real, dated list: a blocked run is the easy case, and what
     * this suite has to prove is that a *completed* screening — the one that carries a count and a
     * potential match under it — is still invisible to a reader who holds another entity.
     */
    private function screeningRunFor(LegalEntity $entity): SanctionsScreeningRun
    {
        /** @var SanctionsListVersion $list */
        $list = SanctionsListVersion::query()->firstOrCreate(
            ['source_key' => 'sanctions_lists', 'list_key' => 'isolation', 'content_digest' => hash('sha256', 'isolation')],
            [
                'publisher' => 'Written by the isolation fixture',
                'publisher_ar' => 'كتبه تثبيت العزل التجريبي',
                'published_at' => now()->toDateString(),
                'retrieved_at' => now(),
                'entry_count' => 1,
            ],
        );

        return SanctionsScreeningRun::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'sanctions_list_version_id' => $list->id,
            'subject_kind' => SanctionsVocabulary::SUBJECT_DIRECTOR,
            'subject_label' => 'Written by the isolation fixture',
            'criteria' => ['name' => 'Written by the isolation fixture'],
            'outcome' => SanctionsVocabulary::COMPLETED,
            'potential_matches' => 1,
            'ran_at' => now(),
        ]);
    }

    /**
     * One potential match under that run.
     *
     * The entity is copied from the run, for the reason the risk's evidence copies it: the composite
     * foreign key refuses a mismatched pair.
     */
    private function potentialMatchFor(SanctionsScreeningRun $run): SanctionsPotentialMatch
    {
        return SanctionsPotentialMatch::query()->withoutLegalEntityScope()->create([
            'sanctions_screening_run_id' => $run->id,
            'legal_entity_id' => $run->legal_entity_id,
            'list_entry_reference' => 'ISO-LIST-'.$run->id,
            'list_entry_label' => 'Written by the isolation fixture',
            'matched_on' => ['name'],
            'adjudication' => SanctionsVocabulary::PENDING,
        ]);
    }

    /** One complete internal control under that entity — §24's R24.26. */
    private function controlFor(LegalEntity $entity): ComplianceControl
    {
        return ComplianceControl::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'control_key' => 'isolation.control',
            'title' => 'Written by the isolation fixture',
            'title_ar' => 'كتبه تثبيت العزل التجريبي',
            'objective' => 'Written by the isolation fixture.',
            'objective_ar' => 'كتبه تثبيت العزل التجريبي.',
            'owner_user_id' => $this->userWith([])->id,
            'required_evidence' => ['reviewer_signoff'],
            'test_frequency' => ControlVocabulary::ANNUAL,
            'status' => ControlVocabulary::ACTIVE,
            'recorded_at' => now(),
        ]);
    }

    /** One recorded test of that control, which found it wanting. */
    private function controlTestFor(ComplianceControl $control): ComplianceControlTest
    {
        return ComplianceControlTest::query()->withoutLegalEntityScope()->create([
            'compliance_control_id' => $control->id,
            'legal_entity_id' => $control->legal_entity_id,
            'tested_by' => $this->userWith([])->id,
            'tested_on' => now()->toDateString(),
            'period_start' => now()->subMonth()->toDateString(),
            'period_end' => now()->toDateString(),
            'evidence_examined' => ['sample:ISO-1'],
            'result' => ControlVocabulary::INEFFECTIVE,
            'recorded_at' => now(),
        ]);
    }

    /** The exception that test raised — §24's R24.27. */
    private function controlExceptionFor(ComplianceControlTest $test): ComplianceControlException
    {
        return ComplianceControlException::query()->withoutLegalEntityScope()->create([
            'compliance_control_id' => $test->compliance_control_id,
            'compliance_control_test_id' => $test->id,
            'legal_entity_id' => $test->legal_entity_id,
            'tested_by' => $test->tested_by,
            'severity' => RiskVocabulary::LOW,
            'description' => 'Written by the isolation fixture.',
            'description_ar' => 'كتبه تثبيت العزل التجريبي.',
            'owner_user_id' => $this->userWith([])->id,
            'state' => ControlVocabulary::EXCEPTION_OPEN,
            'recorded_at' => now(),
        ]);
    }

    /** One recorded legal cost under that entity — §4's R4.18 and §24's R24.25. */
    private function legalCostFor(LegalEntity $entity): LegalCost
    {
        return LegalCost::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'category' => LegalCostVocabulary::ADVISOR_FEE,
            'state' => LegalCostVocabulary::INCURRED,
            'amount' => '1.000000',
            'currency' => 'AED',
            'period_start' => now()->subMonth()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'incurred_on' => now()->toDateString(),
            'reference' => 'ISO-COST-'.$entity->id,
            'description' => 'Written by the isolation fixture.',
            'description_ar' => 'كتبه تثبيت العزل التجريبي.',
            'recorded_at' => now(),
        ]);
    }

    /**
     * A rule version for the contribution to cite, built directly.
     *
     * Not through `LegalRuleRegistry`: a reviewed version costs an approval, an accepted source text
     * and a curator, and this suite is about scope rather than about the registry's own rules. The
     * contribution only needs a row to point at, and `draft` is the honest status for one nobody
     * reviewed.
     */
    private function ruleVersionForIsolation(): LegalRuleVersion
    {
        /** @var CountryPack $pack */
        $pack = CountryPack::query()->firstOrCreate(
            ['jurisdiction_id' => $this->jurisdictionForIsolation()->id, 'code' => 'AE.iso'],
            ['topic' => 'value_added_tax', 'title' => 'Isolation', 'title_ar' => 'العزل'],
        );

        /** @var CountryPackVersion $packVersion */
        $packVersion = CountryPackVersion::query()->firstOrCreate(
            ['country_pack_id' => $pack->id, 'version_label' => 'iso'],
            ['status' => CountryPackVersion::DRAFT, 'effective_from' => '2026-01-01', 'recorded_at' => now()],
        );

        /** @var LegalRule $rule */
        $rule = LegalRule::query()->firstOrCreate(
            ['country_pack_id' => $pack->id, 'key' => 'iso.rule'],
            ['kind' => RuleOutcome::FILING_REQUIREMENT, 'title' => 'Isolation', 'title_ar' => 'العزل'],
        );

        /** @var LegalRuleVersion $version */
        $version = LegalRuleVersion::query()->firstOrCreate(
            ['legal_rule_id' => $rule->id, 'version_label' => 'iso'],
            [
                'country_pack_version_id' => $packVersion->id,
                'status' => LegalRuleVersion::DRAFT,
                'expression' => ['always' => true],
                'expression_digest' => hash('sha256', 'iso'),
                'inputs' => [],
                'outcome' => ['form' => 'ISO', 'frequency' => 'quarter'],
                'effective_from' => '2026-01-01',
                'recorded_at' => now(),
            ],
        );

        return $version;
    }

    /** The one jurisdiction these fixtures hang obligations from. */
    private function jurisdictionForIsolation(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE'],
            [
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'United Arab Emirates',
                'name_ar' => 'الإمارات العربية المتحدة',
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            ],
        );

        return $jurisdiction;
    }

    /** @param  class-string  $model */
    private function unscopedCount(string $model): int
    {
        $query = $model::query()->withoutLegalEntityScope();

        /*
         * §16's product compliance file is the first model carrying `CompanyScoped` as well, so
         * dropping one scope leaves the other filtering and the count reads zero for rows the
         * fixture certainly wrote. Asked of the model rather than listed by name, so the next
         * doubly scoped model needs no edit here.
         */
        if (in_array(CompanyScoped::class, class_uses_recursive($model), true)) {
            $query->withoutCompanyScope();
        }

        return $query->count();
    }

    /**
     * Resolve both scopes the way the middlewares do, in that order.
     *
     * @param  list<int>|null  $companyIds
     */
    private function resolveFor(User $user, ?array $companyIds = null): void
    {
        app(CompanyContext::class)->resolve($user, $companyIds);
        app(LegalEntityContext::class)->resolve($user);
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function sorted(array $ids): array
    {
        sort($ids);

        return array_values($ids);
    }
}

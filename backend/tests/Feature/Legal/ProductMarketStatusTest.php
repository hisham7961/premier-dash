<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\JurisdictionRetention;
use App\Domain\Legal\Products\MarketStatusResolver;
use App\Domain\Legal\Products\ProductComplianceVocabulary;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\Product;
use App\Models\ProductClassification;
use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * One product, two markets, and the sentence §16 exists for.
 *
 * *"المنتج الواحد قد يكون ملتزماً في دولة وغير مكتمل التسجيل في دولة أخرى."* The owner's own
 * closing line, and the three things this file is here to prove about it:
 *
 * 1. An approval in Kuwait changes nothing about the UAE, and the UAE row is not touched.
 * 2. No arrangement of recorded facts yields a marketable status without an approved, in-force
 *    registration naming its authority and its number.
 * 3. A reformulation moves the status out of registered rather than carrying the old approval over.
 *
 * And the one §35 cares about most: an unresearched market reads as unresearched and never as
 * compliant, which is the failure that looks like success on a screen.
 *
 * Every fixture here is synthetic. No real product, registration number, authority reference or
 * customer appears, and the repository is public.
 */
final class ProductMarketStatusTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2027-03-15';

    private function asOf(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::TODAY);
    }

    private function resolver(): MarketStatusResolver
    {
        return new MarketStatusResolver;
    }

    // ------------------------------------------------------------------ fixtures

    /** @return array{0: Company, 1: Company} */
    private function companies(): array
    {
        [, $first, $second] = $this->seedCompanies();

        return [$first, $second];
    }

    /**
     * Read as somebody who holds this company, and resolve both scopes.
     *
     * The resolver reads `$profile->records()` through `LegalEntityScope`, which fails closed. A
     * test that built fixtures and never resolved a reader would see every status answer
     * `no_record_held` — correct behaviour for a caller with no grants, and useless as a test of
     * the statuses. Resolving a real reader is also the more faithful fixture: this is how the
     * resolver runs in a request.
     */
    private function readAs(Company $company): void
    {
        $reader = $this->userWith([], [$company->id]);
        app(CompanyContext::class)->resolve($reader, [$company->id]);
        app(LegalEntityContext::class)->resolve($reader);
    }

    private function jurisdiction(string $code, string $name, string $country = 'KW'): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code,
            'level' => 'country',
            'country_code' => $country,
            'name' => $name,
            'name_ar' => $name,
            'coverage_status' => 'active',
        ]);
    }

    private function authorityIn(Jurisdiction $jurisdiction): LegalAuthority
    {
        return LegalAuthority::query()->create([
            'jurisdiction_id' => $jurisdiction->id,
            'code' => 'regulator_'.$jurisdiction->code,
            'kind' => 'regulator',
            'name' => 'A product regulator',
            'name_ar' => 'جهة تنظيم المنتجات',
        ]);
    }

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
            'verified_by' => $this->owner()->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }

    private ?User $ownerUser = null;

    private function owner(): User
    {
        return $this->ownerUser ??= $this->userWith([], [], true);
    }

    /** A mirrored product with a NULL company_id, which is the ordinary state of a shared product. */
    private function product(Company $company, int $odooId = 101): Product
    {
        return Product::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => $odooId,
            'name' => 'Synthetic Product '.$odooId,
            'default_code' => 'SYN-'.$odooId,
            'active' => true,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function profile(
        LegalEntity $entity,
        Company $company,
        Product $product,
        Jurisdiction $jurisdiction,
        array $attributes = [],
    ): ProductComplianceProfile {
        return ProductComplianceProfile::query()->withoutLegalEntityScope()->withoutCompanyScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'product_id' => $product->id,
            'jurisdiction_id' => $jurisdiction->id,
            'role' => ProductComplianceVocabulary::IMPORTER,
            'research_state' => ProductComplianceVocabulary::RESEARCHED,
            'researched_at' => now(),
            'researched_by' => $this->owner()->id,
            ...$attributes,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function record(
        ProductComplianceProfile $profile,
        LegalAuthority $authority,
        array $attributes = [],
    ): ProductComplianceRecord {
        return ProductComplianceRecord::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $profile->legal_entity_id,
            'product_compliance_profile_id' => $profile->id,
            'kind' => ProductComplianceVocabulary::MARKET_REGISTRATION,
            'status' => ProductComplianceVocabulary::APPROVED,
            'authority_id' => $authority->id,
            'number' => 'SYN-REG-0001',
            'decided_on' => '2027-01-01',
            'effective_from' => '2027-01-01',
            'expires_on' => '2028-01-01',
            'recorded_at' => now(),
            ...$attributes,
        ]);
    }

    // ------------------------------------------- the owner's sentence, both halves at once

    #[Test]
    public function an_approval_in_one_market_leaves_the_next_market_untouched(): void
    {
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $product = $this->product($company);

        $kuwait = $this->jurisdiction('KW', 'Kuwait');
        $emirates = $this->jurisdiction('AE', 'United Arab Emirates', 'AE');

        $registered = $this->profile($entity, $company, $product, $kuwait);
        $this->record($registered, $this->authorityIn($kuwait));

        // The second market's row exists and nobody has researched it. This is the state §35 is
        // about: the product is plainly registered next door, and that says nothing here.
        $untouched = $this->profile($entity, $company, $product, $emirates, [
            'research_state' => ProductComplianceVocabulary::NOT_RESEARCHED,
            'researched_at' => null,
            'researched_by' => null,
        ]);

        $this->readAs($company);

        $first = $this->resolver()->resolve($registered, $this->asOf());
        $second = $this->resolver()->resolve($untouched, $this->asOf());

        self::assertSame(ProductComplianceVocabulary::STATUS_REGISTERED, $first->status);
        self::assertTrue($first->permitsMarketing());

        self::assertSame(ProductComplianceVocabulary::STATUS_NOT_RESEARCHED, $second->status);
        self::assertFalse($second->permitsMarketing());
        self::assertSame('nobody_has_researched_this_market', $second->reason);

        // And nothing wrote to the second row. The requirement says the approval must not
        // propagate; a resolver that "helpfully" copied a status would pass the assertions above
        // and fail this one.
        $untouched->refresh();
        self::assertSame(ProductComplianceVocabulary::NOT_RESEARCHED, $untouched->research_state);
        self::assertSame(0, $untouched->records()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function an_unresearched_market_is_unresearched_even_with_an_approval_recorded_against_it(): void
    {
        // The nastier form of the same error. A row half-filled by somebody who recorded a
        // registration and never recorded that they had established what the market requires: the
        // registration is real and it is not a finding that it is sufficient.
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');

        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction, [
            'research_state' => ProductComplianceVocabulary::NOT_RESEARCHED,
            'researched_at' => null,
            'researched_by' => null,
        ]);

        $this->record($profile, $this->authorityIn($jurisdiction));

        $this->readAs($company);

        $status = $this->resolver()->resolve($profile, $this->asOf());

        self::assertSame(ProductComplianceVocabulary::STATUS_NOT_RESEARCHED, $status->status);
        self::assertFalse($status->permitsMarketing());
    }

    // ------------------------------------------------------- no marketable status without evidence

    /**
     * Every way an approval can fail to carry a market, driven as a table.
     *
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, string}>
     */
    public static function nothingMarketableTable(): iterable
    {
        // [profile overrides, record overrides, expected status]
        yield 'nobody researched it' => [
            ['research_state' => ProductComplianceVocabulary::NOT_RESEARCHED, 'researched_at' => null, 'researched_by' => null],
            [],
            ProductComplianceVocabulary::STATUS_NOT_RESEARCHED,
        ];
        yield 'submitted and undecided' => [
            [],
            ['status' => ProductComplianceVocabulary::SUBMITTED, 'submitted_on' => '2027-02-01', 'number' => null, 'decided_on' => null],
            ProductComplianceVocabulary::STATUS_IN_PROGRESS,
        ];
        yield 'approved and the window has run out' => [
            [],
            ['effective_from' => '2025-01-01', 'expires_on' => '2026-01-01'],
            ProductComplianceVocabulary::STATUS_INCOMPLETE,
        ];
        yield 'approved and the window has not opened' => [
            [],
            ['effective_from' => '2027-06-01', 'expires_on' => '2028-06-01'],
            ProductComplianceVocabulary::STATUS_INCOMPLETE,
        ];
        yield 'recorded as expired' => [
            [],
            ['status' => ProductComplianceVocabulary::EXPIRED, 'submitted_on' => '2026-01-01', 'number' => null, 'decided_on' => null],
            ProductComplianceVocabulary::STATUS_INCOMPLETE,
        ];
        yield 'suspended by the authority' => [
            [],
            ['status' => ProductComplianceVocabulary::SUSPENDED, 'submitted_on' => '2026-01-01', 'number' => null, 'decided_on' => null],
            ProductComplianceVocabulary::STATUS_SUSPENDED,
        ];
        yield 'withdrawn' => [
            [],
            ['status' => ProductComplianceVocabulary::WITHDRAWN, 'submitted_on' => '2026-01-01', 'number' => null, 'decided_on' => null],
            ProductComplianceVocabulary::STATUS_WITHDRAWN,
        ];
        yield 'recorded and never submitted' => [
            [],
            ['status' => ProductComplianceVocabulary::NOT_SUBMITTED, 'number' => null, 'decided_on' => null],
            ProductComplianceVocabulary::STATUS_NO_RECORD_HELD,
        ];
        yield 'approved against another formulation' => [
            ['formulation_version' => 2, 'label_version' => 1],
            ['granted_for_formulation_version' => 1, 'granted_for_label_version' => 1],
            ProductComplianceVocabulary::STATUS_INCOMPLETE,
        ];
        yield 'approved against another label' => [
            ['formulation_version' => 1, 'label_version' => 3],
            ['granted_for_formulation_version' => 1, 'granted_for_label_version' => 2],
            ProductComplianceVocabulary::STATUS_INCOMPLETE,
        ];
        yield 'approved and silent about what it covers' => [
            ['formulation_version' => 2],
            ['granted_for_formulation_version' => null],
            ProductComplianceVocabulary::STATUS_INCOMPLETE,
        ];
    }

    /**
     * @param  array<string, mixed>  $profileOverrides
     * @param  array<string, mixed>  $recordOverrides
     */
    #[Test]
    #[DataProvider('nothingMarketableTable')]
    public function no_arrangement_of_recorded_facts_is_marketable_without_an_approval_in_force(
        array $profileOverrides,
        array $recordOverrides,
        string $expected,
    ): void {
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');

        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction, $profileOverrides);
        $this->record($profile, $this->authorityIn($jurisdiction), $recordOverrides);

        $this->readAs($company);

        $status = $this->resolver()->resolve($profile->fresh(), $this->asOf());

        self::assertSame($expected, $status->status);
        self::assertFalse(
            $status->permitsMarketing(),
            'a product read as marketable on evidence that does not support it',
        );
    }

    #[Test]
    public function a_reformulation_moves_the_status_out_of_registered(): void
    {
        // R16.18's third acceptance, as the sequence a user actually performs: register the
        // product, then reformulate it. The registration row is not edited — an authority's
        // decision is not rewritten because the product changed — and the status moves anyway.
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');

        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction, [
            'formulation_version' => 4,
            'label_version' => 2,
        ]);

        $record = $this->record($profile, $this->authorityIn($jurisdiction), [
            'granted_for_formulation_version' => 4,
            'granted_for_label_version' => 2,
        ]);

        $this->readAs($company);

        self::assertSame(
            ProductComplianceVocabulary::STATUS_REGISTERED,
            $this->resolver()->resolve($profile, $this->asOf())->status,
        );

        $profile->update(['formulation_version' => 5]);

        $after = $this->resolver()->resolve($profile->fresh(), $this->asOf());

        self::assertSame(ProductComplianceVocabulary::STATUS_INCOMPLETE, $after->status);
        self::assertFalse($after->permitsMarketing());
        self::assertSame('the_approval_was_granted_against_another_formulation_or_label', $after->reason);

        // The authority's record is exactly as it was.
        $record->refresh();
        self::assertSame(4, (int) $record->granted_for_formulation_version);
        self::assertSame(ProductComplianceVocabulary::APPROVED, $record->status);
    }

    #[Test]
    public function an_installation_that_versions_nothing_still_reads_registered_and_says_so(): void
    {
        /*
         * The other half of the version rule, and the one a boolean would get wrong. R16.8's
         * versioned formulation record does not exist in this repository yet, so on the day §16
         * ships nothing numbers a formulation. There is no reformulation to have been carried
         * over — withholding the status here would make every honest registration read as
         * incomplete — so the status stands and the missing binding is published beside it.
         */
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');

        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);
        $this->record($profile, $this->authorityIn($jurisdiction), ['document_reference' => 'file://synthetic']);

        $this->readAs($company);

        $status = $this->resolver()->resolve($profile, $this->asOf());

        self::assertSame(ProductComplianceVocabulary::STATUS_REGISTERED, $status->status);
        self::assertContains('no_formulation_or_label_version_is_recorded_on_either_side', $status->caveats);
    }

    // ----------------------------------------------------------- the three kinds of nothing

    #[Test]
    public function researched_with_nothing_recorded_is_not_the_same_as_unresearched(): void
    {
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');
        $product = $this->product($company);

        $researched = $this->profile($entity, $company, $product, $jurisdiction);

        $unresearched = $this->profile($entity, $company, $product, $this->jurisdiction('AE', 'Emirates', 'AE'), [
            'research_state' => ProductComplianceVocabulary::NOT_RESEARCHED,
            'researched_at' => null,
            'researched_by' => null,
        ]);

        $needsNothing = $this->profile($entity, $company, $product, $this->jurisdiction('SA', 'Saudi Arabia', 'SA'), [
            'research_state' => ProductComplianceVocabulary::NO_REGISTRATION_REQUIRED,
        ]);

        $this->readAs($company);

        // Three rows, no registration on any of them, three different answers — which is the whole
        // reason `research_state` is a column rather than an inference from what else is held.
        self::assertSame(
            ProductComplianceVocabulary::STATUS_NO_RECORD_HELD,
            $this->resolver()->resolve($researched, $this->asOf())->status,
        );
        self::assertSame(
            ProductComplianceVocabulary::STATUS_NOT_RESEARCHED,
            $this->resolver()->resolve($unresearched, $this->asOf())->status,
        );

        $required = $this->resolver()->resolve($needsNothing, $this->asOf());
        self::assertSame(ProductComplianceVocabulary::STATUS_NO_REGISTRATION_REQUIRED, $required->status);

        // Only the researched finding carries a market. The other two claim nothing.
        self::assertTrue($required->permitsMarketing());
        self::assertFalse($this->resolver()->resolve($researched, $this->asOf())->permitsMarketing());
        self::assertFalse($this->resolver()->resolve($unresearched, $this->asOf())->permitsMarketing());
    }

    #[Test]
    public function a_research_finding_names_its_author_or_the_database_refuses_it(): void
    {
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);

        $this->expectException(QueryException::class);

        $this->profile($entity, $company, $this->product($company), $this->jurisdiction('KW', 'Kuwait'), [
            'research_state' => ProductComplianceVocabulary::NO_REGISTRATION_REQUIRED,
            'researched_at' => null,
            'researched_by' => null,
        ]);
    }

    // -------------------------------------------------------------------- the caveats

    #[Test]
    public function a_lapsed_licence_beside_a_good_registration_is_a_caveat_and_not_a_status(): void
    {
        /*
         * §16 wants the licence listed distinctly from the registration. What it must NOT become is
         * this platform deciding the market requires a licence: no approved rule in this
         * installation says so, and inventing one is the owner's first standing prohibition. So a
         * recorded licence that has lapsed is reported, and the registration's status stands.
         */
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');
        $authority = $this->authorityIn($jurisdiction);

        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);
        $this->record($profile, $authority, ['document_reference' => 'file://synthetic']);
        $this->record($profile, $authority, [
            'kind' => ProductComplianceVocabulary::HEALTH_LICENCE,
            'number' => 'SYN-LIC-0001',
            'effective_from' => '2025-01-01',
            'expires_on' => '2026-01-01',
            'document_reference' => 'file://synthetic',
        ]);

        $this->readAs($company);

        $status = $this->resolver()->resolve($profile, $this->asOf());

        self::assertSame(ProductComplianceVocabulary::STATUS_REGISTERED, $status->status);
        self::assertContains('a_recorded_health_licence_is_not_in_force', $status->caveats);
    }

    #[Test]
    public function a_licence_nobody_recorded_raises_nothing_at_all(): void
    {
        // The mirror of the test above, and the more important of the two: silence about a document
        // is not evidence that one is required. A resolver that raised a caveat for every record
        // kind it did not find would be reporting an obligation nobody enacted.
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');

        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);

        $this->record($profile, $this->authorityIn($jurisdiction), ['document_reference' => 'file://synthetic']);

        $this->readAs($company);

        $status = $this->resolver()->resolve($profile, $this->asOf());

        self::assertNotContains('a_recorded_health_licence_is_not_in_force', $status->caveats);
        self::assertNotContains('a_recorded_conformity_certificate_is_not_in_force', $status->caveats);
    }

    #[Test]
    public function an_unrecorded_regulator_reads_as_unknown_rather_than_as_blank(): void
    {
        // R16.3's acceptance. A null authority with nothing saying the null is meaningful renders
        // as an empty cell, which a reader takes for a rendering fault rather than for a gap.
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');

        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);

        $this->record($profile, $this->authorityIn($jurisdiction), [
            'status' => ProductComplianceVocabulary::SUBMITTED,
            'submitted_on' => '2027-02-01',
            'number' => null,
            'decided_on' => null,
            'authority_id' => null,
        ]);

        $this->readAs($company);

        $status = $this->resolver()->resolve($profile, $this->asOf());

        self::assertFalse($status->regulatorIsKnown());
        self::assertContains('the_regulator_behind_a_recorded_document_is_unknown', $status->caveats);

        $wire = $status->toArray();
        self::assertFalse($wire['regulator_is_known']);
        self::assertNull($wire['authority_id']);
    }

    #[Test]
    public function every_status_and_caveat_the_resolver_can_emit_reads_in_both_languages(): void
    {
        /*
         * Arabic is this product's default language, so a missing sentence is a missing sentence
         * for the primary audience. Read off the resolver's own source for the reason
         * `RuleTraceReasonCoverageTest` reads off the evaluator's: the reasons are string literals
         * inside the arms that emit them, and exposing them as a constant to be checked would widen
         * the class's surface to satisfy a test.
         */
        $source = (string) file_get_contents(
            app_path('Domain/Legal/Products/MarketStatusResolver.php')
        );

        preg_match_all("/'([a-z][a-z_]{20,})'/", $source, $found);

        $keys = array_values(array_unique(array_filter(
            $found[1],
            static fn (string $key): bool => ! str_starts_with($key, 'registration_')
                && ! in_array($key, ['not_researched', 'no_record_held', 'registered'], true),
        )));

        self::assertGreaterThanOrEqual(15, count($keys), 'the extractor found almost nothing');

        /** @var array<string, mixed> $en */
        $en = require base_path('lang/en/legal.php');
        /** @var array<string, mixed> $ar */
        $ar = require base_path('lang/ar/legal.php');

        $missing = [];

        foreach ($keys as $key) {
            foreach (['en' => $en, 'ar' => $ar] as $locale => $dictionary) {
                if (! array_key_exists('product_market_'.$key, $dictionary)) {
                    $missing[] = $locale.':'.$key;
                }
            }
        }

        self::assertSame([], $missing, 'a reason or caveat with no sentence: '.implode(', ', $missing));
    }

    #[Test]
    public function every_recorded_status_reaches_a_market_status(): void
    {
        // A recorded status with no arm in the resolver falls to the unreachable branch, which says
        // so — but says so on a screen, to an owner, rather than here. Driven over the vocabulary
        // so that a seventh recorded status fails the build instead.
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);

        foreach (ProductComplianceVocabulary::RECORD_STATUSES as $index => $recorded) {
            $jurisdiction = $this->jurisdiction('J'.$index, 'Market '.$index);

            $profile = $this->profile($entity, $company, $this->product($company, 500 + $index), $jurisdiction);

            $this->record($profile, $this->authorityIn($jurisdiction), [
                'status' => $recorded,
                'submitted_on' => '2026-01-01',
                'number' => $recorded === ProductComplianceVocabulary::APPROVED ? 'SYN-REG-'.$index : null,
                'decided_on' => $recorded === ProductComplianceVocabulary::APPROVED ? '2027-01-01' : null,
            ]);

            $this->readAs($company);

            $status = $this->resolver()->resolve($profile, $this->asOf());

            self::assertTrue(
                ProductComplianceVocabulary::isAStatus($status->status),
                $recorded.' produced '.$status->status,
            );
            self::assertNotSame(
                'the_recorded_registration_states_nothing_this_engine_knows',
                $status->reason,
                $recorded.' has no arm in the resolver',
            );
        }
    }

    #[Test]
    public function marketability_is_a_positive_test_of_the_two_statuses_that_claim_it(): void
    {
        // The guard on the guard. A status added to the vocabulary and not reasoned about must fall
        // to the side that withholds the claim, which is only true while this is a whitelist.
        $marketable = array_values(array_filter(
            ProductComplianceVocabulary::STATUSES,
            ProductComplianceVocabulary::permitsMarketing(...),
        ));

        self::assertSame([
            ProductComplianceVocabulary::STATUS_REGISTERED,
            ProductComplianceVocabulary::STATUS_NO_REGISTRATION_REQUIRED,
        ], $marketable);

        self::assertFalse(
            ProductComplianceVocabulary::permitsMarketing('a_status_added_without_reading_this_file'),
        );
    }

    #[Test]
    public function the_recorded_holder_of_a_registration_travels_with_the_status(): void
    {
        // R16.2. A registration held by a third-party agent is a real registration that confers
        // nothing on this legal person, and a screen showing the number without the holder invites
        // the reader to assume it is theirs. The resolver publishes the recorded holder and makes
        // no judgement about whether it is the same party — two spellings of one company are not
        // two companies, and one spelling is not proof of identity.
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');
        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);

        $this->record($profile, $this->authorityIn($jurisdiction), [
            'holder_name' => 'A Synthetic Agency',
        ]);

        $this->readAs($company);

        $status = $this->resolver()->resolve($profile, $this->asOf());

        self::assertTrue($status->holderIsRecorded());
        self::assertSame('A Synthetic Agency', $status->toArray()['holder_name']);
    }

    #[Test]
    public function an_unrecorded_holder_is_stated_as_unrecorded(): void
    {
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');
        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);
        $this->record($profile, $this->authorityIn($jurisdiction));

        $this->readAs($company);

        $wire = $this->resolver()->resolve($profile, $this->asOf())->toArray();

        self::assertFalse($wire['holder_is_recorded']);
        self::assertNull($wire['holder_name']);
    }

    #[Test]
    public function the_regulatory_classification_says_whether_it_cites_a_source(): void
    {
        /*
         * R16.7. The failure this guards is the Odoo product category being read as a regulatory
         * class: one is a commercial grouping the sales team invented and the other decides which
         * rules apply. A classification nobody sourced is somebody's recollection, and the wire
         * says which it is rather than leaving a client to assume.
         */
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');
        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);
        $this->record($profile, $this->authorityIn($jurisdiction));

        $this->readAs($company);

        $wire = $this->resolver()->resolve($profile, $this->asOf())->toArray();

        self::assertNull($wire['classification']['scheme']);
        self::assertNull($wire['classification']['code']);
        self::assertFalse($wire['classification']['cites_a_source']);
        self::assertContains('the_regulatory_classification_is_not_researched', $wire['caveats']
            ? array_column($wire['caveats'], 'key')
            : []);
    }

    #[Test]
    public function a_classification_without_a_source_version_cannot_be_stored(): void
    {
        // R16.7 at the database. A scheme and a code with nothing saying where they were read from
        // is the product category wearing a regulatory name.
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);

        $file = $this->profile($entity, $company, $this->product($company), $this->jurisdiction('KW', 'Kuwait'));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('legal_source_version_id');

        ProductClassification::query()->create([
            'legal_entity_id' => $entity->id,
            'product_compliance_profile_id' => $file->id,
            'scheme' => 'synthetic_scheme',
            'code' => 'SYN-1',
            'legal_source_version_id' => null,
        ]);
    }

    #[Test]
    public function the_researchers_own_words_travel_with_a_no_registration_required_finding(): void
    {
        // The one status with no document anywhere behind it. Published in both languages, because
        // a finding an Arabic-reading owner cannot read is a finding they cannot check.
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);

        $profile = $this->profile($entity, $company, $this->product($company), $this->jurisdiction('KW', 'Kuwait'), [
            'research_state' => ProductComplianceVocabulary::NO_REGISTRATION_REQUIRED,
            'notes' => 'Synthetic finding written by a test.',
            'notes_ar' => 'نتيجة تجريبية كتبها اختبار.',
        ]);

        $this->readAs($company);

        $wire = $this->resolver()->resolve($profile, $this->asOf())->toArray();

        self::assertSame(ProductComplianceVocabulary::STATUS_NO_REGISTRATION_REQUIRED, $wire['status']);
        self::assertSame('Synthetic finding written by a test.', $wire['research']['note']);
        self::assertSame('نتيجة تجريبية كتبها اختبار.', $wire['research']['note_ar']);
    }

    #[Test]
    public function an_unresearched_market_publishes_no_classification_and_no_note(): void
    {
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);

        $profile = $this->profile($entity, $company, $this->product($company), $this->jurisdiction('KW', 'Kuwait'), [
            'research_state' => ProductComplianceVocabulary::NOT_RESEARCHED,
            'researched_at' => null,
            'researched_by' => null,
        ]);

        $this->readAs($company);

        $wire = $this->resolver()->resolve($profile, $this->asOf())->toArray();

        self::assertNull($wire['classification']);
        self::assertNull($wire['research']);
        self::assertSame([], $wire['caveats']);
    }

    #[Test]
    public function a_regulator_that_decided_a_product_document_cannot_be_removed(): void
    {
        /*
         * The authority key is `nullOnDelete`, as it is for entity registrations: an approval that
         * happened is still an approval, and `MarketStatus::regulatorIsKnown()` is what makes the
         * missing regulator visible instead of blank. But the guard in `LegalServiceProvider` runs
         * first, and it counts what `JurisdictionRetention::AUTHORITY_TABLES` lists — so a table
         * added without a line there would be detached in silence by the cascade.
         *
         * Worth proving twice over, because the `an_approval_is_evidenced` CHECK requires an
         * approved row to name its authority: without the guard the cascade would not detach the
         * row at all, it would fail the delete with a constraint violation nobody can read.
         */
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');
        $authority = $this->authorityIn($jurisdiction);

        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);
        $this->record($profile, $authority);

        self::assertTrue(JurisdictionRetention::authorityIsHeldUp($authority));
        self::assertSame(1, JurisdictionRetention::authorityInventory($authority)['product_documents']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('1 product documents');

        $authority->delete();
    }

    #[Test]
    public function a_market_holding_a_product_file_cannot_be_removed(): void
    {
        // The same one level up. A file whose market had been nulled would carry a registration
        // number, an expiry and a marketable status for nowhere.
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');

        $this->profile($entity, $company, $this->product($company), $jurisdiction);

        self::assertTrue(JurisdictionRetention::isHeldUp($jurisdiction));
        self::assertSame(
            1,
            JurisdictionRetention::inventory($jurisdiction)['records']['product_compliance_profiles'] ?? 0,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Refusing to delete jurisdiction');

        $jurisdiction->delete();
    }

    // -------------------------------------------------------------------- isolation

    #[Test]
    public function a_profile_of_one_company_is_invisible_to_a_reader_holding_only_the_other(): void
    {
        /*
         * §16: *"strict company and connection isolation everywhere"*, and R16.19's acceptance that
         * *"a compliance record for a product the reader's companies do not reach is not returned"*.
         *
         * The product deliberately has a NULL company_id — the ordinary state of a product Odoo
         * shares between the companies of one account — so a profile that inherited the product's
         * scope rather than carrying its own would be visible to both readers here, and this is the
         * test that would catch it.
         */
        $this->seedPermissions();
        [$first, $second] = $this->companies();

        $product = $this->product($first);
        self::assertNull($product->company_id, 'the fixture must use a shared product to be worth running');

        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');

        $mine = $this->profile($this->entityLinkedTo($first, 'First Entity'), $first, $product, $jurisdiction);
        $theirs = $this->profile($this->entityLinkedTo($second, 'Second Entity'), $second, $product, $jurisdiction);

        $reader = $this->userWith([], [$first->id]);
        app(CompanyContext::class)->resolve($reader, [$first->id]);
        app(LegalEntityContext::class)->resolve($reader);

        $visible = ProductComplianceProfile::query()->pluck('id')->map(intval(...))->all();

        self::assertSame([$mine->id], $visible);
        self::assertNotContains($theirs->id, $visible);
    }

    #[Test]
    public function a_reader_with_no_grants_reads_no_compliance_record(): void
    {
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');
        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);
        $this->record($profile, $this->authorityIn($jurisdiction));

        $stranger = $this->userWith([]);
        app(CompanyContext::class)->resolve($stranger, []);
        app(LegalEntityContext::class)->resolve($stranger);

        self::assertSame(0, ProductComplianceProfile::query()->count());
        self::assertSame(0, ProductComplianceRecord::query()->count());
    }

    #[Test]
    public function a_grant_on_one_odoo_account_does_not_reach_the_other_accounts_product_file(): void
    {
        // Both accounts number their first company 1 and both hold a product with odoo_id 101. An
        // id collision is the only state in which this test proves anything.
        $this->seedPermissions();
        [, $alphaFirst, , , $betaFirst] = $this->seedTwoConnections();

        self::assertSame(1, (int) $alphaFirst->odoo_id);
        self::assertSame(1, (int) $betaFirst->odoo_id);

        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');

        $alpha = $this->profile(
            $this->entityLinkedTo($alphaFirst, 'Alpha Holdings'),
            $alphaFirst,
            $this->product($alphaFirst),
            $jurisdiction,
        );

        $this->profile(
            $this->entityLinkedTo($betaFirst, 'Beta Holdings'),
            $betaFirst,
            $this->product($betaFirst),
            $jurisdiction,
        );

        $reader = $this->userWith([], [$alphaFirst->id]);
        app(CompanyContext::class)->resolve($reader, [$alphaFirst->id]);
        app(LegalEntityContext::class)->resolve($reader);

        self::assertSame(
            [$alpha->id],
            ProductComplianceProfile::query()->pluck('id')->map(intval(...))->all(),
        );
    }

    #[Test]
    public function one_file_per_product_market_entity_and_role(): void
    {
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $product = $this->product($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');

        $this->profile($entity, $company, $product, $jurisdiction);

        // The same party in another role on the same product-market is a different file, because
        // the duties differ — that one must be allowed.
        $this->profile($entity, $company, $product, $jurisdiction, [
            'role' => ProductComplianceVocabulary::DISTRIBUTOR,
        ]);

        self::assertSame(
            2,
            ProductComplianceProfile::query()->withoutLegalEntityScope()->withoutCompanyScope()->count(),
        );

        // A second file for the same four is not.
        $this->expectException(QueryException::class);
        $this->profile($entity, $company, $product, $jurisdiction);
    }

    #[Test]
    public function an_approval_with_no_number_or_authority_cannot_be_stored(): void
    {
        // R16.18 at the database: the one claim that must never be storable. The resolver enforces
        // the rest of the chain, and a CHECK is what makes this half true for every writer,
        // including a future importer nobody has written yet.
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');
        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);

        $this->expectException(QueryException::class);

        $this->record($profile, $this->authorityIn($jurisdiction), [
            'status' => ProductComplianceVocabulary::APPROVED,
            'number' => null,
        ]);
    }

    #[Test]
    public function a_conformity_certificate_names_the_standard_it_certifies(): void
    {
        $this->seedPermissions();
        [$company] = $this->companies();

        $entity = $this->entityLinkedTo($company);
        $jurisdiction = $this->jurisdiction('KW', 'Kuwait');
        $profile = $this->profile($entity, $company, $this->product($company), $jurisdiction);

        $this->expectException(QueryException::class);

        $this->record($profile, $this->authorityIn($jurisdiction), [
            'kind' => ProductComplianceVocabulary::CONFORMITY_CERTIFICATE,
            'standard_reference' => null,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Adapters\ExternalSourceRegistry;
use App\Domain\Legal\Modules\Adapters\SourceOutcome;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\ModuleApplicability;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §24's module registry, its external-source seam and its three-state applicability.
 *
 * Three rules are under test and each of them fails in the reassuring direction:
 *
 * - **R24.1.** The registry answers "which compliance modules exist" once, and it may not claim a
 *   record store that is not there. A registry that named a plausible neighbouring table would put
 *   a navigation entry on top of a module with nothing behind it, which §24 forbids by name.
 * - **R24.5.** Every external source is unconfigured, and a refusal is a refusal rather than an
 *   empty result. An adapter that answered with an empty list would let a screen print "no
 *   matches", which is a screening result from a screening that never happened.
 * - **R24.3.** Applicability has three states, and an unresearched module is `unknown` — never
 *   `not_applicable`, and never counted into a decided share.
 */
final class ComplianceModulesTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------------------
    // R24.1 — the registry
    // -----------------------------------------------------------------------------------

    #[Test]
    public function the_registry_declares_the_nineteen_modules_section_twenty_four_names(): void
    {
        self::assertCount(19, ComplianceModuleRegistry::all());
        self::assertSame(
            array_keys(ComplianceModuleRegistry::all()),
            ComplianceModuleRegistry::keys(),
            'The keyed map and the key list must agree, or a caller iterating one sees a module the '
            .'other does not.',
        );
    }

    #[Test]
    public function every_module_names_a_permission_that_exists_and_a_label_in_both_languages(): void
    {
        $catalogue = Permissions::catalogue();

        foreach (ComplianceModuleRegistry::all() as $key => $module) {
            self::assertArrayHasKey(
                $module->permission,
                $catalogue,
                $key.' names a permission that is not in the catalogue, so nothing would gate it.',
            );
            self::assertNotSame('', trim($module->label), $key.' has no English label');
            self::assertNotSame('', trim($module->labelAr), $key.' has no Arabic label');
            self::assertNotSame(
                $module->label,
                $module->labelAr,
                $key.' has the same text in both languages, which means one of them is not a '
                .'translation.',
            );
        }
    }

    #[Test]
    public function a_module_never_claims_a_record_store_that_does_not_exist(): void
    {
        // The failure this catches is not a typo. It is a registry that names a plausible
        // neighbouring table so the module looks finished, which is exactly how §24's "placeholder
        // menu entry" arrives in a codebase that was trying not to build one.
        foreach (ComplianceModuleRegistry::all() as $key => $module) {
            if ($module->recordModel === null) {
                continue;
            }

            self::assertTrue(
                class_exists($module->recordModel),
                $key.' names the record model '.$module->recordModel.', which does not exist.',
            );
        }
    }

    #[Test]
    public function a_module_with_no_record_store_says_why_in_both_languages(): void
    {
        $withoutAStore = array_diff_key(
            ComplianceModuleRegistry::all(),
            ComplianceModuleRegistry::withARecordStore(),
        );

        self::assertNotSame(
            [],
            $withoutAStore,
            'If every module had a store this guard would be vacuous — and the honest state of §24 '
            .'today is that most do not.',
        );

        foreach ($withoutAStore as $key => $module) {
            self::assertFalse($module->hasRecordStore(), $key);
            self::assertNotNull($module->absentBecause, $key.' is absent and does not say why');
            self::assertNotNull($module->absentBecauseAr, $key.' does not say why in Arabic');
            self::assertNotSame('', trim((string) $module->absentBecause), $key);
        }
    }

    #[Test]
    public function a_module_that_has_a_record_store_claims_no_reason_for_being_absent(): void
    {
        // Both directions. A module with a store and an "absent because" sentence would print a
        // reason for a gap that has been closed, which is the kind of stale text a reader believes.
        foreach (ComplianceModuleRegistry::withARecordStore() as $key => $module) {
            self::assertNull($module->absentBecause, $key.' has a store and an absence reason');
            self::assertNull($module->absentBecauseAr, $key);
        }
    }

    #[Test]
    public function the_three_stores_this_workstream_built_are_declared_against_their_modules(): void
    {
        $expected = [
            ComplianceModuleRegistry::SANCTIONS_SCREENING => 'SanctionsScreeningRun',
            ComplianceModuleRegistry::INTERNAL_CONTROLS => 'ComplianceControl',
            ComplianceModuleRegistry::LEGAL_COST_FORECAST => 'LegalCost',
        ];

        foreach ($expected as $key => $model) {
            $module = ComplianceModuleRegistry::get($key);

            self::assertInstanceOf(ComplianceModule::class, $module);
            self::assertTrue($module->hasRecordStore(), $key.' should hold records now');
            self::assertSame($model, $module->toArray()['record_model']);
        }
    }

    #[Test]
    public function the_money_module_is_gated_by_the_financial_exposure_key_and_the_party_modules_by_the_party_key(): void
    {
        // The two keys that narrow `legal.view`. Getting these wrong is not a tidiness problem: it
        // would serve a shareholder's name or a cost forecast to a reader holding only `legal.view`.
        self::assertSame(
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            ComplianceModuleRegistry::get(ComplianceModuleRegistry::LEGAL_COST_FORECAST)?->permission,
        );

        foreach ([ComplianceModuleRegistry::BANKING_KYC, ComplianceModuleRegistry::SANCTIONS_SCREENING] as $key) {
            self::assertSame(
                Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                ComplianceModuleRegistry::get($key)?->permission,
                $key.' names people and must be behind the sensitive-parties key.',
            );
        }
    }

    #[Test]
    public function an_undeclared_key_is_not_a_module(): void
    {
        self::assertFalse(ComplianceModuleRegistry::exists('tax_center'));
        self::assertNull(ComplianceModuleRegistry::get('tax_center'));
    }

    // -----------------------------------------------------------------------------------
    // R24.5 — the external-source seam
    // -----------------------------------------------------------------------------------

    #[Test]
    public function every_external_source_a_module_names_has_an_adapter(): void
    {
        foreach (ComplianceModuleRegistry::needingAnExternalSource() as $key => $module) {
            $adapter = ExternalSourceRegistry::for((string) $module->externalSource);

            self::assertSame((string) $module->externalSource, $adapter->key(), $key);
        }
    }

    #[Test]
    public function the_default_driver_for_every_source_is_the_unconfigured_one(): void
    {
        self::assertFalse(
            ExternalSourceRegistry::anyConfigured(),
            'No external compliance source can be configured in this repository: §24 lists them all '
            .'as external prerequisites, and a configured one here would be a simulated one.',
        );

        foreach (ExternalSourceRegistry::all() as $key => $adapter) {
            self::assertFalse($adapter->isConfigured(), $key.' claims to be configured');
        }
    }

    #[Test]
    public function a_blocked_source_refuses_with_a_reason_and_never_with_an_empty_result(): void
    {
        foreach (ExternalSourceRegistry::all() as $key => $adapter) {
            $outcome = $adapter->query(['subject' => 'anything']);

            self::assertSame(SourceOutcome::BLOCKED, $outcome->state, $key);
            self::assertFalse($outcome->isAnswered(), $key);
            self::assertSame([], $outcome->payload, $key.' carries a payload on a refusal');
            self::assertNotSame('', trim((string) $outcome->detail), $key.' refuses without a reason');
            self::assertNotSame('', trim((string) $outcome->detailAr), $key.' has no Arabic reason');

            // And the refusal converts to the honest unavailable state the rest of the platform
            // prints, rather than needing a second vocabulary on the screen.
            self::assertSame(Metric::UNAVAILABLE, $outcome->metric()->state, $key);
            self::assertNull($outcome->metric()->value, $key.' refusal carries a value');
        }
    }

    #[Test]
    public function a_refusal_does_not_echo_the_request_back(): void
    {
        // The request normally carries the names and identity numbers of the people being screened.
        // §32's privacy-by-default rule keeps those out of ordinary responses, and a refusal is not
        // a reason to make an exception of it.
        $outcome = ExternalSourceRegistry::for(ComplianceModuleRegistry::SOURCE_SANCTIONS_LISTS)
            ->query(['name' => 'Synthetic Party One', 'passport' => 'SYNTH-0001']);

        $serialised = json_encode($outcome->toArray(), JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('Synthetic Party One', $serialised);
        self::assertStringNotContainsString('SYNTH-0001', $serialised);
    }

    #[Test]
    public function an_undeclared_source_is_refused_rather_than_quietly_answered(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ExternalSourceRegistry::for('some_feed_nobody_declared');
    }

    // -----------------------------------------------------------------------------------
    // R24.3 — applicable, not applicable, unknown
    // -----------------------------------------------------------------------------------

    #[Test]
    public function a_module_nobody_has_researched_is_unknown_and_emphatically_not_not_applicable(): void
    {
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));

        $answers = app(ModuleApplicability::class)->forEntity($entity);

        self::assertCount(19, $answers);

        foreach ($answers as $key => $answer) {
            self::assertSame(
                ModuleApplicability::UNKNOWN,
                $answer['state'],
                $key.' was decided from nothing at all.',
            );
            self::assertNotSame('', trim($answer['basis']), $key.' is unknown and does not say why');
            self::assertNotSame('', trim($answer['basis_ar']), $key);
            self::assertSame([], $answer['evidence'], $key.' cites evidence it does not have');
        }
    }

    #[Test]
    public function with_no_published_pack_every_module_is_unknown_for_a_coverage_reason(): void
    {
        // The subtler version. The entity has a live customs registration, which would otherwise
        // make customs applicable — but nobody has researched the country's law at all, so no
        // conclusion about any module is available there.
        $entity = $this->entityIn($this->jurisdiction('KW', covered: false));
        $this->registration($entity, 'customs');

        $answers = app(ModuleApplicability::class)->forEntity($entity);

        self::assertSame(
            ModuleApplicability::UNKNOWN,
            $answers[ComplianceModuleRegistry::CUSTOMS]['state'],
        );
        self::assertStringContainsString(
            'No coverage means unknown',
            $answers[ComplianceModuleRegistry::CUSTOMS]['basis'],
        );
    }

    #[Test]
    public function a_live_registration_makes_its_module_applicable_and_names_the_registration(): void
    {
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->registration($entity, 'customs');

        $answers = app(ModuleApplicability::class)->forEntity($entity);

        self::assertSame(
            ModuleApplicability::APPLICABLE,
            $answers[ComplianceModuleRegistry::CUSTOMS]['state'],
        );
        self::assertSame(
            ['registration:customs'],
            $answers[ComplianceModuleRegistry::CUSTOMS]['evidence'],
        );

        // And it decides nothing about any other module. An entity that imports goods is not
        // thereby an entity with employees.
        self::assertSame(
            ModuleApplicability::UNKNOWN,
            $answers[ComplianceModuleRegistry::EMPLOYMENT_LABOUR]['state'],
        );
    }

    #[Test]
    public function a_deregistration_is_the_one_negative_and_only_with_nothing_live_beside_it(): void
    {
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->registration($entity, 'customs', status: 'deregistered');

        $answers = app(ModuleApplicability::class)->forEntity($entity);

        self::assertSame(
            ModuleApplicability::NOT_APPLICABLE,
            $answers[ComplianceModuleRegistry::CUSTOMS]['state'],
            'An authority\'s deregistration is positive evidence, unlike the absence of a record.',
        );

        // Now give the same entity a live excise registration. Customs compliance applies again,
        // because the module's evidence is any of its kinds and `customs` was only one of them.
        $this->registration($entity, 'excise');

        $again = app(ModuleApplicability::class)->forEntity($entity->fresh() ?? $entity);

        self::assertSame(
            ModuleApplicability::APPLICABLE,
            $again[ComplianceModuleRegistry::CUSTOMS]['state'],
            'A live registration outranks a deregistration of a sibling kind.',
        );
    }

    #[Test]
    public function an_ai_proposed_fact_never_switches_a_module_on(): void
    {
        // §33: an AI reviewer role is not human legal sign-off, and `LegalEntityFact::conclusive()`
        // is where that is enforced. This asserts the applicability engine really goes through it
        // rather than reading the table.
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->fact($entity, LegalFactKey::SHAREHOLDER, LegalFactKey::AI_PROPOSED);

        $answers = app(ModuleApplicability::class)->forEntity($entity);

        self::assertSame(
            ModuleApplicability::UNKNOWN,
            $answers[ComplianceModuleRegistry::BANKING_KYC]['state'],
            'A model\'s proposal made a compliance module applicable.',
        );

        $this->fact($entity, LegalFactKey::SHAREHOLDER, LegalFactKey::OBSERVED);

        $again = app(ModuleApplicability::class)->forEntity($entity);

        self::assertSame(
            ModuleApplicability::APPLICABLE,
            $again[ComplianceModuleRegistry::BANKING_KYC]['state'],
        );
        self::assertSame(['fact:shareholder'], $again[ComplianceModuleRegistry::BANKING_KYC]['evidence']);
    }

    #[Test]
    public function unknown_is_excluded_from_the_numerator_and_kept_in_the_denominator(): void
    {
        // Both halves of R24.3's second sentence. Dropping unknown from the denominator too would
        // make a scope where nothing is known read as fully decided, which is the same clean-bill
        // failure §4 forbids for the compliance score.
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->registration($entity, 'customs');

        $applicability = app(ModuleApplicability::class);
        $share = $applicability->decidedShare($applicability->forEntity($entity));

        self::assertSame(Metric::ESTIMATED, $share->state, 'A partial picture is badged as partial.');
        self::assertSame(19, $share->meta['denominator']);
        self::assertSame(1, $share->meta['numerator']);
        self::assertSame(18, $share->meta['excluded_unknown']);
        self::assertNotNull($share->basis);
        self::assertNotNull($share->basisAr);
    }

    #[Test]
    public function an_empty_scope_reports_unavailable_rather_than_nought_per_cent(): void
    {
        $share = app(ModuleApplicability::class)->decidedShare([]);

        self::assertSame(Metric::UNAVAILABLE, $share->state);
        self::assertNull($share->value, 'Nought per cent decided reads as a measurement of ignorance.');
    }

    // -----------------------------------------------------------------------------------
    // Isolation
    // -----------------------------------------------------------------------------------

    #[Test]
    public function another_entitys_registration_does_not_decide_this_entitys_applicability(): void
    {
        [, $first, $second] = $this->seedCompanies();

        $jurisdiction = $this->jurisdiction('AE', covered: true);
        $mine = $this->linkedEntity($first, 'Mine', $jurisdiction);
        $theirs = $this->linkedEntity($second, 'Theirs', $jurisdiction);

        $this->registration($theirs, 'customs');

        // First prove the fixture is real: under its own reader, the other entity's registration
        // does make customs applicable. Without this the assertion below would pass against a
        // registration that was never written, which is how an isolation test comes to assert
        // nothing at all.
        $this->scopeWith($second);

        self::assertSame(
            ModuleApplicability::APPLICABLE,
            app(ModuleApplicability::class)->forEntity($theirs)[ComplianceModuleRegistry::CUSTOMS]['state'],
        );

        $this->scopeWith($first);

        $answers = app(ModuleApplicability::class)->forEntity($mine);

        self::assertSame(
            ModuleApplicability::UNKNOWN,
            $answers[ComplianceModuleRegistry::CUSTOMS]['state'],
            'Another legal person\'s registration decided this one\'s applicability.',
        );
    }

    // -----------------------------------------------------------------------------------
    // Fixtures
    // -----------------------------------------------------------------------------------

    private function jurisdiction(string $code, bool $covered): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => $code],
            [
                'level' => 'country',
                'country_code' => $code,
                'name' => $code.' Country',
                'name_ar' => 'دولة '.$code,
                'timezone' => 'Asia/Dubai',
                'coverage_status' => $covered ? 'active' : Jurisdiction::COVERAGE_UNKNOWN,
            ],
        );

        return $jurisdiction;
    }

    private function entityIn(Jurisdiction $jurisdiction): LegalEntity
    {
        [, $company] = $this->seedCompanies();

        $entity = $this->linkedEntity($company, 'Premier Holding', $jurisdiction);

        // Resolved deliberately rather than left ambient: `LegalEntityScope` fails closed, so a
        // test that forgot this would read every applicability as `unknown` and pass for the wrong
        // reason — which is the one failure mode this file is least able to afford.
        $this->scopeWith($company);

        return $entity;
    }

    private function scopeWith(Company $company): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $company->id]);
        app(CompanyContext::class)->resolve($reader, [(int) $company->id]);
        app(LegalEntityContext::class)->resolve($reader);
    }

    private function linkedEntity(Company $company, string $name, Jurisdiction $jurisdiction): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) $jurisdiction->country_code,
            'jurisdiction_id' => $jurisdiction->id,
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }

    private function registration(LegalEntity $entity, string $kind, string $status = 'active'): LegalEntityRegistration
    {
        /** @var LegalEntityRegistration $registration */
        $registration = LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $entity->jurisdiction_id,
            'kind' => $kind,
            'number' => strtoupper($kind).'-SYNTH-'.$entity->id,
            'status' => $status,
            'registered_on' => '2026-01-01',
            'effective_from' => '2026-01-01',
            'created_by' => $this->userWith([], [], true)->id,
        ]);

        return $registration;
    }

    private function fact(LegalEntity $entity, string $key, string $provenance): LegalEntityFact
    {
        /** @var LegalEntityFact $fact */
        $fact = LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => $key,
            'value' => ['name' => 'Synthetic Holder', 'percent' => '100.0000'],
            'provenance' => $provenance,
            'effective_from' => '2026-01-01',
            'recorded_at' => now(),
            'recorded_by' => $this->userWith([], [], true)->id,
        ]);

        return $fact;
    }
}

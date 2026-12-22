<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Currency;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\User;
use App\Models\UserLegalEntityAccess;

/**
 * One company, the people who keep its register, and risks recorded through the register itself.
 */
trait KeepsARiskRegister
{
    private ?LegalEntity $company = null;

    /** @var array<string, User> */
    private array $people = [];

    private function company(): LegalEntity
    {
        if ($this->company !== null) {
            return $this->company;
        }

        foreach (['KWD' => 3, 'AED' => 2] as $code => $places) {
            Currency::query()->firstOrCreate(['code' => $code], ['name' => $code, 'symbol' => $code, 'decimal_places' => $places]);
        }

        return $this->company = $this->anotherCompany('Cedarline Trading', 'سيدارلاين للتجارة');
    }

    private function anotherCompany(string $name, string $nameAr): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name, 'name_ar' => $nameAr,
            'country_code' => 'KW', 'status' => 'active', 'functional_currency' => 'KWD',
        ]);

        return $entity;
    }

    private function place(string $code, string $name, string $nameAr): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(['code' => $code], [
            'level' => 'country', 'country_code' => $code, 'name' => $name, 'name_ar' => $nameAr,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        return $jurisdiction;
    }

    /** The same person each time for the same permissions, reaching the companies named. */
    private function person(string $who, array $permissions, LegalEntity ...$reaches): User
    {
        if (! isset($this->people[$who])) {
            $this->seedPermissions();
            $this->people[$who] = $this->userWith([Permissions::LEGAL_VIEW, ...$permissions]);

            foreach ($reaches === [] ? [$this->company()] : $reaches as $entity) {
                UserLegalEntityAccess::query()->create(['user_id' => $this->people[$who]->id, 'legal_entity_id' => $entity->id]);
            }
        }

        return $this->people[$who];
    }

    private function officer(): User
    {
        return $this->person('officer', [
            Permissions::LEGAL_MANAGE_OBLIGATIONS,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ]);
    }

    private function director(): User
    {
        return $this->person('director', [Permissions::LEGAL_APPROVE_ACTIONS]);
    }

    /** @param  array<string, mixed>  $about */
    private function recorded(array $about = [], ?LegalEntity $entity = null): LegalRisk
    {
        $entity ??= $this->company();
        $by = $this->officer();
        app(LegalEntityContext::class)->resolve($by->fresh());

        [$risk, $problems] = app(RiskRegister::class)->record($about + [
            'legal_entity_id' => (int) $entity->id,
            'title' => 'A return filed late', 'title_ar' => 'إقرار قُدِّم متأخراً',
            'description' => 'Filed after the date it was due.', 'description_ar' => 'قُدِّم بعد موعده.',
            'severity' => RiskVocabulary::HIGH, 'likelihood' => RiskVocabulary::LIKELY,
            'provenance' => 'observed', 'detected_on' => '2026-03-12',
        ], $by);

        self::assertSame([], $problems);

        /** @var LegalRisk $risk */
        return $risk;
    }

    private function riskUrl(LegalRisk $risk, string $rest = ''): string
    {
        return '/api/v1/legal/entities/'.$risk->legal_entity_id.'/risks/'.$risk->id.$rest;
    }
}

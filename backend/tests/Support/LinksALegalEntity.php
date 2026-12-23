<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A legal entity and the company, or companies, it is verified against.
 *
 * A reader reaches an entity through a verified link, so most tests about who may see what start
 * with one. The names are invented.
 */
trait LinksALegalEntity
{
    private ?User $linkVerifier = null;

    /** @param  array<string, mixed>  $overrides */
    private function legalEntity(?Company $company = null, array $overrides = []): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create($overrides + [
            'name' => 'Cedarline Trading '.bin2hex(random_bytes(3)),
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => $company?->country_code ?? 'KW',
            'status' => 'active',
        ]);

        if ($company !== null) {
            $this->linkCompany($entity, $company);
        }

        return $entity;
    }

    private function linkCompany(LegalEntity $entity, Company $company, string $state = 'verified'): void
    {
        $this->linkVerifier ??= $this->userWith([]);

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => $state,
            // A verification names who made it, or the database refuses the row.
            'verified_by' => $state === 'verified' ? $this->linkVerifier->id : null,
            'verified_at' => $state === 'verified' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);
    }

    private function unlinkCompany(LegalEntity $entity, Company $company): void
    {
        DB::table('legal_entity_companies')
            ->where('legal_entity_id', $entity->id)
            ->where('company_id', $company->id)
            ->update(['link_state' => 'proposed', 'verified_by' => null, 'verified_at' => null]);
    }
}

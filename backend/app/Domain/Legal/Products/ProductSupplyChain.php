<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Legal\EntityBooks;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\Partner;
use App\Models\ProductComplianceProfile;
use App\Models\ProductMarketParty;
use App\Models\ProductParty;
use App\Models\ProductSite;
use App\Models\ProductSiteCertificate;
use App\Models\ProductSiteCertificateCoverage;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Who makes, imports, distributes and answers for a product, and what covers the place it is made.
 *
 * A party is one row however many roles it holds. A certificate belongs to a site, and that it
 * reaches a particular product in a particular market is something a person read on it: a factory
 * can be certified for one line and make the product on another.
 */
final readonly class ProductSupplyChain
{
    public function __construct(private AuditLogger $audit, private CompanyContext $companies) {}

    /**
     * @param  array<string, mixed>  $values
     * @return array{0: ProductParty|null, 1: list<string>}
     */
    public function recordParty(LegalEntity $entity, array $values, User $by): array
    {
        $companyId = (int) $values['company_id'];
        $problems = $this->companyProblems($entity, $companyId);
        $name = trim((string) ($values['name'] ?? ''));

        if ($name === '') {
            $problems[] = 'a_party_needs_a_name';
        }

        if (isset($values['partner_id']) && ! Partner::query()->whereKey((int) $values['partner_id'])->exists()) {
            $problems[] = 'the_contact_is_not_in_your_books';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $country = isset($values['country_code']) ? strtoupper((string) $values['country_code']) : null;

        $known = ProductParty::query()
            ->where('legal_entity_id', $entity->id)
            ->where('company_id', $companyId)
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->when($country === null, fn ($query) => $query->whereNull('country_code'))
            ->when($country !== null, fn ($query) => $query->where('country_code', $country))
            ->first();

        if ($known instanceof ProductParty) {
            // The same party named twice. A second row would split its roles between two parties.
            return [$known, []];
        }

        /** @var ProductParty $party */
        $party = ProductParty::query()->create([
            'legal_entity_id' => (int) $entity->id,
            'company_id' => $companyId,
            'name' => $name,
            'country_code' => $country,
            'registration_number' => $values['registration_number'] ?? null,
            'partner_id' => $values['partner_id'] ?? null,
            'created_by' => (int) $by->id,
        ]);

        // The id and the country. The name is what `legal.view_sensitive_parties` protects, and the
        // audit trail is read by people who may not hold it.
        $this->audit->log('legal.product_party_recorded', $party, context: [
            'country_code' => $country,
        ], actor: $by, companyId: $companyId);

        return [$party, []];
    }

    /**
     * Give a party a role for one product in one market.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductMarketParty|null, 1: list<string>}
     */
    public function assign(ProductComplianceProfile $file, array $values, User $by): array
    {
        $party = ProductParty::query()
            ->whereKey((int) $values['product_party_id'])
            ->where('legal_entity_id', $file->legal_entity_id)
            ->first();

        $problems = [];

        if (! $party instanceof ProductParty) {
            $problems[] = 'the_party_is_not_on_record_here';
        }

        $role = (string) ($values['role'] ?? '');

        if (! in_array($role, ProductComplianceVocabulary::ROLES, true)) {
            $problems[] = 'the_role_is_not_one_of_ours';
        }

        $siteId = $values['product_site_id'] ?? null;

        if ($siteId !== null) {
            if ($role !== ProductComplianceVocabulary::MANUFACTURER) {
                $problems[] = 'only_a_manufacturer_has_a_site_here';
            }

            if (! ProductSite::query()->whereKey((int) $siteId)
                ->where('product_party_id', $party?->id ?? 0)->exists()) {
                $problems[] = 'the_site_does_not_belong_to_this_party';
            }
        }

        $from = isset($values['effective_from']) ? CarbonImmutable::parse((string) $values['effective_from']) : null;
        $to = isset($values['effective_to']) ? CarbonImmutable::parse((string) $values['effective_to']) : null;

        if ($from !== null && $to !== null && $to->lt($from)) {
            $problems[] = 'the_end_is_before_the_start';
        }

        $problems = [...$problems, ...ProductFiles::documentProblems((int) $file->legal_entity_id, $values['legal_document_id'] ?? null)];

        if ($problems !== [] || $party === null) {
            return [null, $problems];
        }

        if ($to === null && ProductMarketParty::query()
            ->where('product_compliance_profile_id', $file->id)
            ->where('product_party_id', $party->id)
            ->where('role', $role)
            ->whereNull('effective_to')
            ->exists()) {
            return [null, ['this_party_already_holds_this_role']];
        }

        /** @var ProductMarketParty $held */
        $held = ProductMarketParty::query()->create([
            'legal_entity_id' => (int) $file->legal_entity_id,
            'product_compliance_profile_id' => (int) $file->id,
            'product_party_id' => (int) $party->id,
            'product_site_id' => $siteId,
            'role' => $role,
            'effective_from' => $from?->toDateString(),
            'effective_to' => $to?->toDateString(),
            'legal_document_id' => $values['legal_document_id'] ?? null,
            'recorded_by' => (int) $by->id,
        ]);

        $this->audit->log('legal.product_role_assigned', $held, context: [
            'product_party_id' => (int) $party->id,
            'role' => $role,
        ], actor: $by, companyId: (int) $file->company_id);

        return [$held, []];
    }

    /** @return array{0: ProductMarketParty|null, 1: list<string>} */
    public function end(ProductMarketParty $held, CarbonImmutable $on, User $by): array
    {
        if ($held->effective_to !== null) {
            return [null, ['this_role_has_already_ended']];
        }

        if ($held->effective_from !== null && $on->lt(CarbonImmutable::parse((string) $held->effective_from))) {
            return [null, ['the_end_is_before_the_start']];
        }

        $held->update(['effective_to' => $on->toDateString()]);
        $this->audit->log('legal.product_role_ended', $held, context: [
            'role' => $held->role, 'effective_to' => $on->toDateString(),
        ], actor: $by);

        return [$held, []];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{0: ProductSite|null, 1: list<string>}
     */
    public function recordSite(LegalEntity $entity, ProductParty $party, array $values, User $by): array
    {
        $problems = [];

        if ((int) $party->legal_entity_id !== (int) $entity->id) {
            $problems[] = 'the_party_is_not_on_record_here';
        }

        if (trim((string) ($values['name'] ?? '')) === '') {
            $problems[] = 'a_site_needs_a_name';
        }

        if (isset($values['legal_entity_establishment_id']) && ! LegalEntityEstablishment::query()
            ->whereKey((int) $values['legal_entity_establishment_id'])
            ->where('legal_entity_id', $entity->id)
            ->exists()) {
            $problems[] = 'the_premises_are_not_this_entity_s';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var ProductSite $site */
        $site = ProductSite::query()->create([
            'legal_entity_id' => (int) $entity->id,
            'company_id' => (int) $party->company_id,
            'product_party_id' => (int) $party->id,
            'legal_entity_establishment_id' => $values['legal_entity_establishment_id'] ?? null,
            'name' => trim((string) $values['name']),
            'country_code' => isset($values['country_code']) ? strtoupper((string) $values['country_code']) : null,
            'address' => $values['address'] ?? null,
            'created_by' => (int) $by->id,
        ]);

        $this->audit->log('legal.product_site_recorded', $site, context: [
            'product_party_id' => (int) $party->id, 'country_code' => $site->country_code,
        ], actor: $by, companyId: (int) $site->company_id);

        return [$site, []];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{0: ProductSiteCertificate|null, 1: list<string>}
     */
    public function recordCertificate(ProductSite $site, array $values, User $by): array
    {
        $problems = [];

        if (! in_array($values['kind'] ?? null, ProductComplianceVocabulary::SITE_CERTIFICATE_KINDS, true)) {
            $problems[] = 'the_kind_of_certificate_is_not_one_of_ours';
        }

        foreach (['standard_reference', 'number', 'issued_by'] as $field) {
            if (trim((string) ($values[$field] ?? '')) === '') {
                $problems[] = 'a_site_certificate_needs_its_standard_its_number_and_its_issuer';

                break;
            }
        }

        if (isset($values['authority_id']) && ! LegalAuthority::query()->whereKey((int) $values['authority_id'])->exists()) {
            $problems[] = 'the_authority_is_not_on_record';
        }

        if (isset($values['issued_on'], $values['expires_on'])
            && CarbonImmutable::parse((string) $values['expires_on'])->lt(CarbonImmutable::parse((string) $values['issued_on']))) {
            $problems[] = 'the_end_is_before_the_start';
        }

        $problems = [...$problems, ...ProductFiles::documentProblems((int) $site->legal_entity_id, $values['legal_document_id'] ?? null)];

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var ProductSiteCertificate $certificate */
        $certificate = ProductSiteCertificate::query()->create([
            'legal_entity_id' => (int) $site->legal_entity_id,
            'company_id' => (int) $site->company_id,
            'product_site_id' => (int) $site->id,
            'recorded_by' => (int) $by->id,
            ...array_intersect_key($values, array_flip([
                'kind', 'standard_reference', 'number', 'issued_by', 'authority_id', 'scope', 'issued_on',
                'expires_on', 'legal_document_id',
            ])),
        ]);

        $this->audit->log('legal.product_site_certificate_recorded', $certificate, context: [
            'product_site_id' => (int) $site->id,
            'kind' => $certificate->kind,
            'expires_on' => $certificate->expires_on?->toDateString(),
        ], actor: $by, companyId: (int) $site->company_id);

        return [$certificate, []];
    }

    /** @return array{0: ProductSiteCertificate|null, 1: list<string>} */
    public function withdrawCertificate(ProductSiteCertificate $certificate, CarbonImmutable $on, User $by): array
    {
        if ($certificate->withdrawn_on !== null) {
            return [null, ['this_certificate_is_already_withdrawn']];
        }

        $certificate->update(['withdrawn_on' => $on->toDateString()]);
        $this->audit->log('legal.product_site_certificate_withdrawn', $certificate, context: [
            'withdrawn_on' => $on->toDateString(),
        ], actor: $by, companyId: (int) $certificate->company_id);

        return [$certificate, []];
    }

    /**
     * Record that a certificate's scope reaches this product in this market.
     *
     * Refused where the site does not make the product in this file, because a certificate for a
     * place that has nothing to do with the product covers nothing.
     *
     * @return array{0: ProductSiteCertificateCoverage|null, 1: list<string>}
     */
    public function cover(ProductComplianceProfile $file, ProductSiteCertificate $certificate, ?string $note, User $by): array
    {
        if ((int) $certificate->legal_entity_id !== (int) $file->legal_entity_id) {
            return [null, ['the_certificate_is_not_on_record_here']];
        }

        $makesIt = ProductMarketParty::query()
            ->where('product_compliance_profile_id', $file->id)
            ->where('product_site_id', $certificate->product_site_id)
            ->exists();

        if (! $makesIt) {
            return [null, ['the_product_is_not_recorded_as_made_at_that_site']];
        }

        /** @var ProductSiteCertificateCoverage $coverage */
        $coverage = ProductSiteCertificateCoverage::query()->firstOrCreate([
            'product_site_certificate_id' => (int) $certificate->id,
            'product_compliance_profile_id' => (int) $file->id,
        ], [
            'legal_entity_id' => (int) $file->legal_entity_id,
            'note' => $note,
            'recorded_by' => (int) $by->id,
            'recorded_at' => CarbonImmutable::now(),
        ]);

        if ($coverage->wasRecentlyCreated) {
            $this->audit->log('legal.product_site_certificate_covers', $coverage, context: [
                'product_site_certificate_id' => (int) $certificate->id,
                'product_compliance_profile_id' => (int) $file->id,
            ], actor: $by, companyId: (int) $file->company_id);
        }

        return [$coverage, []];
    }

    /** @return list<string> */
    private function companyProblems(LegalEntity $entity, int $companyId): array
    {
        if (! $this->companies->isGranted($companyId)) {
            return ['the_company_is_not_one_you_hold'];
        }

        return in_array($companyId, EntityBooks::verifiedCompanies($entity), true)
            ? []
            : ['the_company_is_not_linked_to_this_entity_by_a_verified_link'];
    }
}

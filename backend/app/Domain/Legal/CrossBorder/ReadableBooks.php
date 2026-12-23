<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\EntityBooks;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\Partner;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The books of a legal entity that one reader may open.
 *
 * Two grants meet here: the reader's to the entity, which the scope has already settled, and the
 * reader's to each company. A document carries a customer's name and an amount, so holding the
 * entity is not enough to read one.
 */
final readonly class ReadableBooks
{
    public function __construct(private CompanyContext $companies) {}

    /** @return list<int> the entity's verified companies this reader holds */
    public function of(LegalEntity $entity): array
    {
        return array_values(array_intersect(EntityBooks::verifiedCompanies($entity), $this->companies->grantedIds()));
    }

    /** @return Collection<int, Company> the same companies, with their names and currencies */
    public function companies(LegalEntity $entity): Collection
    {
        return Company::query()->whereKey($this->of($entity))->orderBy('id')->get();
    }

    /**
     * The books somebody asked about: one of those companies', or where none is named the entity's own.
     * Null where there are none such or the reader does not hold them.
     *
     * @param  int|string|null  $companyId  as a request gave it
     */
    public function chosen(LegalEntity $entity, int|string|null $companyId): Company|LegalEntity|null
    {
        return $companyId === null ? EntityBooks::named($entity, null) : $this->one($entity, (int) $companyId);
    }

    /** @return list<Company|LegalEntity> every set of its books this reader may open: those companies', or the entity's own */
    public function sets(LegalEntity $entity): array
    {
        $own = EntityBooks::named($entity, null);

        return $own === null ? array_values($this->companies($entity)->all()) : [$own];
    }

    /** @return list<int> the other companies of this one's Odoo account that the reader holds */
    public function beside(Company $company): array
    {
        return Company::query()
            ->where('odoo_connection_id', $company->odoo_connection_id)
            ->whereKeyNot($company->id)->whereKey($this->companies->grantedIds())
            ->pluck('id')->map(intval(...))->values()->all();
    }

    /** One of those companies, or nothing where the entity or the reader does not hold it. */
    public function one(LegalEntity $entity, int $companyId): ?Company
    {
        return in_array($companyId, $this->of($entity), true) ? Company::query()->find($companyId) : null;
    }

    /**
     * Read or write what is kept about these books, whichever companies the screen is showing.
     *
     * A book is opened by what its reader holds, and what somebody recorded about it lies under the
     * companies they chose to look at. Read under that choice alone, a payment on file is one that
     * nobody recorded.
     *
     * @template T
     *
     * @param  list<int>|null  $companyIds  null for every company the reader holds
     * @param  callable(): T  $work
     * @return T
     */
    public function opened(?array $companyIds, callable $work): mixed
    {
        $companyIds ??= $this->companies->grantedIds();

        if ($this->companies->isUnscoped() || array_diff($companyIds, $this->companies->ids()) === []) {
            return $work();
        }

        return $this->companies->preserving(function () use ($companyIds, $work): mixed {
            // No more than the reader holds: a company they do not hold drops out here.
            $this->companies->resolve($this->companies->user(), $companyIds);

            return $work();
        });
    }

    /** Whether every company behind the entity is one this reader holds. */
    public function areWhole(LegalEntity $entity): bool
    {
        $verified = EntityBooks::verifiedCompanies($entity);

        return $verified !== [] && array_diff($verified, $this->companies->grantedIds()) === [];
    }

    /** @return list<int> the Odoo accounts those companies keep their books in */
    public function connections(LegalEntity $entity): array
    {
        return Company::query()->whereKey($this->of($entity))
            ->distinct()->pluck('odoo_connection_id')->map(intval(...))->values()->all();
    }

    /** An invoice or a bill in those companies' books, whichever of them somebody is looking at. */
    public function document(LegalEntity $entity, int $invoiceId): ?Invoice
    {
        return Invoice::query()->withoutCompanyScope()->whereIn('company_id', $this->of($entity))->find($invoiceId);
    }

    /**
     * A product one of those companies could have sold. An account shares a product between its
     * companies by leaving the company empty, so the account decides where the company does not.
     */
    public function product(LegalEntity $entity, int $productId): ?Product
    {
        $companies = $this->of($entity);

        return Product::query()->withoutCompanyScope()
            ->whereIn('odoo_connection_id', $this->connections($entity))
            ->where(static fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $companies))
            ->find($productId);
    }

    /**
     * The contacts of the accounts these books are kept in, on the same terms.
     *
     * @return Builder<Partner>
     */
    public function counterparties(LegalEntity $entity): Builder
    {
        $companies = $this->of($entity);

        return Partner::query()->withoutCompanyScope()
            ->whereIn('odoo_connection_id', $this->connections($entity))
            ->where(static fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $companies));
    }

    /** Whom a contact stands for: the business itself, and not one of its people or addresses. */
    public function counterparty(LegalEntity $entity, int $partnerId): ?Partner
    {
        $contact = $this->counterparties($entity)->find($partnerId);

        return $contact === null || $contact->commercial_partner_odoo_id === null
            || (int) $contact->commercial_partner_odoo_id === (int) $contact->odoo_id
                ? $contact
                : $this->counterparties($entity)
                    ->where('odoo_connection_id', $contact->odoo_connection_id)
                    ->where('odoo_id', $contact->commercial_partner_odoo_id)
                    ->first() ?? $contact;
    }
}

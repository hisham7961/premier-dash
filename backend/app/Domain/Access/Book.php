<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Support\WhoseBooks;
use App\Models\Company;
use App\Models\LegalEntity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Whose books a record is kept over: an Odoo company's, or the own books of a legal entity that has
 * no Odoo company.
 *
 * One of the two and never both. A missing company is never written as the number nought here: that is
 * a company nobody holds, and a query for it finds nothing without saying so.
 */
final readonly class Book implements WhoseBooks
{
    private function __construct(public ?int $companyId, public ?int $entityId) {}

    public static function ofCompany(Company|int $company): self
    {
        return new self($company instanceof Company ? (int) $company->id : $company, null);
    }

    public static function ofEntity(LegalEntity|int $entity): self
    {
        return new self(null, $entity instanceof LegalEntity ? (int) $entity->id : $entity);
    }

    /** Those of whoever is named. A number on its own is a company's, as it always was. */
    public static function of(self|Company|LegalEntity|int $whose): self
    {
        return match (true) {
            $whose instanceof self => $whose,
            $whose instanceof LegalEntity => self::ofEntity($whose),
            default => self::ofCompany($whose),
        };
    }

    /** The books a row is of: its company's where it names one, else those of its entity. */
    public static function on(Model $row): self
    {
        $company = $row->getAttribute('company_id');

        return $company === null ? self::ofEntity((int) $row->getAttribute('legal_entity_id')) : self::ofCompany((int) $company);
    }

    public function isOwn(): bool
    {
        return $this->companyId === null;
    }

    public function is(self $other): bool
    {
        return $this->companyId === $other->companyId && $this->entityId === $other->entityId;
    }

    /**
     * What a row says that names the entity only where it names no company.
     *
     * @return array{company_id: ?int, legal_entity_id: ?int}
     */
    public function columns(): array
    {
        return ['company_id' => $this->companyId, 'legal_entity_id' => $this->entityId];
    }

    /**
     * The one name they have, for a payload or a digest. Of a company it is what those always said, so
     * nothing that was signed before says something else now.
     *
     * @return array{company_id: int}|array{legal_entity_id: int}
     */
    public function named(): array
    {
        return $this->companyId !== null ? ['company_id' => $this->companyId] : ['legal_entity_id' => (int) $this->entityId];
    }

    /**
     * Only the rows of these books.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function narrow(Builder $query): Builder
    {
        return $this->companyId !== null
            ? $query->where($query->qualifyColumn('company_id'), '=', $this->companyId)
            : $query->whereNull($query->qualifyColumn('company_id'))->where($query->qualifyColumn('legal_entity_id'), '=', $this->entityId);
    }

    /** @return list<int> the company they are of, or none: never a company of no number */
    public function companyIds(): array
    {
        return $this->companyId === null ? [] : [$this->companyId];
    }

    /** @return list<int> the entity they are of, where they are its own */
    public function entityIds(): array
    {
        return $this->entityId === null ? [] : [$this->entityId];
    }

    /** Whether the reader of this request holds them. */
    public function isHeld(): bool
    {
        return $this->companyId !== null
            ? app(CompanyContext::class)->isGranted($this->companyId)
            : app(LegalEntityContext::class)->isGranted((int) $this->entityId);
    }

    /** One word for them, for a key that must not mix up a company and an entity of the same number. */
    public function key(): string
    {
        return $this->companyId !== null ? 'company-'.$this->companyId : 'entity-'.$this->entityId;
    }
}

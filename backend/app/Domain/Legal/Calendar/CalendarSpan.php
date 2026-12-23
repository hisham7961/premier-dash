<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

use App\Domain\Legal\EntityBooks;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which days are being asked about, and whose.
 *
 * Without an entity the reader's own scope decides, as it does for every legal table. A scheduled
 * pass runs as nobody and names its entity, so what it lifts the scope around is still one entity.
 */
final readonly class CalendarSpan
{
    /** @param  list<int>|null  $companyIds  the companies whose books are this entity's */
    private function __construct(
        public string $from,
        public string $to,
        public ?int $entityId = null,
        public ?array $companyIds = null,
        public bool $withSettled = false,
        public bool $withPrivileged = false,
    ) {}

    public static function forTheReader(CarbonImmutable $from, CarbonImmutable $to, bool $withSettled = false): self
    {
        return new self($from->toDateString(), $to->toDateString(), withSettled: $withSettled);
    }

    public static function forEntity(LegalEntity $entity, CarbonImmutable $from, CarbonImmutable $to, bool $withSettled = false): self
    {
        return new self(
            $from->toDateString(),
            $to->toDateString(),
            (int) $entity->id,
            EntityBooks::verifiedCompanies($entity),
            $withSettled,
        );
    }

    /**
     * The same days with the papers marked privileged among them, for a pass that tells people of a day and
     * asks each of them what the entry says it needs.
     */
    public function withPrivileged(): self
    {
        return new self($this->from, $this->to, $this->entityId, $this->companyIds, $this->withSettled, true);
    }

    /** @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query */
    public function ofTheEntity(Builder $query): Builder
    {
        return $this->entityId === null ? $query : $query->where($query->qualifyColumn('legal_entity_id'), $this->entityId);
    }

    /** @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query */
    public function ofItsCompanies(Builder $query): Builder
    {
        return $this->companyIds === null ? $query : $query->whereIn($query->qualifyColumn('company_id'), $this->companyIds);
    }

    /**
     * The same of records kept over one set of books, where those may be the entity's own.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public function ofItsBooks(Builder $query): Builder
    {
        return $query->where(fn (Builder $either): Builder => $either
            ->where(fn (Builder $theirs): Builder => $this->ofItsCompanies($theirs->whereNotNull($query->qualifyColumn('company_id'))))
            ->orWhere(fn (Builder $own): Builder => $this->ofTheEntity($own->whereNull($query->qualifyColumn('company_id')))));
    }

    /** @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query */
    public function on(Builder $query, string $column): Builder
    {
        return $query
            ->whereDate($query->qualifyColumn($column), '>=', $this->from)
            ->whereDate($query->qualifyColumn($column), '<=', $this->to);
    }

    public function holds(?string $date): bool
    {
        return $date !== null && $date >= $this->from && $date <= $this->to;
    }
}

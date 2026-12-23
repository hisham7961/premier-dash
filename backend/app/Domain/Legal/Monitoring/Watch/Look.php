<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Book;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** One look at one entity: whose books may be read for it, today where it is, and which days. */
final readonly class Look
{
    /** @param  list<int>  $companyIds  verified, active and followed at the moment of looking */
    public function __construct(
        public LegalEntity $entity,
        public array $companyIds,
        public string $today,
        public string $from,
        public string $to,
        public ?CarbonImmutable $lastLookedAt = null,
    ) {}

    public function entityId(): int
    {
        return (int) $this->entity->id;
    }

    /**
     * The books that are closed for it: of each company that may be read, or its own where it is formed
     * and nobody has confirmed a company on Odoo as its.
     *
     * @return list<Book>
     */
    public function books(): array
    {
        return $this->companyIds === [] && ! $this->entity->isPlanned() && EntityBooks::verifiedCompanies($this->entity) === []
            ? [Book::ofEntity($this->entity)]
            : array_map(Book::ofCompany(...), $this->companyIds);
    }

    /** Whether what it reads of the books is what somebody brought in or typed. */
    public function readsOwnEntries(): bool
    {
        return OwnBooks::areRead($this->entity);
    }

    /**
     * Why no order, invoice, bank line or party of this entity can be looked at, or null where it has a
     * company on Odoo. One that was left out is named with its own reason.
     */
    public function whyNoDocuments(): ?string
    {
        return match (true) {
            ($this->books()[0] ?? null)?->isOwn() !== true => null,
            $this->readsOwnEntries() => Watcher::NO_DOCUMENTS,
            default => Watcher::NO_BOOKS,
        };
    }
}

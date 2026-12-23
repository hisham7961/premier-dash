<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Models\LegalEntity;
use App\Models\LegalTaxBookEntry;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which taxes the books already carry as something to be paid.
 *
 * It says that two records are of one thing. What the books owe is read from the books and what the
 * return says from the return. The one amount kept with it is the part of an entry that is this tax,
 * where the entry carries another one too. {@see TaxEntryTies} is where one is named.
 */
final readonly class TaxBookEntries
{
    public function __construct(private ReadableBooks $books) {}

    /** @return Collection<int, LegalTaxBookEntry> */
    public function of(LegalEntity $entity, int $companyId, string $from, string $to): Collection
    {
        return $this->books->opened([$companyId], static fn (): Collection => LegalTaxBookEntry::query()
            ->with('recorder')
            ->where('legal_entity_id', $entity->id)->where('company_id', $companyId)
            ->whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)
            ->standing()
            ->orderBy('id')
            ->get());
    }
}

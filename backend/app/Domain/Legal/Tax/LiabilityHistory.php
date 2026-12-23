<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Book;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Models\LegalEntity;
use App\Models\LegalTaxLiabilityEvent;
use Illuminate\Database\Eloquent\Collection;

/**
 * What is on record about how the liabilities of one set of books changed, read only.
 *
 * Those that were refused and those taken back are among them. Whoever adds up asks for the ones that
 * stand, and whoever looks at the history is shown all of it.
 */
final readonly class LiabilityHistory
{
    public function __construct(private ReadableBooks $books) {}

    /** @return Collection<int, LegalTaxLiabilityEvent> */
    public function of(LegalEntity $entity, Book|int $book, string $from, string $to): Collection
    {
        $book = Book::of($book);

        return $this->books->opened($book->companyIds(), static fn (): Collection => $book->narrow(LegalTaxLiabilityEvent::query())
            ->with([
                'jurisdiction', 'authority', 'recorder', 'withdrawer', 'document', 'correspondence',
                'approval.requester', 'approval.decider', 'takeBackRequest.requester', 'takeBackRequest.decider',
            ])
            ->where('legal_entity_id', $entity->id)
            ->whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)
            ->orderBy('happened_on')->orderBy('id')
            ->get());
    }
}

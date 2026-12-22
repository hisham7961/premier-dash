<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Analytics\Support\DateRange;

/**
 * What one audit run is allowed to look at.
 *
 * Narrow on purpose. A check receives company identifiers and two dates and nothing else: no
 * user, no permission claim, no free-text filter. Everything a check is permitted to read is
 * therefore decided before any check runs, by the caller that resolved the reader's company
 * scope, and a check cannot widen it from inside.
 *
 * `evidenceLimit` caps how many individual records a finding may name. An audit over five
 * years of a real ledger can match thousands of rows; a reader needs the count and a handful
 * of document references to go and look, not the list. The count is always exact — it is the
 * examples that are capped, and a finding says so.
 */
final class AuditScope
{
    /**
     * @param  list<int>  $companyIds  whose books are examined
     * @param  bool  $booksAlone  only what the books need to agree with themselves: whether some
     *                            reader could have them converted is not a question about them
     * @param  list<int>  $besideIds  companies whose records may be read as the other side of a
     *                                transaction and are not themselves examined. A scheduled run
     *                                looks at one company at a time and would otherwise never see
     *                                both sides; what it finds names the other company, and is shown
     *                                only to somebody who may open both
     */
    public function __construct(
        public readonly array $companyIds,
        public readonly DateRange $range,
        public readonly int $evidenceLimit = 5,
        public readonly bool $booksAlone = false,
        public readonly array $besideIds = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->companyIds === [];
    }

    /**
     * The same period over the companies both this scope and the caller allow. Only ever narrower.
     *
     * @param  list<int>  $companyIds
     */
    public function within(array $companyIds): self
    {
        return new self(
            array_values(array_intersect($this->companyIds, $companyIds)),
            $this->range,
            $this->evidenceLimit,
            $this->booksAlone,
            $this->besideIds,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Models\ConsolidationMatch;
use Brick\Math\BigDecimal;

/** What the companies of one report have with each other, by their documents and by their ledgers. */
final readonly class Dealings
{
    /**
     * @param  list<array{match: ConsolidationMatch, sold: array<string, mixed>, bought: array<string, mixed>}>  $standing  verified, and as they were then
     * @param  list<Held>  $held
     * @param  array<int, array<int, string>>  $with  company => the number of a contact => whom it stands for
     * @param  array<int, array{verified: int, waiting: int, changed: int, left_in: int, may_be: int}>  $companies  documents of each
     */
    public function __construct(public array $standing, private array $held, private array $with, public array $companies = []) {}

    /** @param  array<int, array{verified: int, waiting: int, changed: int, left_in: int, may_be: int}>  $companies */
    public function counting(array $companies): self
    {
        return new self($this->standing, $this->held, $this->with, $companies);
    }

    /** @return list<Held> what is with a company of the group, or with a contact that may be one */
    public function inside(): array
    {
        return array_values(array_filter($this->held, static fn (Held $one): bool => $one->isInside()));
    }

    /**
     * Whom a document is with, by the contact it is made out to or the business that contact belongs to.
     *
     * @param  array<string, mixed>  $document
     */
    public function with(array $document): string
    {
        $with = $this->with[$document['company']] ?? [];

        return $with[$document['contact'] ?? 0] ?? $with[$document['business'] ?? 0] ?? '';
    }

    /** What the accounts of customers or of suppliers of one company still show with somebody on the last day, debit less credit. */
    public function owed(int $company, string $with, string $type): BigDecimal
    {
        $sum = BigDecimal::zero();

        foreach ($this->held as $one) {
            if ($one->isOwed && $one->company === $company && $one->with === $with && $one->account->type === $type) {
                $sum = $sum->plus($one->account->closing);
            }
        }

        return $sum;
    }
}

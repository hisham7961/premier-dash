<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Models\ConsolidationMatch;
use Brick\Math\BigDecimal;

/** What the companies of one report have with each other, by their documents and by their ledgers. */
final readonly class Dealings
{
    /**
     * @param  list<array{match: ConsolidationMatch, sold: array<string, mixed>, bought: array<string, mixed>, on_a_word: bool}>  $standing  verified, and as they were then. `on_a_word` where a contact is not known for certain and whoever verified it answers for that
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
     * What was taken out on the word of whoever verified it, for each two companies and each currency
     * the seller asked for.
     *
     * @param  array<int, true>  $takenOut  the pairs something of this report was taken out for
     * @return list<array{company: int, other: int, amount: string, currency: string}>
     */
    public function onAWord(array $takenOut): array
    {
        $found = [];

        foreach ($this->standing as ['match' => $match, 'sold' => $sold, 'bought' => $bought, 'on_a_word' => $isOnAWord]) {
            if ($isOnAWord && isset($takenOut[(int) $match->id])) {
                $key = $sold['company'].':'.$bought['company'].':'.$sold['currency'];
                $found[$key] ??= ['company' => $sold['company'], 'other' => $bought['company'], 'amount' => BigDecimal::zero(), 'currency' => $sold['currency']];
                $found[$key]['amount'] = $found[$key]['amount']->plus(BigDecimal::of($sold['untaxed'])->abs());
            }
        }

        return array_values(array_map(static fn (array $one): array => ['amount' => (string) $one['amount']] + $one, $found));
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

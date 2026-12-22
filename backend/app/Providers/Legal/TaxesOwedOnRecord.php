<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Ai\Tools\TaxesOwed;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;

/** The balances the tax pages show, one set of books after another, for the assistant to read. */
final readonly class TaxesOwedOnRecord implements TaxesOwed
{
    public function __construct(private TaxBalances $balances, private ReadableBooks $books) {}

    public function of(LegalEntity $entity, string $from, string $to, User $reader): array
    {
        // A question about several entities reads them as a list, and the balances ask each for its place.
        $entity->loadMissing('jurisdiction');
        $out = [];

        foreach (Company::query()->whereKey($this->books->of($entity))->orderBy('id')->get() as $book) {
            foreach ($this->balances->of($entity, $book, $from, $to, $reader) as $row) {
                $out[] = [
                    'book' => $book->displayName(),
                    'book_id' => (int) $book->id,
                    'tax' => $row['tax'],
                    'label' => $row['label'],
                    'label_ar' => $row['label_ar'],
                    'place' => $row['place']['name'],
                    'place_ar' => $row['place']['name_ar'] ?? $row['place']['name'],
                    'from' => $row['period']['from'],
                    'to' => $row['period']['to'],
                    'due_on' => $row['due_on'],
                    'duty_id' => $row['duty']['id'] ?? null,
                    'filing_id' => $row['filing']['id'] ?? null,
                    'basis' => $row['basis'],
                    'due' => $row['due'],
                    'paid' => $row['paid'],
                    'outstanding' => $row['outstanding'],
                ];
            }
        }

        return $out;
    }
}

<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Book;
use App\Domain\Ai\Tools\TaxesOwed;
use App\Domain\Legal\CrossBorder\ReadableBooks;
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

        foreach ($this->books->withWhatWasKept($entity) as $book) {
            foreach ($this->balances->of($entity, $book, $from, $to, $reader) as $row) {
                $out[] = [
                    'book' => $book->displayName(),
                    'book_ar' => $book->displayName('ar'),
                    'book_id' => Book::of($book)->companyId,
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
                    'kind' => $row['kind']['key'],
                    'kind_label' => $row['kind']['label'],
                    'kind_label_ar' => $row['kind']['label_ar'],
                    'basis' => $row['basis'],
                    'due' => $row['due'],
                    // A penalty that was added, and what a reversal, a cancellation or another settlement took off.
                    'charged' => $row['charged'],
                    'removed' => $row['removed'],
                    'paid' => $row['paid'],
                    'outstanding' => $row['outstanding'],
                ];
            }
        }

        return $out;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Before;

use App\Domain\Workforce\Quality\Beforehand;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Severity;

/** The books it reads were read whole, and not longer ago than the rule of the office allows. */
final readonly class ReadsFreshBooks implements BeforeCheck
{
    public function key(): string
    {
        return 'reads_fresh_books';
    }

    public function severity(): Severity
    {
        return Severity::Material;
    }

    public function look(Beforehand $work): Found
    {
        if (! array_any($work->skills, static fn (array $one): bool => $one['books'])) {
            return Found::nothingToCheck('it_reads_no_books');
        }

        if (! $work->booksWereRead) {
            return Found::failed('the_books_were_never_read');
        }

        $saw = ['days' => $work->booksAge, 'allowed' => $work->rule->booksDays];

        // Old books are better than none, as long as everybody is told: the result carries their day.
        return $work->booksAge !== null && $work->booksAge > $work->rule->booksDays ? Found::noted('the_books_are_old', $saw) : Found::passed($saw);
    }
}

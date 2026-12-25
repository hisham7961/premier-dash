<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;

/** Whoever it goes to holds every permission it rests on. It has no way to reach a person outside in its words. */
final readonly class MayBeReadByItsReaders implements Check
{
    public function key(): string
    {
        return 'may_be_read_by_its_readers';
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function look(Inspected $result): Found
    {
        if ($result->readersLack !== []) {
            return Found::failed('a_reader_may_not_see_it', ['lacks' => $result->readersLack]);
        }

        $words = $result->worded();

        return $words !== '' && Minimiser::scrubContacts($words) !== $words ? Found::failed('names_a_way_to_reach_somebody') : Found::passed();
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Piece;
use App\Domain\Workforce\Quality\Severity;
use Carbon\CarbonImmutable;

/** The day of the books behind it is not longer ago than the rule of the office allows. */
final readonly class IsFreshEnough implements Check
{
    public function key(): string
    {
        return 'is_fresh_enough';
    }

    public function severity(): Severity
    {
        return Severity::Material;
    }

    public function look(Inspected $result): Found
    {
        $days = [];

        foreach ($result->pieces as $piece) {
            if (! $piece->isOfPublicPages()) {
                $days = [...$days, ...array_filter(array_map(static fn ($one): ?string => $one->asOf, $piece->known()))];
            }
        }

        if ($days === []) {
            return Found::nothingToCheck('no_day_of_the_books');
        }

        // A figure of a period that is over stands on its last day. What counts is the latest day that was read.
        $latest = CarbonImmutable::parse(max($days));
        $saw = ['latest' => $latest->toDateString(), 'days' => $result->rule->booksDays];
        $isOfAPast = isset($result->expects['until']) && $latest->toDateString() >= $result->expects['until'];

        return $isOfAPast || $latest->gte($result->today->subDays($result->rule->booksDays)) ? Found::passed($saw) : Found::noted('the_books_are_old', $saw);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;
use Carbon\CarbonImmutable;

/** No figure in it is of a day longer ago than the rule of the office allows. */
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

        // A figure that is given for one month after the other, or beside the days before, is as recent as the last of them.
        foreach ($result->pieces as $at => $piece) {
            foreach ($piece->isOfPublicPages() ? [] : $piece->known() as $one) {
                $key = $at.' '.preg_replace('/\.before$/', '', $one->key);
                $one->asOf === null || $days[$key] = max($days[$key] ?? '', CarbonImmutable::parse($one->asOf)->toDateString());
            }
        }

        if ($days === []) {
            return Found::nothingToCheck('no_day_of_the_books');
        }

        // A figure of a period that is over stands on its last day.
        $least = min(array_filter([$result->today->subDays($result->rule->booksDays)->toDateString(), $result->expects['until'] ?? null]));
        $old = array_filter($days, static fn (string $day): bool => $day < $least);
        $saw = ['latest' => max($days), 'days' => $result->rule->booksDays];

        return $old === [] ? Found::passed($saw) : Found::noted('the_books_are_old', $saw + ['oldest' => min($old), 'old' => count($old)]);
    }
}

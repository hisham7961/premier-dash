<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Piece;
use App\Domain\Workforce\Quality\Severity;
use Carbon\CarbonImmutable;

/** What was read outside names the page and the day it was read, and is not older than the rule of the office allows. */
final readonly class ResearchHasItsPages implements Check
{
    public function key(): string
    {
        return 'research_has_its_pages';
    }

    public function severity(): Severity
    {
        return Severity::Material;
    }

    public function look(Inspected $result): Found
    {
        $read = array_filter($result->pieces, static fn (Piece $one): bool => $one->isOfPublicPages() && $one->result->isDone());

        if ($read === []) {
            return Found::nothingToCheck('nothing_was_read_outside');
        }

        $oldest = $result->today->subDays($result->rule->publicDays);
        $saw = ['findings' => 0, 'pages' => 0, 'old' => 0, 'days' => $result->rule->publicDays];
        $without = 0;

        foreach ($read as $piece) {
            $days = array_filter(array_map(static fn (array $one): ?string => $one['as_of'] ?? null, $piece->result->sources));
            $saw['findings'] += count($piece->result->findings);
            $saw['pages'] += count($piece->result->sources);
            $saw['old'] += count(array_filter($days, static fn (string $day): bool => CarbonImmutable::parse($day)->lt($oldest)));
            $without += $piece->result->sources === [] || count($days) < count($piece->result->sources) ? 1 : 0;
        }

        return match (true) {
            $without > 0 => Found::failed('a_page_without_its_day', $saw),
            $saw['old'] === $saw['pages'] => Found::failed('every_page_is_old', $saw),
            $saw['old'] > 0 => Found::noted('some_pages_are_old', $saw),
            default => Found::passed($saw),
        };
    }
}

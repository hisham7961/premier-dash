<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Before;

use App\Domain\Workforce\Quality\Beforehand;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Severity;

/** What it is done with is there, is on, is held by the version the employee works by, and has what it needs in this office. */
final readonly class CanBeDone implements BeforeCheck
{
    public function key(): string
    {
        return 'can_be_done';
    }

    public function severity(): Severity
    {
        return Severity::Material;
    }

    public function look(Beforehand $work): Found
    {
        if ($work->skills === []) {
            return Found::nothingToCheck('no_skill_is_named');
        }

        $missing = array_filter($work->skills, static fn (array $one): bool => ! $one['known'] || ! $one['held'] || ! $one['ready']);
        $needed = array_filter($missing, static fn (array $one): bool => $one['required']);
        $saw = ['skills' => count($work->skills), 'missing' => array_values(array_column($missing, 'key'))];

        if ($needed === []) {
            return $missing === [] ? Found::passed($saw) : Found::noted('a_part_will_be_missing', $saw);
        }

        $first = reset($needed);

        return Found::failed(! $first['known'] ? 'the_skill_is_not_there' : (! $first['held'] ? 'the_version_does_not_hold_it' : 'something_it_needs_is_missing'), $saw);
    }
}

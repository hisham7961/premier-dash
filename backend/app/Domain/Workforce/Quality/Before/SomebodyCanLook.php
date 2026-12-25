<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Before;

use App\Domain\Workforce\Quality\Beforehand;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Severity;

/** Whoever has to look at the result is there, so that finished work does not lie. */
final readonly class SomebodyCanLook implements BeforeCheck
{
    public function key(): string
    {
        return 'somebody_can_look';
    }

    public function severity(): Severity
    {
        return Severity::Minor;
    }

    public function look(Beforehand $work): Found
    {
        return match (true) {
            $work->look === 'checks' => Found::nothingToCheck('nobody_has_to_look'),
            $work->whoCouldLook === 0 => Found::noted('nobody_can_look_at_it', ['look' => $work->look]),
            default => Found::passed(['look' => $work->look, 'people' => $work->whoCouldLook]),
        };
    }
}

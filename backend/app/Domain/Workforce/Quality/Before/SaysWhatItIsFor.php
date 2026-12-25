<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Before;

use App\Domain\Workforce\Quality\Beforehand;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Severity;

/** It says what is to come out and what for, and nobody changed that since it was given. */
final readonly class SaysWhatItIsFor implements BeforeCheck
{
    public function key(): string
    {
        return 'says_what_it_is_for';
    }

    public function severity(): Severity
    {
        return Severity::Material;
    }

    public function look(Beforehand $work): Found
    {
        return match (true) {
            ! $work->aimIsSaid => Found::failed('say_what_is_to_come_out'),
            ! $work->aimIsTheSame => Found::failed('the_aim_is_another_by_now'),
            default => Found::passed(),
        };
    }
}

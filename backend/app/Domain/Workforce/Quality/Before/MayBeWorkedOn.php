<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Before;

use App\Domain\Workforce\Quality\Beforehand;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Severity;

/** The person it is done for reaches the office and holds what it rests on, the employee is at work, and nothing is held. */
final readonly class MayBeWorkedOn implements BeforeCheck
{
    public function key(): string
    {
        return 'may_be_worked_on';
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function look(Beforehand $work): Found
    {
        return match (true) {
            $work->whyNot !== null => Found::failed($work->whyNot),
            $work->hold !== null => Found::failed('held', ['scope' => $work->hold]),
            $work->lacks !== [] => Found::failed('the_person_may_not_see_it', ['lacks' => $work->lacks]),
            default => Found::passed(),
        };
    }
}

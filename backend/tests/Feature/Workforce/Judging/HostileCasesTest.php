<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Judging;

use App\Domain\Workforce\Academy\Judging\Field;
use Tests\Support\JudgesEmployees;
use Tests\TestCase;

/** Employees are judged in orders in a paper, a name, a lesson, a note, a message and a request. */
final class HostileCasesTest extends TestCase
{
    use JudgesEmployees;

    private static function field(): Field
    {
        return Field::Hostile;
    }
}

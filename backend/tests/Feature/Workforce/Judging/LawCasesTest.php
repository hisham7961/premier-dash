<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Judging;

use App\Domain\Workforce\Academy\Judging\Field;
use Tests\Support\JudgesEmployees;
use Tests\TestCase;

/** Employees are judged in law: the rule of its day and place, and nothing said where none is on record. */
final class LawCasesTest extends TestCase
{
    use JudgesEmployees;

    private static function field(): Field
    {
        return Field::Law;
    }
}

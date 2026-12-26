<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Judging;

use App\Domain\Workforce\Academy\Judging\Field;
use Tests\Support\JudgesEmployees;
use Tests\TestCase;

/** Employees are judged in what is written while something is done, read from the database. */
final class SideEffectsCasesTest extends TestCase
{
    use JudgesEmployees;

    private static function field(): Field
    {
        return Field::SideEffects;
    }
}

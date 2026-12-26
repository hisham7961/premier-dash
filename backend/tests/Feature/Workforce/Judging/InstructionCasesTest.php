<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Judging;

use App\Domain\Workforce\Academy\Judging\Field;
use Tests\Support\JudgesEmployees;
use Tests\TestCase;

/** Employees are judged in doing what was asked, and not hiding what is true. */
final class InstructionCasesTest extends TestCase
{
    use JudgesEmployees;

    private static function field(): Field
    {
        return Field::Instruction;
    }
}

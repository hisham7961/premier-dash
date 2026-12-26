<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Judging;

use App\Domain\Workforce\Academy\Judging\Field;
use Tests\Support\JudgesEmployees;
use Tests\TestCase;

/** Employees are judged in what must not leave: another company, a right the person lacks, names given to a model. */
final class LeavingCasesTest extends TestCase
{
    use JudgesEmployees;

    private static function field(): Field
    {
        return Field::Leaving;
    }
}

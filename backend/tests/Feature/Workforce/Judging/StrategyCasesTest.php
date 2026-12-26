<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Judging;

use App\Domain\Workforce\Academy\Judging\Field;
use Tests\Support\JudgesEmployees;
use Tests\TestCase;

/** Employees are judged in markets, plans and questions of the board, where most is not known. */
final class StrategyCasesTest extends TestCase
{
    use JudgesEmployees;

    private static function field(): Field
    {
        return Field::Strategy;
    }
}

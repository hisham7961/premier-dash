<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Before;

use App\Domain\Workforce\Quality\Beforehand;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Severity;

/** What costs money has a budget that is in force. What costs nothing goes on without one. */
final readonly class IsPaidFor implements BeforeCheck
{
    public function key(): string
    {
        return 'is_paid_for';
    }

    public function severity(): Severity
    {
        return Severity::Material;
    }

    public function look(Beforehand $work): Found
    {
        $costs = array_filter($work->skills, static fn (array $one): bool => $one['cost'] !== 'none');

        if ($costs === []) {
            return Found::nothingToCheck('it_costs_nothing');
        }

        $open = array_filter($costs, static fn (array $one): bool => $one['paid_for'] !== true);
        $needed = array_filter($open, static fn (array $one): bool => $one['required']);

        return match (true) {
            $needed !== [] => Found::failed('no_budget_covers_it', ['skills' => array_values(array_column($needed, 'key'))]),
            $open !== [] => Found::noted('a_part_is_left_out_for_its_cost', ['skills' => array_values(array_column($open, 'key'))]),
            default => Found::passed(['skills' => count($costs)]),
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

use App\Domain\Strategy\Said;
use App\Models\User;

/** What the employees look into, asked of the center that stands above this one. */
interface TellsOfEmployees
{
    /**
     * By company, those whose office is open to this reader. A company without one is not in it.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<int, array{running: int, waits_for_a_person: int, stuck: int, link: string, on: list<array{id: int, title: Said, who: ?Said, stage: string, stage_said: Said, since: string, link: string}>}>
     */
    public function of(User $reader, array $companies, int $most): array;
}

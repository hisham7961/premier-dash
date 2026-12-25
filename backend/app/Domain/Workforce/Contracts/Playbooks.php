<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Work\Playbook;

/** The ways of working that are written down, the same for every office. Answered by `chief`; until then there are none. */
interface Playbooks
{
    /** @return array<string, Playbook> by key */
    public function all(): array;

    public function get(string $key): ?Playbook;
}

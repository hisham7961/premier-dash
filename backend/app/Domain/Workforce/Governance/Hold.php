<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use DateTimeImmutable;

/** Something that was stopped or paused: what, why, since when and by whom. */
final readonly class Hold
{
    /** @param  string  $scope  `run`, `employee`, `department`, `schedule`, `office`, `source`, `provider`, `budget`, `everything` */
    public function __construct(public int $id, public string $scope, public string $why, public DateTimeImmutable $since, public ?int $by = null) {}
}

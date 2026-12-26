<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/** Another rule for how long the facts of a dataset have to stay, as one of the law. The longest holds. Tag `fabric.keeps`. */
interface SaysHowLongToKeep
{
    /** @return string a code for whose rule it is */
    public function whose(): string;

    /** @return ?int days, or null where it says nothing about this dataset */
    public function days(int $company, string $dataset): ?int;
}

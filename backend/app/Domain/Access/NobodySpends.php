<?php

declare(strict_types=1);

namespace App\Domain\Access;

final readonly class NobodySpends implements SpendsForAnEmployee
{
    public function whyNot(?string $provider): string
    {
        return WhoPays::NO_BUDGET_OF_THE_OFFICE;
    }
}

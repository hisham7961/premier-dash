<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Said;

/** How often a forecast of a figure or a model came true. The center of strategy asks, and whoever keeps the forecasts answers. */
interface CountsWhatCame
{
    /** @return array{inside: list<int>, outside: list<int>} those of which it is known what came, by whether that lay in the range that was told */
    public function of(int $company, string $kind): array;

    /** What is forecast, as a person calls it. */
    public function called(string $kind): Said;
}

<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Coming;

use App\Domain\Intelligence\Forecast\AheadTold;

/** The finished periods of one figure and what may come after them. */
final readonly class Coming
{
    /**
     * @param  array<string, string>  $history  by the first day of the period
     * @param  ?array{en: string, ar: string}  $unknown  why there is no history at all
     */
    public function __construct(public ForecastFigure $figure, public ?string $currency, public array $history, public AheadTold $told, public ?array $unknown = null) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

/** An area whose pages show figures that the engine does not answer alone. Tagged with `TAG`, it brings them into the dictionary. */
interface TellsItsFigures
{
    public const TAG = 'enterprise.figures';

    /** @return list<Figure> */
    public function figures(): array;
}

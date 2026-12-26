<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * An account whose provider tells several kinds of balance side by side in one row: each becomes a row of its own. The
 * places are the provider's, by our word for the kind.
 */
final class Holdings implements ShapesARow
{
    /** @param  array<string, string>  $kinds */
    public function __construct(private readonly array $kinds) {}

    public function shape(string $dataset, array $told): array
    {
        if ($dataset !== 'balances') {
            return [$told];
        }

        $rows = [];

        foreach ($this->kinds as $kind => $place) {
            // What is not told is no nought.
            if (($told[$place] ?? null) !== null) {
                $rows[] = [...$told, '@kind' => $kind, '@amount' => $told[$place]];
            }
        }

        return $rows === [] ? [$told] : $rows;
    }
}

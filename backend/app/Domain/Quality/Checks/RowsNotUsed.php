<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

/** Rows that came and could not be used. */
final class RowsNotUsed extends ConnectedSources
{
    protected function about(): string
    {
        return 'refused';
    }

    protected function owner(): string
    {
        return 'connect';
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** Azure tells costs as a table: the names of the columns once, then rows of values in that order. */
final class Azure implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $names = array_column((array) ($told['columns'] ?? []), 'name');
        $rows = [];

        foreach ((array) ($told['rows'] ?? []) as $values) {
            // A row that is no row of this table goes on without a name, and is laid aside aloud.
            $row = is_array($values) && count($values) === count($names) ? array_combine($names, $values) : ['ServiceName' => 'No row of this table'];
            // Marketplace and some purchases stand there without a service.
            $row['service'] = ($row['ServiceName'] ?? '') === '' ? 'Unassigned' : $row['ServiceName'];
            $row['category'] = ByName::of($row['service']);
            $rows[] = $row;
        }

        return $rows;
    }
}

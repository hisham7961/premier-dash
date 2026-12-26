<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** A claim at Tamara ends as `closed` whoever was right. Who that was stands in a second word, and only once it is closed does it count. */
final class Tamara implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $state = $told['claim_status'] ?? null;
        $end = $told['sub_status'] ?? '';

        return [[...$told, '@state' => $state === 'closed' && is_string($end) && $end !== '' ? $end : $state]];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** Apple tells a campaign with a list of its days. Each day becomes a row, and the campaign stands beside it. */
final class AppleAds implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        // Without its days it is no answer to what was asked. It goes on as it is, and the reader refuses it aloud.
        if (! is_array($told['granularMetrics'] ?? null)) {
            return [$told];
        }

        return array_map(
            static fn (mixed $day): array => (array) $day + ['@campaign' => $told['metadata']['id'] ?? null],
            array_values($told['granularMetrics']),
        );
    }
}

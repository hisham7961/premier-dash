<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** What Snapchat tells of a campaign, a squad, an advertisement or a creative. Each comes wrapped in its own name. */
final class SnapchatAds implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        if ($dataset === 'creatives') {
            return [$told + ['@path' => Landing::path($told['creative']['web_view_properties']['url'] ?? null)]];
        }

        $one = (array) ($told['campaign'] ?? $told['adsquad'] ?? $told['ad'] ?? []);

        // Switched on says nothing yet about whether it runs: that stands in a list of reasons, the first of them first.
        return [$told + ['@said' => ($one['status'] ?? null) === 'ACTIVE' ? $one['delivery_status'][0] ?? 'ACTIVE' : $one['status'] ?? null]];
    }
}

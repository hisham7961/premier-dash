<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** What Google Ads tells of a campaign and of an advertisement, where one place alone would say something else. */
final class GoogleAds implements ShapesARow
{
    /** A text or a list of them, by the kind of advertisement. */
    private const HEADLINES = ['responsiveSearchAd', 'responsiveDisplayAd', 'demandGenMultiAssetAd', 'demandGenVideoResponsiveAd', 'videoResponsiveAd'];

    public function shape(string $dataset, array $told): array
    {
        return [$told + match ($dataset) {
            'campaigns' => self::budget((array) ($told['campaignBudget'] ?? [])),
            'creatives' => self::words((array) ($told['adGroupAd']['ad'] ?? [])),
            default => [],
        }];
    }

    /**
     * A budget that several campaigns share is that of none of them: told with each, it would be added as often.
     *
     * @param  array<string, mixed>  $budget
     * @return array<string, mixed>
     */
    private static function budget(array $budget): array
    {
        $isItsOwn = ($budget['explicitlyShared'] ?? false) !== true;

        return [
            '@budget_day' => $isItsOwn && ($budget['period'] ?? null) === 'DAILY' ? $budget['amountMicros'] ?? null : null,
            '@budget_all' => $isItsOwn && ($budget['period'] ?? null) === 'CUSTOM_PERIOD' ? $budget['totalAmountMicros'] ?? null : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $ad
     * @return array<string, mixed>
     */
    private static function words(array $ad): array
    {
        $headline = null;

        foreach (self::HEADLINES as $kind) {
            $headline ??= $ad[$kind]['headlines'][0]['text'] ?? null;
        }

        return ['@headline' => $headline, '@path' => Landing::path($ad['finalUrls'][0] ?? null)];
    }
}

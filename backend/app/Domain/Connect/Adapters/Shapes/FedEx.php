<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * FedEx tells a number together with everything that was ever sent under it. Where it was given out twice, nobody but the
 * sender can say which of the two is his, so neither is taken; and what FedEx has no knowledge of stands in a good
 * answer as an error beside that number.
 */
final class FedEx implements ShapesARow
{
    private const MEANS = ['fetched' => ['PU', 'DO', 'IP', 'PX'], 'tried' => ['DE'], 'handed' => ['DL'], 'turned' => ['RS'], 'over' => ['CA']];

    public function shape(string $dataset, array $told): array
    {
        $results = $told['trackResults'] ?? null;

        if (! is_array($results)) {
            return [$told];
        }

        if (count($results) !== 1 || ! is_array($results[0] ?? null) || isset($results[0]['error'])) {
            return [];
        }

        $one = $results[0];
        $times = [];

        foreach ((array) ($one['dateAndTimes'] ?? []) as $time) {
            is_array($time) && is_string($time['type'] ?? null) && $times[$time['type']] ??= $time['dateTime'] ?? null;
        }

        $events = array_map(static fn (mixed $event): array => [
            'at' => Parcels::moment($event['date'] ?? null, $event['scanLocation']['countryCode'] ?? null), 'word' => $event['eventType'] ?? null,
            'country' => $event['scanLocation']['countryCode'] ?? null, 'city' => $event['scanLocation']['city'] ?? null,
        ], array_values(array_filter((array) ($one['scanEvents'] ?? []), is_array(...))));
        $status = (array) ($one['latestStatusDetail'] ?? []);
        $from = $one['originLocation']['locationContactAndAddress']['address'] ?? $one['shipperInformation']['address'] ?? [];
        $to = $one['recipientInformation']['address'] ?? $one['lastUpdatedDestinationAddress'] ?? [];
        $its = Parcels::of($events, self::MEANS, is_string($status['code'] ?? null) ? $status['code'] : null);
        $grams = null;

        foreach ((array) ($one['packageDetails']['weightAndDimensions']['weight'] ?? []) as $weight) {
            $grams ??= is_array($weight) ? Parcels::grams($weight['value'] ?? null, $weight['unit'] ?? null) : null;
        }

        return [[...$told, ...$its,
            '@service' => $one['serviceDetail']['type'] ?? null, '@picked' => $its['@picked'] ?? Parcels::moment($times['ACTUAL_PICKUP'] ?? null),
            '@promised' => is_string($by = $times['COMMITMENT'] ?? $times['ESTIMATED_DELIVERY'] ?? null) ? substr($by, 0, 10) : null,
            '@tries' => is_numeric($tries = $one['deliveryDetails']['deliveryAttempts'] ?? null) && (int) $tries > 0 ? (int) $tries : $its['@tries'],
            '@failure' => $status['ancillaryDetails'][0]['reasonDescription'] ?? null, '@grams' => $grams, '@from' => $from, '@to' => $to,
        ]];
    }
}

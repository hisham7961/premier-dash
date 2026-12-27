<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\LaidAside;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\ShapesARow;

/**
 * FedEx tells a number together with everything that was ever sent under it. Where it was given out twice, nobody but the
 * sender can say which of the two is his, so neither is taken; and what is wrong with one number stands in a good answer
 * as an error beside it. Only two of these say that FedEx does not know the number. The others that begin with TRACKING
 * are about the question for it, and everything else is a fault of FedEx.
 */
final class FedEx implements ShapesARow
{
    private const MEANS = ['fetched' => ['PU', 'DO', 'IP', 'PX'], 'tried' => ['DE'], 'handed' => ['DL'], 'turned' => ['RS'], 'over' => ['CA']];

    private const NOT_THERE = ['TRACKING.TRACKINGNUMBER.NOTFOUND', 'TRACKING.DATA.NOTFOUND'];

    public function shape(string $dataset, array $told): array
    {
        $results = $told['trackResults'] ?? null;

        if (! is_array($results)) {
            return [$told];
        }

        $number = is_string($told['trackingNumber'] ?? null) ? $told['trackingNumber'] : null;
        $one = $results[0] ?? null;

        if (isset($one['error'])) {
            $code = $one['error']['code'] ?? null;

            return in_array($code, self::NOT_THERE, true) ? [] : throw new LaidAside(match (true) {
                $code === 'TRACKING.DATA.NOTUNIQUE' => 'number_twice', is_string($code) && str_starts_with($code, 'TRACKING.') => 'not_answered', default => Refused::THEIR_FAULT,
            }, $number);
        }

        if (count($results) > 1) {
            throw new LaidAside('number_twice', $number);
        }

        if (! is_array($one)) {
            return $results === [] ? [] : throw new LaidAside('not_a_row', $number);
        }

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

        // Its own count is not described. A parcel handed over at once is told with none, so one try beside a single handing over leaves open whether there was one before.
        $attempts = $one['deliveryDetails']['deliveryAttempts'] ?? null;
        $attempts = is_scalar($attempts) && preg_match('/^\d{1,3}$/D', (string) $attempts) === 1 ? (int) $attempts : 0;
        $tries = $attempts === 1 && $its['@tries'] === 1 && $its['@delivered'] !== null ? null : max($attempts, (int) $its['@tries']);

        return [[...$told, ...$its,
            '@service' => $one['serviceDetail']['type'] ?? null, '@picked' => $its['@picked'] ?? Parcels::moment($times['ACTUAL_PICKUP'] ?? null),
            '@promised' => is_string($by = $times['COMMITMENT'] ?? $times['ESTIMATED_DELIVERY'] ?? null) ? substr($by, 0, 10) : null,
            '@tries' => $tries === 0 ? null : $tries,
            '@failure' => $status['ancillaryDetails'][0]['reasonDescription'] ?? null, '@grams' => $grams, '@from' => $from, '@to' => $to,
        ]];
    }
}

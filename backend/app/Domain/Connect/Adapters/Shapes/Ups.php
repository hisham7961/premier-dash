<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * UPS tells the packages of a shipment with everything that happened to each, by the clock of the place and by that of
 * Greenwich. Of its codes only the two are read that stand in the open: every other one is unknown.
 */
final class Ups implements ShapesARow
{
    private const MEANS = ['handed' => ['FS']];

    /** The two codes that stand in the open: out for delivery and delivered. */
    private const KNOWN = ['OT', 'FS'];

    public function shape(string $dataset, array $told): array
    {
        // Its neighbours in the shipment have numbers of their own and are asked about by themselves.
        if (isset($told['@number']) && ($told['trackingNumber'] ?? null) !== $told['@number']) {
            return [];
        }

        $places = [];

        foreach ((array) ($told['packageAddress'] ?? []) as $one) {
            is_array($one) && is_string($one['type'] ?? null) && $places[$one['type']] ??= (array) ($one['address'] ?? []);
        }

        [$from, $to] = [$places['ORIGIN'] ?? [], $places['DESTINATION'] ?? []];
        $events = [];

        foreach ((array) ($told['activity'] ?? []) as $one) {
            $place = (array) ($one['location']['address'] ?? []);
            $word = $one['status']['code'] ?? null;
            $isWhereItCameFrom = $word === 'FS' && isset($place['countryCode'], $from['countryCode'], $to['countryCode']) && $place['countryCode'] === $from['countryCode'] && $place['countryCode'] !== $to['countryCode'];
            $events[] = ['at' => self::moment($one), 'word' => $isWhereItCameFrom ? 'FS:where-it-came-from' : $word, 'country' => $place['countryCode'] ?? null, 'city' => $place['city'] ?? null];
        }

        // Where it stands now UPS also says by itself. In which of its lists that code belongs is not said, so only one of the two is believed.
        $now = $told['currentStatus']['code'] ?? null;
        $now = in_array($now, self::KNOWN, true) ? array_find(array_column($events, 'word'), static fn (mixed $word): bool => is_string($word) && str_starts_with($word, $now)) ?? $now : null;
        $its = Parcels::of($events, self::MEANS, $now);
        $days = $cash = [];

        foreach ((array) ($told['deliveryDate'] ?? []) as $one) {
            is_array($one) && preg_match('/^(\d{4})(\d{2})(\d{2})$/D', (string) ($one['date'] ?? ''), $met) === 1 && $days[$one['type'] ?? ''] ??= "{$met[1]}-{$met[2]}-{$met[3]}";
        }

        foreach ((array) ($told['paymentInformation'] ?? []) as $one) {
            // ICOD is duty and tax at the border, and no price the customer pays for the goods.
            is_array($one) && ($one['type'] ?? null) === 'COD' && $cash[] = $one;
        }

        return [[...$told, ...$its, '@from' => $from, '@to' => $to, '@promised' => $days['RDD'] ?? $days['SDD'] ?? null, '@cash' => count($cash) === 1 ? $cash[0] : [],
            '@grams' => Parcels::grams($told['weight']['weight'] ?? null, $told['weight']['unitOfMeasurement'] ?? null),
            '@tries' => null, '@first_try' => null]];
    }

    private static function moment(mixed $one): ?string
    {
        if (! is_array($one)) {
            return null;
        }

        $isWorld = isset($one['gmtDate'], $one['gmtTime']);
        $day = (string) ($isWorld ? $one['gmtDate'] : $one['date'] ?? '');
        // A nought before the hour is left out.
        $time = str_pad((string) preg_replace('/\D/', '', (string) ($isWorld ? $one['gmtTime'] : $one['time'] ?? '')), 6, '0', STR_PAD_LEFT);

        if (preg_match('/^\d{8}$/D', $day) !== 1 || preg_match('/^([01]\d|2[0-3])([0-5]\d)([0-5]\d)$/D', $time) !== 1 || (! $isWorld && ! isset($one['time']))) {
            return null;
        }

        $offset = $isWorld ? 'Z' : (is_string($one['gmtOffset'] ?? null) ? $one['gmtOffset'] : '');

        return Parcels::moment(implode('-', [substr($day, 0, 4), substr($day, 4, 2), substr($day, 6, 2)]).'T'.implode(':', str_split($time, 2)).$offset, $one['location']['address']['countryCode'] ?? null);
    }
}

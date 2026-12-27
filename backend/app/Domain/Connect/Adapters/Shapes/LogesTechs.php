<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * LogesTechs answers about one package with the list of its states and with nothing else: no weight, no place and no
 * amount. What its accountants do with the cash comes after the door and says nothing of where the package is.
 */
final class LogesTechs implements ShapesARow
{
    private const MEANS = [
        'fetched' => ['SCANNED_BY_DRIVER_AND_IN_CAR'], 'tried' => ['FAILED'], 'handed' => ['DELIVERED_TO_RECIPIENT', 'DELIVERED', 'DELIVERED_AND_COMPLETED'],
        'receiver' => ['DELIVERED_TO_RECIPIENT'], 'settled' => ['COMPLETED', 'RESOLVED_FAILURE', 'DELIVERED_AND_COMPLETED'],
        'turned' => ['RETURNED_BY_RECIPIENT', 'RETURNED_TO_SENDER', 'DELIVERED_TO_SENDER'], 'over' => ['RETURNED_TO_SENDER', 'DELIVERED_TO_SENDER', 'CANCELLED', 'DELETED', 'LOST'],
    ];

    private const OF_THE_CASH = ['COD_RECEIVED_BY_ACCOUNTANT', 'COD_SORTED_BY_ACCOUNTANT', 'COD_OUT_OF_ACCOUNTANT_CUSTODY', 'INVOICED'];

    public function shape(string $dataset, array $told): array
    {
        $events = [];

        foreach ((array) ($told['@rows'] ?? []) as $one) {
            if (is_array($one) && ! in_array($one['packageTrackingStatus'] ?? null, self::OF_THE_CASH, true)) {
                $events[] = ['at' => Parcels::moment($one['createdDate'] ?? null), 'word' => $one['packageTrackingStatus'] ?? null, 'country' => null, 'city' => null, 'why' => $one['failedStatus'] ?? null];
            }
        }

        $its = Parcels::of($events, self::MEANS);

        return [['@number' => $told['@number'] ?? null, '@carrier' => $told['@carrier'] ?? null, ...$its, '@failure' => str_ends_with((string) $its['@now'], 'FAILED') ? array_last($its['@events'])['why'] ?? null : null]];
    }
}

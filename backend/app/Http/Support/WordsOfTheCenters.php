<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\User;

/**
 * What an older page offers to choose from out of a list of the whole platform: kinds of requests, of decisions, of
 * alerts, of parts of a dashboard. Those of the workforce center and of the connectivity center are among them only for
 * whom that center is open, by the same rule as its entry in the menu. While it is off no other page has a word of it.
 */
final readonly class WordsOfTheCenters
{
    public function __construct(private WorkforceSwitch $workforce, private EnterpriseSwitch $enterprise) {}

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function in(array $keys, User $reader): array
    {
        foreach (['workforce' => $this->workforce, 'enterprise' => $this->enterprise] as $center => $switch) {
            $others = array_values(array_filter($keys, static fn (string $key): bool => ! str_starts_with($key, $center)));

            // A list without a word of a center asks nothing of it.
            if ($others !== $keys && $switch->isOffFor($reader)) {
                $keys = $others;
            }
        }

        return $keys;
    }
}

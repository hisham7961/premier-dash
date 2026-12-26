<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\User;

/**
 * What an older page offers to choose from out of a list of the whole platform: kinds of requests, of decisions, of
 * alerts. Those of the workforce center are among them only for whom the center is open, by the same rule as its entry
 * in the menu. While it is off no other page has a word of it.
 */
final readonly class WordsOfTheWorkforce
{
    public function __construct(private WorkforceSwitch $switch) {}

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function in(array $keys, User $reader): array
    {
        return $this->switch->isOffFor($reader) ? array_values(array_filter($keys, static fn (string $key): bool => ! str_starts_with($key, 'workforce'))) : $keys;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Analytics\Support\FirstReading;

/**
 * Which alerts wait, and for whose companies.
 *
 * While an account is read for the first time its orders arrive without their invoices and its stock
 * without its places. An alert out of that would be wrong, or one of thousands about history. So the
 * alerts about its companies wait, and nobody else's do.
 */
final readonly class WaitingAlerts
{
    /** @param  array<string, list<int>>  $companies  alert type => the companies it waits for */
    private function __construct(private array $companies) {}

    public static function now(): self
    {
        if (! config('premier.notifications.suppress_during_initial_sync', true)) {
            return new self([]);
        }

        $arriving = FirstReading::companiesOnTheirWay();
        $lacking = FirstReading::companiesLacking();

        return new self(array_filter(array_map(
            static fn (array $datasets): array => array_values(array_unique([
                ...$arriving,
                ...array_merge([], ...array_values(array_intersect_key($lacking, array_flip($datasets)))),
            ])),
            NotificationTypes::READ_FROM_ODOO,
        )));
    }

    public function any(): bool
    {
        return $this->companies !== [];
    }

    /** @return list<int> */
    public function companiesFor(string $type): array
    {
        return $this->companies[$type] ?? [];
    }

    /**
     * The alerts that wait for any of these companies.
     *
     * @param  list<int>  $companies
     * @return list<string>
     */
    public function typesFor(array $companies): array
    {
        return array_keys(array_filter(
            $this->companies,
            static fn (array $waiting): bool => array_intersect($waiting, $companies) !== [],
        ));
    }

    /**
     * Whether this one has to wait.
     *
     * One that is read from Odoo and does not say from whose books waits as long as anybody's do.
     */
    public function hold(Candidate $candidate): bool
    {
        $waiting = $this->companiesFor($candidate->type);
        $behind = $candidate->companies();

        return $behind === [] ? $waiting !== [] : array_intersect($behind, $waiting) !== [];
    }
}

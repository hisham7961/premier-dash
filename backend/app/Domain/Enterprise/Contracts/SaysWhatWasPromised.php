<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

/** Who keeps what is promised of a service in contracts. Everybody tagged with `TAG` is asked; where nobody is, nothing is promised on record. */
interface SaysWhatWasPromised
{
    public const string TAG = 'enterprise.promised';

    /** @return list<Promised> of one company, whoever reads it: whether a reader may see it is asked by the page */
    public function of(int $company): array;
}

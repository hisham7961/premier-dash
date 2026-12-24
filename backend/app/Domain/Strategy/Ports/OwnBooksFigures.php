<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Models\LegalEntity;

/** The figures of a company whose books are kept on this platform and not in Odoo. */
interface OwnBooksFigures
{
    /** One figure by the name the registry of metrics has for it, or why these books do not say it. */
    public function metric(LegalEntity $company, string $id, DateRange $days): Metric;

    /**
     * Without a company named, everything that the books of any company could ask for.
     *
     * @return list<string> the permissions a reader has to hold for it
     */
    public function needs(string $id, ?LegalEntity $company = null): array;
}

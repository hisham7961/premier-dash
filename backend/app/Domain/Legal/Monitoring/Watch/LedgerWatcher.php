<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Tax\TaxDisclosure;

/** Whether what was posted agrees with itself: the ledger checks, over the stretch that ended. */
final class LedgerWatcher implements Watcher
{
    public const FOUND = 'ledger_checks_found_something';

    public const TAX_FOUND = 'tax_checks_found_something';

    /** Asked by its own subject, once a month. */
    private const NOT_HERE = [SettlementWatcher::CHECK];

    public function __construct(private readonly ReadsTheBooks $books) {}

    public function subject(): string
    {
        return MonitoringSubjects::TRANSACTIONS;
    }

    public function look(Look $at): Sightings
    {
        $seen = new Sightings;

        foreach ($at->companyIds as $company) {
            $ledger = $this->books->ledger($company, $at->from, $at->to);
            $by = [self::FOUND => [], self::TAX_FOUND => []];

            foreach ($ledger['found'] as ['check' => $check, 'needs' => $needs]) {
                if (! in_array($check, self::NOT_HERE, true)) {
                    $by[$needs === Permissions::FINANCE_VIEW_TAX ? self::TAX_FOUND : self::FOUND][] = $check;
                }
            }

            foreach (array_diff($ledger['not_run'], self::NOT_HERE) as $check) {
                $seen->couldNotLook($check === ReadsTheBooks::COULD_NOT ? $check : 'some_ledger_checks_could_not_run', $company);
            }

            foreach ($by as $code => $checks) {
                $seen->saw(new Sighting(
                    $code,
                    Sighting::records('ledger_check', $checks),
                    $company,
                    $code === self::TAX_FOUND ? TaxDisclosure::RECORDED : [Permissions::FINANCE_VIEW],
                    '/legal/audit',
                    // Each stretch is its own books, so the same check failing again is news again.
                    lasts: false,
                ));
            }
        }

        return $seen;
    }
}

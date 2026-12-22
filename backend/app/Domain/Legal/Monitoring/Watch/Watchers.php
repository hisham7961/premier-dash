<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use LogicException;

/** One watcher for each subject on the list. */
final class Watchers
{
    /** @var array<string, Watcher> */
    private readonly array $bySubject;

    public function __construct(
        LawWatcher $law, SalesWatcher $sales, LimitWatcher $limits, CriticalWatcher $critical,
        LedgerWatcher $ledger, InvoiceWatcher $invoices, PaperWatcher $papers,
        SettlementWatcher $settlement, DutyWatcher $duties, ReadinessWatcher $readiness,
        RiskWatcher $risks, TaxWatcher $tax, BorderWatcher $borders,
        FilingWatcher $filings, RenewalWatcher $renewals, AuditWatcher $audits,
    ) {
        $bySubject = [];

        foreach (func_get_args() as $watcher) {
            $bySubject[$watcher->subject()] = $watcher;
        }

        $this->bySubject = $bySubject;
    }

    public function for(string $subject): Watcher
    {
        return $this->bySubject[$subject]
            ?? throw new LogicException("Nothing looks at '{$subject}'.");
    }

    /** @return list<string> */
    public function subjects(): array
    {
        return array_keys($this->bySubject);
    }
}

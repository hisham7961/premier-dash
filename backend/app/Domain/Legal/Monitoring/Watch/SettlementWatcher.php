<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Book;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Models\ClosingChecklistItem;
use App\Models\ClosingPeriod;
use App\Models\Scopes\CompanyScope;

/** Whether what is marked settled is, and whether each period that ended was reconciled. */
final class SettlementWatcher implements Watcher
{
    /** The ledger check that reads settlement marks against balances. */
    public const CHECK = 'reconciliation_consistency';

    public const DISAGREES = 'settlement_marks_disagree_with_balances';

    public const NOT_RECONCILED = 'a_period_that_ended_is_not_reconciled';

    public const NOT_READ = 'reconciliations_were_never_read';

    /** The step of a close that says the bank and the cash agree. */
    private const STEP = 'bank_and_cash_reconciled';

    public function __construct(private readonly ReadsTheBooks $books) {}

    public function subject(): string
    {
        return MonitoringSubjects::RECONCILIATIONS;
    }

    public function look(Look $at): Sightings
    {
        $seen = new Sightings;

        foreach ($at->books() as $book) {
            $this->unsettled($book, $at, $seen);
        }

        if (($why = $at->whyNoDocuments()) !== null) {
            $seen->couldNotLook($why);
        }

        foreach ($at->companyIds as $company) {
            $ledger = $this->books->ledger($company, $at->from, $at->to);

            if (in_array(ReadsTheBooks::COULD_NOT, $ledger['not_run'], true)) {
                $seen->couldNotLook(ReadsTheBooks::COULD_NOT, $company);
            } elseif (in_array(self::CHECK, $ledger['not_run'], true)) {
                $seen->couldNotLook(self::NOT_READ, $company);
            }

            $seen->saw(new Sighting(
                self::DISAGREES,
                Sighting::records('ledger_check', array_intersect(array_column($ledger['found'], 'check'), [self::CHECK])),
                $company,
                [Permissions::FINANCE_VIEW],
                '/legal/audit',
                lasts: false,
            ));
        }

        return $seen;
    }

    /** Periods that are over and whose bank nobody has said they reconciled, whoever keeps the books. */
    private function unsettled(Book $book, Look $at, Sightings $seen): void
    {
        $open = $book->narrow(ClosingPeriod::query()->withoutGlobalScope(CompanyScope::class))
            ->where('status', '!=', ClosingLifecycle::APPROVED)
            ->whereDate('period_end', '<', $at->today)
            ->whereNotIn('id', $book->narrow(ClosingChecklistItem::query()->withoutGlobalScope(CompanyScope::class))
                ->where('item_key', self::STEP)
                ->select('closing_period_id'))
            ->orderBy('period_end')
            ->pluck('id');

        $seen->saw(new Sighting(
            self::NOT_RECONCILED,
            Sighting::records('closing_period', $open),
            $book->companyId,
            [Permissions::FINANCE_VIEW],
            '/legal/closing',
        ));
    }
}

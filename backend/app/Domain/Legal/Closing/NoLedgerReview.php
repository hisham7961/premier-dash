<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Models\ClosingPeriod;

/**
 * The answer when no ledger-check source is bound: nobody has looked — V4 §12 R12.4, R12.15.
 *
 * Not an empty result. `clean` is false, `checks_run` is nought and the reason says why, because
 * the failure this exists to prevent is the one §35 names: incomplete evidence presented as
 * confirmed compliance. A default returning `['clean' => true, 'findings' => []]` would make an
 * unconfigured installation report every close as reconciled, and nothing would be logged.
 *
 * It mirrors `BooksAudit`'s own arithmetic rather than asserting the same thing differently:
 * `clean` there is `$ran > 0 && $found === []`, so a run over nothing is already not clean, and
 * this is that expression with `$ran` fixed at nought.
 *
 * `LegalServiceProvider` binds the real one against {@see LedgerReview}.
 */
final class NoLedgerReview implements LedgerReview
{
    public function for(ClosingPeriod $period): array
    {
        return [
            'clean' => false,
            'checks_run' => 0,
            'findings' => [],
            'not_checked' => [],
            'withheld' => [],
            'gaps' => [],
            'figures' => null,
            'read_at' => null,
            'reason' => 'No ledger-check source is configured, so no reconciliation check has been run '
                .'for this period. Nothing has been found and nothing has been cleared.',
            'reason_ar' => 'لا مصدر لفحوص الأستاذ مُهيَّأ، فلم يُجرَ أي فحص تسوية لهذه الفترة. لم يُكتشف شيء '
                .'ولم يُستبعد شيء.',
        ];
    }

    public function figures(ClosingPeriod $period): ?array
    {
        return null;
    }
}

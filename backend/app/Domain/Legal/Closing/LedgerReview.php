<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Models\ClosingPeriod;

/**
 * What the ledger checks said about a closing period, and the figures they read.
 *
 * An interface because the checks live in a module this one may not import. The adapter is
 * `BooksLedgerReview` (in `App\Providers\Legal`), bound in `LegalServiceProvider`; without a
 * binding every close is held by {@see NoLedgerReview}, which says that nobody has looked.
 *
 * Two rules for whoever answers it:
 *
 * - **Not checked is never clean.** A check that could not look goes in `not_checked` with its
 *   reason. `findings` carries every check that ran, clean ones included, and each row says which
 *   it was in `status`. A row of `not_checked` with `required` false is one a close is asked against
 *   where the business keeps what it needs: it is said, and it holds nothing.
 * - **The answer does not depend on who is asking.** An approval is bound to it, so it has to be
 *   the same for everybody. What one reader may be shown is decided by {@see ClosingReadiness}.
 */
interface LedgerReview
{
    /** A check that ran and found nothing. Anything else in `findings` holds the close. */
    public const CLEAN = 'clean';

    /** The gap that explains all the others: these books were never read at all. */
    public const NEVER_READ = 'books_never_read';

    /**
     * The outcome of the ledger checks over this period's company and span.
     *
     * `gaps` is where the books fall short of the period whatever the checks made of them: not
     * read far enough back, or not read since it ended. `figures` is every total a check read,
     * as text, and is what a later posting is noticed by; null means none could be read.
     *
     * @return array{
     *     clean: bool,
     *     checks_run: int,
     *     findings: list<array<string, mixed>>,
     *     not_checked: list<array<string, mixed>>,
     *     withheld: list<array<string, mixed>>,
     *     gaps?: list<array{key: string, reason: string, reason_ar: string}>,
     *     figures?: array<string, mixed>|null,
     *     read_at?: string|null,
     *     reason: string|null,
     *     reason_ar: string|null,
     * }
     */
    public function for(ClosingPeriod $period): array;

    /**
     * The `figures` of that answer on their own, without running a single check.
     *
     * @return array<string, mixed>|null
     */
    public function figures(ClosingPeriod $period): ?array;
}

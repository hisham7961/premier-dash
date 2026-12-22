<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

/**
 * What a look asks of the sales figures and the ledger checks, which live in modules this one does
 * not know. Every answer is about one company, whose id the caller has already settled.
 */
interface ReadsTheBooks
{
    /** What a look says when the books could not be opened: that, and not that all was well. */
    public const COULD_NOT = 'the_books_could_not_be_read';

    /**
     * How far the confirmed orders of a stretch are from the stretch of the same length before it.
     *
     * @return array{percent: ?string, why: ?string} signed, or why the two cannot be compared
     */
    public function salesMovement(int $companyId, string $from, string $to): array;

    /**
     * The ledger checks over a stretch: which found something, and which could not be run.
     *
     * @return array{found: list<array{check: string, needs: ?string}>, not_run: list<string>}
     */
    public function ledger(int $companyId, string $from, string $to): array;
}

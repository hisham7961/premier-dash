<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * A counter that moves whenever the database is written to.
 *
 * Several places remember a figure they have already worked out, so that one screen made of
 * overlapping KPIs does not aggregate the same ledger four times. A remembered figure is only
 * the right answer while the rows behind it have not changed, and within one request they
 * normally have not: the application reads the Odoo mirror and never writes to it from an HTTP
 * request. "Normally" is not a guarantee, though — a sync job writes mirror rows and then runs
 * the post-sync passes that read them, and a test writes a credit note between two readings of
 * invoiced sales and rightly expects the second reading to have noticed.
 *
 * So every memo key carries this number. A write moves it, every remembered figure computed
 * before that write stops matching its key, and the next caller recomputes. Nothing has to
 * remember to invalidate anything, which is the part of a cache that normally goes wrong.
 *
 * It is a count of writes, not a clock: it says *something changed*, never what. That makes it
 * deliberately blunt — a write to `personal_access_tokens` invalidates a memo about revenue —
 * and blunt in the safe direction, because the cost of being wrong is recomputing a figure and
 * the cost of being clever is publishing a stale one.
 */
final class DataVersion
{
    private int $writes = 0;

    /** The version the data is at now. */
    public function current(): int
    {
        return $this->writes;
    }

    /** Record that a statement changed something. */
    public function advance(): void
    {
        $this->writes++;
    }

    /**
     * Whether a statement is one that changes rows.
     *
     * Read from the first word, because that is what the statement's own grammar decides it by.
     * A statement this does not recognise counts as a write: a new verb should cost a
     * recomputation, not a wrong figure. `with` is deliberately absent from the list of reads
     * for that reason — a common table expression can carry an INSERT, and nothing in this
     * codebase emits a statement that begins with it, so nothing is lost by assuming the worst.
     */
    public static function changesRows(string $sql): bool
    {
        $first = strtolower((string) strtok(ltrim($sql), " \t\n\r("));

        return ! in_array($first, ['select', 'show', 'explain', 'set', 'begin', 'commit', 'rollback', 'savepoint', 'release'], true);
    }
}

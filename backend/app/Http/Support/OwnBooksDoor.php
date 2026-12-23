<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\MissingPermission;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Models\User;

/**
 * What of the entries of a company that is not on Odoo is open to one reader.
 *
 * The same figures ask for the same permissions whoever keeps the books: expenses and the net open with
 * the profit and loss, single entries with the general ledger. Income alone is the turnover that
 * `finance.view` opens everywhere, and is not asked about here.
 */
final class OwnBooksDoor
{
    private const EVERY_LINE = 'general_ledger';

    /** What stands in place of the expenses and the net, or null where the reader may have them. */
    public static function whyNotTheExpenses(User $reader): ?Metric
    {
        return self::whyNot(FinancialStatements::PROFIT_AND_LOSS, $reader);
    }

    /** What stands in place of single entries, their totals and what the checks find in them. */
    public static function whyNotTheEntries(User $reader): ?Metric
    {
        return self::whyNot(self::EVERY_LINE, $reader);
    }

    /** Whoever puts entries into the books, takes them out or accepts them has to be able to read them. */
    public static function demandEntriesOf(User $actor): void
    {
        $lacks = ReportCatalogue::get(self::EVERY_LINE)->whatIsMissing($actor);

        if ($lacks !== null) {
            throw MissingPermission::of($lacks, $actor);
        }
    }

    private static function whyNot(string $report, User $reader): ?Metric
    {
        $lacks = ReportCatalogue::get($report)->whatIsMissing($reader);

        return $lacks === null ? null : TaxDisclosure::withheld($lacks, $reader);
    }
}

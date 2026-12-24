<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Nothing adds up amounts of two Odoo accounts because somebody forgot to ask.
 *
 * An entity may hold companies in several accounts, and nobody has said how those are to be brought
 * together. `EntityBooks` answers whether a set of companies may be added; this holds every reader to
 * asking it. A reader that need not is listed with its reason, and a reason nothing needs any more fails.
 */
final class BooksOfTwoAccountsAreKeptApartTest extends TestCase
{
    /** Why a file that adds amounts over several companies does not ask by itself. */
    private const NEED_NOT_ASK = [
        'Domain/Ai/Tools/Definitions/LegalTaxDueTool.php' => 'It counts filings. Its amounts are the tax position\'s own.',
        'Domain/Legal/CrossBorder/IntercompanyLedgers.php' => 'It totals each account by itself and sets no two against each other.',
        'Domain/Legal/Derived/OwnBooks.php' => 'It adds the entries of one entity that has no books on Odoo at all.',
        'Domain/Legal/Modules/Cost/LegalCostLedger.php' => 'Its amounts are those people typed on the register of legal costs.',
        'Domain/Legal/Obligations/EarlierPeriods.php' => 'It counts periods, and adds no amount.',
        'Domain/Legal/Risk/PenaltyExposure.php' => 'Its amounts are those of the risk register.',
        'Domain/Legal/Simulation/ScenarioEffect.php' => 'It is handed what the companies in view come to by `LegalSimulation::baseline()`, which has asked.',
        'Domain/Legal/Tax/TaxProvisions.php' => 'Its amounts are those of the register of tax provisions.',
        'Domain/Legal/Tax/VatReturn.php' => self::ONE_BOOK,
        'Domain/Legal/Tower/RestsOn.php' => 'It adds up what the rows are numbered with, to see whether one was written, and never an amount.',
        'Domain/Legal/Tower/TaxInScope.php' => 'It adds the taxes of one entity, and each of them has asked.',
        'Http/Support/LegalCostBudget.php' => 'What was spent is of one set of books at a time, and what is expected are amounts of the register of legal costs.',
        'Providers/Legal/BooksOfDealings.php' => self::HANDED,
        'Providers/Legal/DocumentsOfSuppliers.php' => self::HANDED,
        'Providers/Legal/LinesOfTrade.php' => self::HANDED,
        'Providers/Legal/TaxLinesOfTheBooks.php' => self::HANDED,
        'Providers/Legal/WhatStaysOwed.php' => self::ONE_BOOK,
    ];

    private const HANDED = 'It is handed the companies by a reader that has asked.';

    private const ONE_BOOK = 'It reads one set of books at a time.';

    /** What calling one of those that are handed the companies looks like. */
    private const CALLS_ONE = '/PostedTax::(?:rows|whyIncomplete|onPurchases)\(|\$this->decision->over\('
        .'|\b(?:DealingsInTheBooks|PostedTaxLines|SupplierDocuments|TradeLines)(?: \$|::class\))/';

    /** Those of its callers that hold one set of books, or stand between it and a reader that asks. */
    private const CALLS_WITHOUT_ASKING = [
        'Domain/Legal/Derived/Dealings.php' => 'It is asked by `DerivedFigures`, which has asked.',
        'Domain/Legal/Derived/Traded.php' => 'It is asked by `DerivedFigures` and by `TradeShown`, which have asked.',
        'Domain/Legal/Tax/PostedTax.php' => self::HANDED,
        'Domain/Legal/Tax/RateDecision.php' => self::HANDED,
        'Domain/Legal/Tax/ReliefOnSales.php' => self::ONE_BOOK,
        'Domain/Legal/Tax/SalesTaxByPlace.php' => self::ONE_BOOK,
        'Domain/Legal/Tax/VatReturn.php' => self::ONE_BOOK,
        'Http/Controllers/Api/V1/Legal/LegalRelatedPartyController.php' => 'It shows one total for each related party, and a party is one contact of one account.',
        'Providers/Legal/TaxMeasures.php' => self::ONE_BOOK,
        'Providers/Legal/TaxSideBySide.php' => self::ONE_BOOK,
    ];

    /** Everything that answers for an entity. What the figures of the business come to is asked of a chosen scope. */
    private const LEGAL = '#^(?:Domain/(?:Ai|Legal)|Http|Jobs|Providers)/#';

    private const TAKES_COMPANIES = '/\bverifiedCompanies\(|whereIn\(\'[a-z_.]*company_id\', \$companies\)/';

    private const ADDS = '/\bMoneySum\b|Metric::summed\(|->plus\(|\bsum\(/i';

    private const ASKS = '/\bwhyKeptApart\(|\bwhyNothingCanBeAdded\(/';

    #[Test]
    public function whoever_adds_over_several_companies_asks_whether_they_may_be_added(): void
    {
        $this->assertAsks(
            static fn (string $source): bool => preg_match(self::TAKES_COMPANIES, $source) === 1 && preg_match(self::ADDS, $source) === 1,
            self::NEED_NOT_ASK,
        );
    }

    #[Test]
    public function whoever_hands_companies_to_a_reader_that_adds_has_asked(): void
    {
        $this->assertAsks(static fn (string $source): bool => preg_match(self::CALLS_ONE, $source) === 1, self::CALLS_WITHOUT_ASKING);
    }

    /**
     * @param  callable(string): bool  $isMeant
     * @param  array<string, string>  $without  file => why it does not ask
     */
    private function assertAsks(callable $isMeant, array $without): void
    {
        $silent = [];

        foreach (Finder::create()->files()->name('*.php')->path(self::LEGAL)->notName('EntityBooks.php')->in(dirname(__DIR__, 2).'/app') as $file) {
            $source = $file->getContents();

            if ($isMeant($source) && preg_match(self::ASKS, $source) !== 1) {
                $silent[] = str_replace('\\', '/', $file->getRelativePathname());
            }
        }

        $listed = array_keys($without);
        sort($silent);
        sort($listed);

        self::assertSame($listed, $silent, 'A reader adds amounts of several companies and never asks `EntityBooks` whether they lie in one Odoo account, or one that is listed here no longer does.');
    }
}

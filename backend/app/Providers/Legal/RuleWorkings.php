<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\SupposedRelief;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Legal\Tax\WithholdingReturn;
use App\Domain\Reporting\Statements\StatementBooks;
use App\Models\Company;
use App\Models\LegalEntity;
use InvalidArgumentException;

/**
 * Each tax worked out for one set of books, with everything it needs brought together.
 *
 * The rules are the legal module's, the profit is the finance module's and whether the books were
 * read back far enough is the reporting module's. None of the three may ask another.
 */
final readonly class RuleWorkings
{
    /** @var list<string> */
    public const KINDS = [VatReturn::KIND, SalesTaxByPlace::KIND, CorporateTaxComputation::KIND, WithholdingReturn::KIND];

    public function __construct(
        private VatReturn $vat,
        private SalesTaxByPlace $salesTax,
        private CorporateTaxComputation $corporate,
        private WithholdingReturn $withholding,
        private FinanceMetrics $finance,
        private CompanyContext $companies,
    ) {}

    /**
     * @param  bool  $naming  whether the working lists the records it read, for one that is kept
     * @param  SupposedRelief|null  $supposing  a relief from the tax on profit to be taken another way
     */
    public function of(string $kind, Company $book, string $from, string $to, bool $naming = false, ?SupposedRelief $supposing = null): TaxComputation
    {
        $books = StatementBooks::of($book, $from, $to, balances: false);

        if ($books->problem !== null) {
            return TaxComputation::refused($kind, $from, $to, null, 'books_not_complete', $books->problem['en'], $books->problem['ar'], $books->problem['reason']);
        }

        // The ledger and the documents are read apart, and a return is worked out from the documents.
        $documents = $kind === CorporateTaxComputation::KIND ? null : EntityBooks::whyNotReadBackTo([(int) $book->id], $from);

        if ($documents !== null) {
            return TaxComputation::refused($kind, $from, $to, null, 'books_not_complete', (string) $documents->detail, (string) $documents->detailAr, (string) $documents->reason);
        }

        $entity = EntityBooks::entityOf($book);

        if (! $entity instanceof LegalEntity) {
            return TaxComputation::refused($kind, $from, $to, $books->currency, 'no_legal_entity', (string) $entity->detail, (string) $entity->detailAr, (string) $entity->reason);
        }

        return match ($kind) {
            VatReturn::KIND => $this->vat->of($book, $entity, $from, $to, $naming),
            SalesTaxByPlace::KIND => $this->salesTax->of($book, $entity, $from, $to, $naming),
            CorporateTaxComputation::KIND => $this->corporate->of($book, $entity, $from, $to, $this->finance->netProfit(
                MetricContext::from($this->companies, DateRange::of($from, $to), (string) $books->currency)->withCompanies([(int) $book->id]),
            ), $supposing),
            WithholdingReturn::KIND => $this->withholding->of($book, $entity, $from, $to),
            default => throw new InvalidArgumentException("Nothing works out '{$kind}'."),
        };
    }
}

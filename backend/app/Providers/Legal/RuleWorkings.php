<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\DocumentsThere;
use App\Domain\Legal\Tax\PlacedDocuments;
use App\Domain\Legal\Tax\ProfitTaxOfBooks;
use App\Domain\Legal\Tax\RegisteredPlace;
use App\Domain\Legal\Tax\RegisteredPlaces;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\SupposedRelief;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Legal\Tax\WithholdingReturn;
use App\Domain\Legal\WindowOfBooks;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Statements\StatementBooks;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use InvalidArgumentException;

/**
 * Each tax worked out for one set of books, with everything it needs brought together.
 *
 * The rules are the legal module's, the profit is the finance module's and whether the books were
 * read back far enough is the reporting module's. None of the three may ask another.
 *
 * The entity's own country is one working. Every other place where it is registered for the tax is
 * another, by that place's rules and in its currency, and no two of them are added up.
 */
final readonly class RuleWorkings implements ProfitTaxOfBooks
{
    /** @var list<string> */
    public const KINDS = [VatReturn::KIND, SalesTaxByPlace::KIND, CorporateTaxComputation::KIND, WithholdingReturn::KIND];

    /**
     * The workings done again for each registration abroad, by the tax it is for. How a profit is
     * divided between countries is a rule of its own, and {@see CorporateTaxComputation} asks for it.
     */
    private const ABROAD = [VatReturn::KIND => TaxType::VAT, SalesTaxByPlace::KIND => TaxType::SALES, WithholdingReturn::KIND => TaxType::WITHHOLDING];

    public function __construct(
        private VatReturn $vat,
        private SalesTaxByPlace $salesTax,
        private CorporateTaxComputation $corporate,
        private WithholdingReturn $withholding,
        private FinanceMetrics $finance,
        private CompanyContext $companies,
        private PlacedDocuments $documents,
    ) {}

    /**
     * @param  Company|LegalEntity  $book  a company on Odoo, or the entity itself where its books are its own
     * @param  bool  $naming  whether the working lists the records it read, for one that is kept
     * @param  SupposedRelief|null  $supposing  a relief from the tax on profit to be taken another way
     */
    public function of(string $kind, Company|LegalEntity $book, string $from, string $to, bool $naming = false, ?SupposedRelief $supposing = null): TaxComputation
    {
        if ($book instanceof LegalEntity) {
            return $this->ofOwnBooks($kind, $book, $from, $to, $supposing);
        }

        $ready = self::ready($kind, $book, $from, $to);

        if ($ready instanceof TaxComputation) {
            return $ready;
        }

        [$entity, $currency] = $ready;

        return match ($kind) {
            VatReturn::KIND => $this->vat->of($book, $entity, $from, $to, $naming),
            SalesTaxByPlace::KIND => $this->salesTax->of($book, $entity, $from, $to, $naming),
            CorporateTaxComputation::KIND => $this->corporate->of($book, $entity, $from, $to, $this->finance->netProfit(
                MetricContext::from($this->companies, DateRange::of($from, $to), $currency)->withCompanies([(int) $book->id]),
            ), $supposing),
            WithholdingReturn::KIND => $this->withholding->of($book, $entity, $from, $to),
            default => throw new InvalidArgumentException("Nothing works out '{$kind}'."),
        };
    }

    public function onProfit(Company|LegalEntity $book, string $from, string $to): TaxComputation
    {
        return $this->of(CorporateTaxComputation::KIND, $book, $from, $to);
    }

    public function withheldFrom(User $reader): ?Metric
    {
        $missing = ReportCatalogue::get(CorporateTaxComputation::KIND)->whatIsMissing($reader);

        return $missing === null ? null : TaxDisclosure::withheld($missing, $reader);
    }

    /**
     * The same out of the entries of a company that is not on Odoo.
     *
     * Their profit is income less expenses, so the tax on it is worked out as any other's. The other
     * three start from what was charged on a sale or whom it was with, and no entry says that.
     */
    private function ofOwnBooks(string $kind, LegalEntity $entity, string $from, string $to, ?SupposedRelief $supposing): TaxComputation
    {
        $currency = OwnBooks::currencyOf($entity);
        $profit = $kind !== CorporateTaxComputation::KIND || ! OwnBooks::areRead($entity)
            ? EntityBooks::whyNotOnOdoo($entity, $kind === VatReturn::KIND ? OwnBooks::TAXES : OwnBooks::DEALINGS)
            : OwnBooks::over($entity, $from, $to)?->profit() ?? EntityBooks::whyThereAreNone();

        return $profit->money() === null || $currency === null
            ? TaxComputation::refused($kind, $from, $to, $currency, 'books_not_complete', (string) $profit->detail, (string) $profit->detailAr, (string) $profit->reason)
            : $this->corporate->of($entity, $entity, $from, $to, $profit, $supposing);
    }

    /**
     * The places outside its own country where an entity is registered for the tax a working is about.
     *
     * @return list<RegisteredPlace>
     */
    public static function placesAbroad(string $kind, LegalEntity $entity, string $from, string $to): array
    {
        return isset(self::ABROAD[$kind]) ? RegisteredPlaces::abroad($entity, self::ABROAD[$kind], $from, $to) : [];
    }

    /**
     * The registration a figure of a place is about where that is another country, why there is none, or null
     * where the entity's own working answers.
     */
    public static function registeredIn(Jurisdiction $place, string $kind, LegalEntity $entity, string $from, string $to): RegisteredPlace|Metric|null
    {
        $home = RegisteredPlaces::homeOf($entity);

        return $home === '' || strtoupper((string) $place->country_code) === $home
            ? null
            : RegisteredPlaces::holding(self::placesAbroad($kind, $entity, $from, $to), $place) ?? RegisteredPlaces::whyNone($place);
    }

    /**
     * The same working for one of those places.
     *
     * @param  ?DocumentsThere  $there  its documents, where the caller has found them already
     */
    public function in(RegisteredPlace $place, string $kind, Company|LegalEntity $book, string $from, string $to, bool $naming = false, ?DocumentsThere $there = null): TaxComputation
    {
        if ($book instanceof LegalEntity) {
            return $this->ofOwnBooks($kind, $book, $from, $to, null)->in($place);
        }

        $ready = self::ready($kind, $book, $from, $to);

        if ($ready instanceof TaxComputation) {
            return $ready->in($place);
        }

        $there ??= $this->documentsIn($place, $ready[0], $book);
        $seen = $place->seen($ready[0]);

        return (match ($kind) {
            VatReturn::KIND => $this->vat->of($book, $seen, $from, $to, $naming, $there),
            SalesTaxByPlace::KIND => $this->salesTax->of($book, $seen, $from, $to, $naming, $there),
            WithholdingReturn::KIND => $this->withholding->of($book, $seen, $from, $to, $there),
            default => throw new InvalidArgumentException("Nothing works out '{$kind}' for a place abroad."),
        })->in($place);
    }

    /** @return list<TaxComputation> the same working for every place abroad, in the order of the register */
    public function abroad(string $kind, Company|LegalEntity $book, string $from, string $to, bool $naming = false): array
    {
        $entity = $book instanceof LegalEntity ? $book : EntityBooks::entityOf($book);

        return $entity instanceof LegalEntity ? array_map(
            fn (RegisteredPlace $place): TaxComputation => $this->in($place, $kind, $book, $from, $to, $naming),
            self::placesAbroad($kind, $entity, $from, $to),
        ) : [];
    }

    public function documentsIn(RegisteredPlace $place, LegalEntity $entity, Company $book): DocumentsThere
    {
        return $this->documents->under($place, $entity, [(int) $book->id]);
    }

    /**
     * Whose books these are and what they are kept in, or why nothing can be worked out from them.
     *
     * @return TaxComputation|array{0: LegalEntity, 1: string}
     */
    private static function ready(string $kind, Company $book, string $from, string $to): TaxComputation|array
    {
        $books = StatementBooks::of($book, $from, $to, balances: false);

        if ($books->problem !== null) {
            return TaxComputation::refused($kind, $from, $to, null, 'books_not_complete', $books->problem['en'], $books->problem['ar'], $books->problem['reason']);
        }

        $entity = EntityBooks::entityOf($book);
        // The ledger and the documents are read apart: the tax on a profit is worked out from the one and a
        // return from the other. Neither can be given as "this much or more".
        $isOfProfit = $kind === CorporateTaxComputation::KIND;
        $short = $entity instanceof LegalEntity
            ? WindowOfBooks::of($entity, [(int) $book->id])->whyNotWhole(
                $from, $to, $isOfProfit ? EntityBooks::LEDGER : EntityBooks::DOCUMENTS,
                linesOf: $kind === SalesTaxByPlace::KIND ? Invoice::CUSTOMER_TYPES : [], ofTaxes: $kind === VatReturn::KIND,
            )
            : ($isOfProfit ? null : EntityBooks::whyNotReadBackTo([(int) $book->id], $from));

        if ($short !== null) {
            return TaxComputation::refused($kind, $from, $to, null, 'books_not_complete', (string) $short->detail, (string) $short->detailAr, (string) $short->reason);
        }

        return $entity instanceof LegalEntity
            ? [$entity, (string) $books->currency]
            : TaxComputation::refused($kind, $from, $to, $books->currency, 'no_legal_entity', (string) $entity->detail, (string) $entity->detailAr, (string) $entity->reason);
    }
}

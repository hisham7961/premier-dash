<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use App\Domain\Quality\Checks\CasesWithoutEvidence;
use App\Domain\Quality\Checks\ConnectedSources;
use App\Domain\Quality\Checks\DownPaymentInvoiceLines;
use App\Domain\Quality\Checks\DownPaymentOrderLines;
use App\Domain\Quality\Checks\DuplicateSourceIdentities;
use App\Domain\Quality\Checks\ExpensesOfUnknownKind;
use App\Domain\Quality\Checks\FactsWithoutAnApprovedSource;
use App\Domain\Quality\Checks\HolesInReadings;
use App\Domain\Quality\Checks\IncompleteInvoiceLines;
use App\Domain\Quality\Checks\IncompleteOrderLines;
use App\Domain\Quality\Checks\InvalidCurrencyMappings;
use App\Domain\Quality\Checks\InvalidUnitConversions;
use App\Domain\Quality\Checks\LegalEvidenceCoverage;
use App\Domain\Quality\Checks\LegalRecords;
use App\Domain\Quality\Checks\LegalRecordsReady;
use App\Domain\Quality\Checks\LegalSourceCoverage;
use App\Domain\Quality\Checks\MapperFailures;
use App\Domain\Quality\Checks\MissingCurrencyRates;
use App\Domain\Quality\Checks\MissingHistoricalPeriods;
use App\Domain\Quality\Checks\MissingModels;
use App\Domain\Quality\Checks\MissingOptionalFields;
use App\Domain\Quality\Checks\MissingProductCosts;
use App\Domain\Quality\Checks\MissingRequiredFields;
use App\Domain\Quality\Checks\MissingWarehouseMappings;
use App\Domain\Quality\Checks\NonCommercialInvoiceLines;
use App\Domain\Quality\Checks\OdooReconciliationDiscrepancies;
use App\Domain\Quality\Checks\OwnBooksCompleteness;
use App\Domain\Quality\Checks\ReadingsThatStand;
use App\Domain\Quality\Checks\RecordsThatContradict;
use App\Domain\Quality\Checks\RowsNotUsed;
use App\Domain\Quality\Checks\SkippedSyncRecords;
use App\Domain\Quality\Checks\SourceSchemaChanges;
use App\Domain\Quality\Checks\SourcesThatChanged;
use App\Domain\Quality\Checks\SourcesWithoutACompany;
use App\Domain\Quality\Checks\StaleRecords;
use App\Domain\Quality\Checks\SyncCompleteness;
use App\Domain\Quality\Checks\TaxInAgreement;
use App\Domain\Quality\Checks\UnavailableTaxData;
use App\Domain\Quality\Checks\UnexpectedLocalRecords;
use App\Domain\Quality\Checks\UnresolvedCompanyRelationships;
use App\Domain\Quality\Checks\UnresolvedCustomerRelationships;
use App\Domain\Quality\Checks\UnresolvedDocumentRelationships;
use App\Domain\Quality\Checks\UnsupportedSubscriptionData;

/**
 * The twenty-four conditions V3 §30 names, and the check that answers each one — and, after them,
 * the conditions the owner asked for later.
 *
 * The specification lists its own in a single sentence; they are kept here in that order, with the
 * spec's own wording as the key, so that a reader can hold the paragraph and this file side by side
 * and see that none went missing. `tests/Architecture/DataQualityCoverageTest` asserts exactly that
 * — a condition without a check is a failing test, not a quiet omission.
 *
 * ## Conditions that came after the specification
 *
 * They are listed below §30's twenty-four rather than mixed into them, and the same test asserts
 * that split. The reason is that the two lists have different authority: §30's wording is fixed and
 * a change to it is a change to the specification, whereas an owner reporting a defect can add to
 * this file tomorrow. Mixing them would make §30's list unreadable against §30, which is the one
 * thing this registry's order is for.
 *
 * ## Why every check is a class and not a query
 *
 * Each condition has a different notion of evidence, a different remediation and a different answer
 * to "can a retry fix this?", and §30 requires all three for every finding. Expressed as rows in a
 * table these would have to share a shape, and the ones that did not fit — a schema change, a
 * reconciliation that never ran — would be the ones quietly dropped.
 *
 * ## What this registry deliberately does not have
 *
 * A weight. §30 permits a quality score only alongside its weighted methodology, denominator,
 * unknown coverage and limitations, and the honest answer is that no defensible weighting exists:
 * one unclassified tax and a month of missing invoices are not commensurable, and any number that
 * claims they are is a number an owner would act on. {@see QualityCenter} therefore publishes counts
 * by state and no percentage, and says so on the page.
 */
final class QualityRegistry
{
    /**
     * Keyed by §30's own name for the condition, in §30's order.
     *
     * @return array<string, class-string<QualityCheck>>
     */
    public static function all(): array
    {
        return [
            'synchronization completeness' => SyncCompleteness::class,
            'missing models' => MissingModels::class,
            'missing required fields' => MissingRequiredFields::class,
            'missing optional fields' => MissingOptionalFields::class,
            'missing historical periods' => MissingHistoricalPeriods::class,
            'missing currency rates' => MissingCurrencyRates::class,
            'invalid currency mappings' => InvalidCurrencyMappings::class,
            'missing product costs' => MissingProductCosts::class,
            'unresolved customer relationships' => UnresolvedCustomerRelationships::class,
            'unresolved company relationships' => UnresolvedCompanyRelationships::class,
            'unresolved document relationships' => UnresolvedDocumentRelationships::class,
            'duplicate source identities' => DuplicateSourceIdentities::class,
            'unexpected local records' => UnexpectedLocalRecords::class,
            'incomplete invoice lines' => IncompleteInvoiceLines::class,
            'incomplete order lines' => IncompleteOrderLines::class,
            'unavailable tax data' => UnavailableTaxData::class,
            'invalid unit conversions' => InvalidUnitConversions::class,
            'missing warehouse mappings' => MissingWarehouseMappings::class,
            'stale records' => StaleRecords::class,
            'unsupported subscription data' => UnsupportedSubscriptionData::class,
            'skipped synchronization records' => SkippedSyncRecords::class,
            'mapper failures' => MapperFailures::class,
            'source schema changes' => SourceSchemaChanges::class,
            'Odoo reconciliation discrepancies' => OdooReconciliationDiscrepancies::class,

            // Reported by the owner against a production invoice, after V3.
            'accounting lines mirrored as invoice lines' => NonCommercialInvoiceLines::class,
            'down payments counted as units sold' => DownPaymentInvoiceLines::class,
            'down payments on orders counted as units' => DownPaymentOrderLines::class,

            // The legal records, asked for with the Legal and Compliance Center.
            'legal duties without evidence' => LegalEvidenceCoverage::class,
            'places without approved legal rules' => LegalSourceCoverage::class,
            'legal records not ready' => LegalRecordsReady::class,
            'own books not known to be complete' => OwnBooksCompleteness::class,

            // The books, the approved rules and the tax register, asked for with it.
            'tax figures that do not agree' => TaxInAgreement::class,

            // Expenses the source does not classify, asked for by the owner.
            'expenses of a kind not known' => ExpensesOfUnknownKind::class,

            // What connected sources tell, asked for with the connectivity center.
            'sources without a company' => SourcesWithoutACompany::class,
            'sources that are no longer read' => ReadingsThatStand::class,
            'days missing between readings' => HolesInReadings::class,
            'rows that could not be used' => RowsNotUsed::class,
            'contradictory records' => RecordsThatContradict::class,
            'facts without an approved source' => FactsWithoutAnApprovedSource::class,
            'sources that changed their data' => SourcesThatChanged::class,
            'matching cases without evidence' => CasesWithoutEvidence::class,
        ];
    }

    /** @return list<QualityCheck> */
    public static function checks(): array
    {
        return array_values(array_map(
            static fn (string $class): QualityCheck => new $class,
            self::all(),
        ));
    }

    /** §30's own names for the conditions, in its order. */
    public static function conditions(): array
    {
        return array_keys(self::all());
    }

    /** The key each check reports itself under, which is what an API consumer filters on. */
    public static function keys(): array
    {
        return array_map(static fn (QualityCheck $check): string => $check->key(), self::checks());
    }

    /**
     * The conditions of what was read from the accounting system, by key: the legal records and what a
     * tax comes to are not part of it, and are answered for where their permissions and their own care apply.
     *
     * @return list<string>
     */
    public static function keysOfTheImport(): array
    {
        return array_values(array_map(
            static fn (QualityCheck $check): string => $check->key(),
            array_filter(self::checks(), static fn (QualityCheck $check): bool => ! in_array($check->dataset(), [LegalRecords::DATASET, TaxInAgreement::DATASET, ConnectedSources::DATASET], true)),
        ));
    }

    public static function find(string $key): ?QualityCheck
    {
        foreach (self::checks() as $check) {
            if ($check->key() === $key) {
                return $check;
            }
        }

        return null;
    }
}

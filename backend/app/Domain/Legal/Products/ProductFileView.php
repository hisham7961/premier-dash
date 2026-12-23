<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RecordQuestion;
use App\Models\LegalDocument;
use App\Models\ProductClassification;
use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use App\Models\ProductFormulation;
use App\Models\ProductFormulationIngredient;
use App\Models\ProductImportRestriction;
use App\Models\ProductLabel;
use App\Models\ProductMarketParty;
use App\Models\ProductParty;
use App\Models\ProductSafetyDocument;
use App\Models\ProductSite;
use App\Models\ProductSiteCertificate;
use App\Models\ProductSiteCertificateCoverage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One product's file in one market, as one reader may see it.
 *
 * Built field by field. Who makes, imports or represents a product costs its own permission, so a
 * reader without it gets the role, the country and the mark that says a name is withheld. The row
 * itself always stays: a file with no importer and a file whose importer is withheld are two
 * different problems.
 */
final readonly class ProductFileView
{
    public function __construct(
        private MarketStatusResolver $resolver,
        private ProductRequirements $requirements,
        private LabelReview $labels,
        private ProductClaims $claims,
    ) {}

    public static function showsParties(User $reader): bool
    {
        return $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
    }

    /**
     * The status alone, for a product's list of markets.
     *
     * @return array<string, mixed>
     */
    public function brief(ProductComplianceProfile $file, CarbonImmutable $asOf, User $reader): array
    {
        $file->loadMissing(['legalEntity', 'jurisdiction', 'records', 'classifications', 'parties', 'safetyDocuments', 'siteCertificateCoverages', 'importRestrictions']);

        $expiry = ProductExpiry::of($file, $asOf);

        return [
            ...$this->identity($file),
            'status' => $this->status($file, $asOf, $reader),
            'restrictions' => $this->restrictions($file, $asOf),
            'next_expiry' => $expiry[0] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    public function full(ProductComplianceProfile $file, CarbonImmutable $asOf, User $reader): array
    {
        $file->loadMissing([
            'legalEntity', 'jurisdiction', 'classifications.sourceVersion.source', 'records.authority', 'parties.party', 'parties.site',
            'importRestrictions.ruleVersion.rule', 'siteCertificateCoverages.certificate.site', 'formulation.ingredients', 'formulation.document:id',
            // Whether a paper is named depends on the companies its file arrived under.
            ...array_map(static fn (string $row): string => $row.'.document.'.LegalDocument::FILED_UNDER, [
                'records', 'parties', 'labels', 'safetyDocuments', 'siteCertificateCoverages.certificate',
            ]),
        ]);

        $asked = $this->requirements->of($file, $asOf);
        $requirements = array_map(self::explained(...), $asked['requirements']);
        $documents = DocumentDisclosure::visibleTo($reader);
        $parties = self::showsParties($reader);
        $label = $this->labels->of($file, $asOf, $asked['requirements']);
        $site = SiteCertification::of($file, $asOf);
        $restrictions = $this->restrictions($file, $asOf);
        $status = $this->status($file, $asOf, $reader);
        $outstanding = count(array_filter(
            $requirements,
            static fn (array $row): bool => in_array($row['state'], ProductRequirements::OUTSTANDING, true),
        ));

        return [
            ...$this->identity($file),
            // The block a person has to read before the status, because a product may be registered
            // and still not be allowed across the border.
            'restrictions' => $restrictions,
            'status' => $status,
            'supports_selling' => self::supportsSelling(
                $status['permits_marketing'],
                $restrictions,
                $outstanding,
                $asked['researched'] && $asked['ambiguous'] === [],
            ),
            // The last of those that hold, for whoever has room for one. All of them follow it, with what
            // the product was before and the schemes the approved rules of this market ask about.
            'classification' => self::classification($file, $asOf),
            'classifications' => self::classifications($file, $asOf),
            'schemes_asked_for' => $asked['schemes'],
            'research' => [
                'state' => $file->research_state,
                'note' => $file->notes,
                'note_ar' => $file->notes_ar,
                'researched_at' => $file->researched_at?->toIso8601String(),
            ],
            'requirements' => [
                // False means no approved rule about products is in force here. It never means that
                // nothing is required.
                'researched' => $asked['researched'],
                'rows' => $requirements,
                'outstanding' => $outstanding,
                'ambiguous' => $asked['ambiguous'],
            ],
            'documents' => $file->records->sortBy('id')->values()
                ->map(fn (ProductComplianceRecord $record): array => self::record($record, $file, $asOf, $parties, $documents))->all(),
            'parties' => $file->parties->sortBy('id')->values()
                ->map(fn (ProductMarketParty $held): array => self::heldRole($held, $asOf, $parties, $documents))->all(),
            'site_certification' => [
                'state' => $site['state'],
                ...self::finding($site['reason']),
                'certificate_id' => $site['certificate_id'],
                'expires_on' => $site['expires_on'],
                'certificates' => $file->siteCertificateCoverages->sortBy('id')->values()
                    ->map(static fn (ProductSiteCertificateCoverage $row): ?array => $row->certificate === null
                        ? null
                        : [...self::certificate($row->certificate, $asOf, $documents), 'note' => $row->note])
                    ->filter()->values()->all(),
            ],
            'formulation' => $file->formulation === null ? null : self::formulation($file->formulation),
            'label' => [
                ...$label,
                'findings' => array_map(self::explained(...), $label['findings']),
                'faces' => LabelReview::currentEdition($file)
                    ->map(fn (ProductLabel $face): array => [
                        'id' => (int) $face->id,
                        'language' => $face->language,
                        'elements' => array_values((array) $face->elements),
                        'text' => $face->text,
                        'product_formulation_id' => $face->product_formulation_id === null ? null : (int) $face->product_formulation_id,
                        'document' => self::document($face->document, $documents),
                    ])->all(),
            ],
            'claims' => $this->claims->inMarket($file),
            'safety' => array_map(function (array $row) use ($file, $documents): array {
                $held = $file->safetyDocuments->firstWhere('id', $row['document_id']);

                return [
                    ...$row,
                    'title' => $held?->title,
                    'summary' => $held?->summary,
                    'reviewed_by' => $held?->reviewed_by,
                    'document' => $held instanceof ProductSafetyDocument ? self::document($held->document, $documents) : null,
                ];
            }, SafetyFile::of($file, $asOf, $asked['requirements'])),
            'expiry' => ProductExpiry::of($file, $asOf),
            'parties_withheld' => ! $parties,
        ];
    }

    /** @return array<string, mixed> */
    private function identity(ProductComplianceProfile $file): array
    {
        return [
            'id' => (int) $file->id,
            'product_id' => (int) $file->product_id,
            'company_id' => (int) $file->company_id,
            'legal_entity_id' => (int) $file->legal_entity_id,
            'legal_entity' => $file->legalEntity?->name,
            'role' => $file->role,
            'market' => $file->jurisdiction === null ? null : [
                'id' => (int) $file->jurisdiction->id,
                'code' => $file->jurisdiction->code,
                'name' => $file->jurisdiction->name,
                'name_ar' => $file->jurisdiction->name_ar,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function status(ProductComplianceProfile $file, CarbonImmutable $asOf, User $reader): array
    {
        $status = $this->resolver->resolve($file, $asOf, $file->records)->toArray();

        if (! self::showsParties($reader) && $status['holder_name'] !== null) {
            $status['holder_name'] = LegalFactKey::MASK;
        }

        return $status;
    }

    /**
     * What the whole file comes to, which is more than its registration.
     *
     * A registration in force answers one question. The market may ask others, nobody may have read
     * yet what it asks, and a product that may not be brought in is not one that may be sold.
     *
     * @param  list<array<string, mixed>>  $restrictions
     * @param  bool  $known  whether approved rules say what the market asks, and say it once
     */
    private static function supportsSelling(bool $registered, array $restrictions, int $outstanding, bool $known): string
    {
        $barred = array_filter(
            $restrictions,
            static fn (array $row): bool => $row['in_force'] && $row['kind'] === ProductRequirement::PROHIBITED,
        );

        return match (true) {
            ! $registered || $barred !== [] => 'no',
            $outstanding > 0 => 'not_yet',
            ! $known => 'unknown',
            default => 'yes',
        };
    }

    /** @return array<string, mixed>|null */
    private static function classification(ProductComplianceProfile $file, CarbonImmutable $asOf): ?array
    {
        $class = ProductClasses::on($file, $asOf)->first();

        return $class === null ? null : self::classed($class);
    }

    /**
     * How the regulator there classes it, scheme by scheme, and what it was before.
     *
     * @return list<array<string, mixed>>
     */
    private static function classifications(ProductComplianceProfile $file, CarbonImmutable $asOf): array
    {
        $order = array_flip(ProductClasses::STANDINGS);

        return $file->classifications
            ->map(static fn (ProductClassification $class): array => [
                'id' => (int) $class->id,
                ...self::classed($class),
                'effective_from' => $class->effective_from?->toDateString(),
                'effective_to' => $class->effective_to?->toDateString(),
                'standing' => ProductClasses::standingOf($class, $asOf),
                'replaced_by_id' => $class->replaced_by_id === null ? null : (int) $class->replaced_by_id,
                'taken_back_because' => $class->set_aside_because,
                'recorded_at' => $class->recorded_at?->toIso8601String(),
            ])
            ->sortBy(static fn (array $row): array => [$order[$row['standing']], mb_strtolower($row['scheme']), -$row['id']])
            ->values()->all();
    }

    /** @return array{scheme: string, code: string, source_version_id: int, source: string|null, source_url: string|null} */
    private static function classed(ProductClassification $class): array
    {
        return [
            'scheme' => $class->scheme,
            'code' => $class->code,
            'source_version_id' => (int) $class->legal_source_version_id,
            'source' => $class->sourceVersion?->source?->name,
            'source_url' => $class->sourceVersion?->source?->url,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function restrictions(ProductComplianceProfile $file, CarbonImmutable $asOf): array
    {
        $file->importRestrictions->loadMissing('ruleVersion.rule');

        return $file->importRestrictions
            ->filter(fn (ProductImportRestriction $row): bool => $row->effective_to === null
                || ! $asOf->startOfDay()->gt(CarbonImmutable::parse((string) $row->effective_to)))
            ->sortBy('id')
            ->values()
            ->map(static fn (ProductImportRestriction $row): array => [
                'id' => (int) $row->id,
                'kind' => $row->kind,
                'summary' => $row->summary,
                'summary_ar' => $row->summary_ar,
                'quota_quantity' => $row->quota_quantity === null ? null : (string) $row->quota_quantity,
                'quota_unit' => $row->quota_unit,
                'effective_from' => $row->effective_from?->toDateString(),
                'effective_to' => $row->effective_to?->toDateString(),
                'in_force' => $row->isInForceOn($asOf),
                'rule_version_id' => (int) $row->legal_rule_version_id,
                'rule_title' => $row->ruleVersion?->rule?->title,
                'rule_title_ar' => $row->ruleVersion?->rule?->title_ar,
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    public static function record(
        ProductComplianceRecord $record,
        ProductComplianceProfile $file,
        CarbonImmutable $asOf,
        bool $parties,
        DocumentDisclosure $documents,
    ): array {
        return [
            'id' => (int) $record->id,
            'kind' => $record->kind,
            'status' => $record->status,
            'in_force' => $record->isInForceOn($asOf),
            'number' => $record->number,
            'authority_id' => $record->authority_id === null ? null : (int) $record->authority_id,
            'authority' => $record->authority?->name,
            'authority_ar' => $record->authority?->name_ar,
            'holder_name' => $record->holder_name === null || $parties ? $record->holder_name : LegalFactKey::MASK,
            'standard_reference' => $record->standard_reference,
            'submitted_on' => $record->submitted_on?->toDateString(),
            'decided_on' => $record->decided_on?->toDateString(),
            'effective_from' => $record->effective_from?->toDateString(),
            'expires_on' => $record->expires_on?->toDateString(),
            'granted_for_formulation_id' => $record->granted_for_formulation_id === null ? null : (int) $record->granted_for_formulation_id,
            'granted_for_formulation_version' => $record->granted_for_formulation_version === null ? null : (int) $record->granted_for_formulation_version,
            'granted_for_label_version' => $record->granted_for_label_version === null ? null : (int) $record->granted_for_label_version,
            'matches_the_current_version' => $record->versionBindingAgainst($file),
            'document_reference' => $record->document_reference,
            'document' => self::document($record->document, $documents),
            'notes' => $record->notes,
        ];
    }

    /** @return array<string, mixed> */
    public static function heldRole(ProductMarketParty $held, CarbonImmutable $asOf, bool $parties, DocumentDisclosure $documents): array
    {
        return [
            'id' => (int) $held->id,
            'role' => $held->role,
            'in_force' => $held->isInForceOn($asOf),
            'effective_from' => $held->effective_from?->toDateString(),
            'effective_to' => $held->effective_to?->toDateString(),
            'party' => $held->party === null ? null : self::party($held->party, $parties),
            'site' => $held->site === null ? null : self::site($held->site, $parties),
            'document' => self::document($held->document, $documents),
        ];
    }

    /** @return array<string, mixed> */
    public static function party(ProductParty $party, bool $shown): array
    {
        return [
            'id' => (int) $party->id,
            'name' => $shown ? $party->name : LegalFactKey::MASK,
            'country_code' => $party->country_code,
            'registration_number' => $party->registration_number === null || $shown
                ? $party->registration_number
                : LegalFactKey::MASK,
            'withheld' => ! $shown,
        ];
    }

    /** @return array<string, mixed> */
    public static function site(ProductSite $site, bool $shown): array
    {
        return [
            'id' => (int) $site->id,
            'product_party_id' => (int) $site->product_party_id,
            // A factory's name and address name whose factory it is.
            'name' => $shown ? $site->name : LegalFactKey::MASK,
            'address' => $site->address === null || $shown ? $site->address : LegalFactKey::MASK,
            'country_code' => $site->country_code,
            'withheld' => ! $shown,
        ];
    }

    /** @return array<string, mixed> */
    public static function certificate(ProductSiteCertificate $certificate, CarbonImmutable $asOf, DocumentDisclosure $documents): array
    {
        return [
            'id' => (int) $certificate->id,
            'product_site_id' => (int) $certificate->product_site_id,
            'kind' => $certificate->kind,
            'standard_reference' => $certificate->standard_reference,
            'number' => $certificate->number,
            'issued_by' => $certificate->issued_by,
            'scope' => $certificate->scope,
            'issued_on' => $certificate->issued_on?->toDateString(),
            'expires_on' => $certificate->expires_on?->toDateString(),
            'withdrawn_on' => $certificate->withdrawn_on?->toDateString(),
            'in_force' => $certificate->isInForceOn($asOf),
            'document' => self::document($certificate->document, $documents),
        ];
    }

    /** @return array<string, mixed> */
    public static function formulation(ProductFormulation $formulation): array
    {
        /** @var Collection<int, ProductFormulationIngredient> $ingredients */
        $ingredients = $formulation->ingredients;

        return [
            'id' => (int) $formulation->id,
            'version' => (int) $formulation->version,
            'reason' => $formulation->reason,
            'recorded_at' => $formulation->created_at?->toIso8601String(),
            'legal_document_id' => $formulation->document === null ? null : (int) $formulation->document->id,
            'ingredients' => $ingredients->sortBy('position')->values()->map(static fn (ProductFormulationIngredient $row): array => [
                'name' => $row->name,
                'identifier' => $row->identifier,
                'purpose' => $row->purpose,
                // Null is not nought: nobody has said how much of it there is.
                'percentage' => $row->percentage === null ? null : (string) $row->percentage,
            ])->all(),
        ];
    }

    /**
     * A paper this row points at, in as few words as a link needs.
     *
     * @return array{id: int, title: string, title_ar: string, masked: bool}|null
     */
    public static function document(?LegalDocument $document, DocumentDisclosure $documents): ?array
    {
        if ($document === null) {
            return null;
        }

        $words = $documents->showsWordsOf($document);

        return [
            'id' => (int) $document->id,
            'title' => $words ? (string) $document->title : DocumentDisclosure::MASK,
            'title_ar' => $words ? (string) $document->title_ar : DocumentDisclosure::MASK,
            'masked' => ! $words,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function explained(array $row): array
    {
        return [
            ...$row,
            ...self::finding((string) $row['finding']),
            'gaps' => RecordQuestion::explain($row['gaps']),
        ];
    }

    /** @return array{finding: string, finding_text: string, finding_text_ar: string} */
    private static function finding(string $key): array
    {
        return [
            'finding' => $key,
            'finding_text' => (string) __('legal_products.findings.'.$key, [], 'en'),
            'finding_text_ar' => (string) __('legal_products.findings.'.$key, [], 'ar'),
        ];
    }
}

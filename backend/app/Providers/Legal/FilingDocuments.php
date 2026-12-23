<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\MissingPermission;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Filings\FilingChecks;
use App\Domain\Legal\Filings\FilingContent;
use App\Domain\Legal\Filings\FilingContents;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Filings\FilingLine;
use App\Domain\Legal\Filings\FilingRegister;
use App\Domain\Legal\Filings\FilingSheet;
use App\Domain\Legal\Filings\FilingWords;
use App\Domain\Legal\Filings\InstanceFacts;
use App\Domain\Legal\Filings\TaxonomyValidator;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\Files\ReportShape;
use App\Domain\Reporting\Files\XbrlFact;
use App\Domain\Reporting\Files\XbrlFacts;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\CalculationArtifacts;
use App\Models\CalculationArtifact;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalTaxonomy;
use App\Models\ReportExport;
use App\Models\User;
use Generator;
use Illuminate\Support\Facades\DB;

/**
 * Makes the document of a filing, through the one export lifecycle, and keeps it.
 *
 * Every one is a draft. What an authority later says about it is recorded beside it and changes
 * none of its bytes. Making another sends the filing back to a draft, because whatever was reviewed
 * or approved was the one before.
 *
 * Composed here because it hands the legal module's lines to the reporting module's writer, and
 * neither may import the other.
 */
final class FilingDocuments
{
    public const MADE = 'legal.filing_document_made';

    public const DOWNLOADED = 'legal.filing_document_downloaded';

    private const KIND = 'legal_filing';

    public function __construct(
        private readonly FilingContents $contents,
        private readonly FilingFigures $figures,
        private readonly FilingRegister $register,
        private readonly TaxonomyValidator $validator,
        private readonly CalculationArtifacts $calculations,
        private readonly ReportRunner $runner,
        private readonly AuditLogger $audit,
    ) {}

    /** @return list<string> */
    public static function formats(): array
    {
        return [...ReportDefinition::DATA_FORMATS, ...ReportDefinition::TAXONOMY_FORMATS];
    }

    /** Whether this reader may be shown what a filing says. */
    public function mayRead(FilingContent $content, User $reader): bool
    {
        return ReportPackages::mayBeRead(ReportPackages::FILING, $reader, $this->figures->reportsBehind($content->figures()));
    }

    /** The first permission they lack for that, so that whatever is withheld can say what it needs. */
    public function whatReadingLacks(FilingContent $content, User $reader): ?string
    {
        return ReportPackages::whatReadingLacks(ReportPackages::FILING, $reader, $this->figures->reportsBehind($content->figures()));
    }

    /** And the first they lack for a file of it, which takes more than being shown it. */
    public function whatAFileLacks(LegalFiling $filing, User $reader, ?LegalTaxonomy $taxonomy = null): ?string
    {
        return ReportPackages::whatIsMissing(ReportPackages::FILING, $reader, $this->carriedBy($filing, FilingContents::figuresNamed($filing), $taxonomy));
    }

    /**
     * What a document of it carries: the reports of its figures, and the numbers tax authorities gave the
     * entity where it names one.
     *
     * @param  list<string>  $figures
     * @return list<string>
     */
    private function carriedBy(LegalFiling $filing, array $figures, ?LegalTaxonomy $taxonomy): array
    {
        return [...$this->figures->reportsBehind($figures), ...(FilingContents::namesATaxNumber($filing, $taxonomy) ? [ReportPackages::TAX_NUMBERS] : [])];
    }

    /**
     * Whatever stops a document from being made and is known before any figure is worked out.
     *
     * @return list<string>
     */
    public function problemsMaking(LegalFiling $filing, string $format, ?LegalTaxonomy $taxonomy, User $by): array
    {
        $behind = $this->carriedBy($filing, FilingContents::figuresNamed($filing), $taxonomy);

        return array_values(array_filter([
            $filing->isFiled() ? 'already_filed' : null,
            in_array($format, self::formats(), true) ? null : 'format_unknown',
            ReportPackages::permits(ReportPackages::FILING, $by, $behind) ? null : 'not_permitted',
            ...match (true) {
                ! in_array($format, ReportDefinition::TAXONOMY_FORMATS, true) => [],
                $taxonomy === null => ['taxonomy_not_named'],
                default => FilingWords::whyNotUsable($taxonomy, (int) $filing->authority_id, $filing->period_to->toDateString()),
            },
        ]));
    }

    /**
     * @return array{0: ?LegalFilingArtifact, 1: list<array{code: string, message: string, message_ar: string}>}
     */
    public function make(LegalFiling $filing, string $format, ?LegalTaxonomy $taxonomy, string $locale, User $by): array
    {
        $problems = $this->problemsMaking($filing, $format, $taxonomy, $by);

        if ($problems !== []) {
            $lacks = $this->whatAFileLacks($filing, $by, $taxonomy);

            return [null, array_map(static function (array $one) use ($lacks, $by): array {
                [$en, $ar] = $one['code'] === 'not_permitted' && $lacks !== null ? MissingPermission::said($lacks, $by) : [$one['message'], $one['message_ar']];

                return ['code' => $one['code'], 'message' => $en, 'message_ar' => $ar];
            }, FilingWords::say($problems))];
        }

        $tagged = in_array($format, ReportDefinition::TAXONOMY_FORMATS, true);
        $content = $this->contents->of($filing);
        $refused = FilingSheet::refusals($content);
        $facts = [];
        $leftOut = [];

        if ($refused === [] && $tagged) {
            [$facts, $refused, $leftOut] = InstanceFacts::of($filing, $content, $taxonomy);
            $refused = $refused === [] && $facts === [] ? FilingWords::say(['nothing_to_report']) : $refused;
        }

        if ($refused !== []) {
            return [null, $refused];
        }

        $export = $this->write($filing, $content, $format, $tagged ? $taxonomy : null, $facts, $leftOut, $locale, $by);

        return [$this->keep($filing, $content, $export, $tagged ? $taxonomy : null, $leftOut, $locale, $by), []];
    }

    public function recordDownload(LegalFilingArtifact $document, User $by): void
    {
        $this->audit->log(self::DOWNLOADED, $document, context: [
            'legal_filing_id' => (int) $document->legal_filing_id,
            'format' => (string) $document->format,
            // The hash of what was taken is on that row. The trail masks anything that looks like a key.
            'report_export_id' => (int) $document->report_export_id,
        ], actor: $by, companyId: $document->book()->companyId);
    }

    /**
     * @param  list<array<string, mixed>>  $facts
     * @param  list<array{key: string, label: string, label_ar: string, why: string, why_ar: string}>  $leftOut  the lines a document in a taxonomy does not report
     */
    private function write(
        LegalFiling $filing,
        FilingContent $content,
        string $format,
        ?LegalTaxonomy $taxonomy,
        array $facts,
        array $leftOut,
        string $locale,
        User $by,
    ): ReportExport {
        $arabic = $locale === 'ar';
        $filters = [
            'from' => $filing->period_from->toDateString(),
            'to' => $filing->period_to->toDateString(),
            'companies' => $filing->book()->companyIds(),
            'legal_entity_id' => (int) $filing->legal_entity_id,
            // What a file of no company is kept to.
            ...($filing->book()->isOwn() ? ['legal_entity_ids' => $filing->book()->entityIds()] : []),
            'legal_filing_id' => (int) $filing->id,
            // Whoever loses one of these reports loses the file as well.
            'carries' => $this->carriedBy($filing, $content->figures(), $taxonomy),
        ];

        return $this->runner->runPackage(
            $by,
            ReportPackages::FILING,
            $format,
            $filters,
            ReportMeta::build($filters, $locale, [
                'entity' => $arabic ? ($filing->legalEntity->name_ar ?? $filing->legalEntity->name) : $filing->legalEntity->name,
                'currency' => $content->currency,
                'rules' => PackVersions::named(PackVersions::behind($content->ruleVersionIds)),
                'taxonomy' => $taxonomy === null ? null : $taxonomy->named()[$arabic ? 'ar' : 'en'],
            ]),
            static function () use ($filing, $content, $format, $taxonomy, $facts, $leftOut, $arabic, $locale): array {
                $sheet = FilingSheet::of($filing, $content, $locale, $taxonomy);
                $built = [
                    'title' => $sheet['title'],
                    'class' => ArtifactClass::DRAFT,
                    'headers' => $sheet['headers'],
                    'types' => $sheet['types'],
                    'notes' => [...$sheet['notes'], ...InstanceFacts::said($leftOut, $arabic)],
                    'rows' => self::each($sheet['rows']),
                ];

                if (in_array($format, ['xml', 'json'], true)) {
                    $records = FilingSheet::records($content, $arabic);

                    return [
                        ...$built,
                        'columns' => array_keys($records['columns']),
                        'types' => array_values($records['columns']),
                        'shape' => ReportShape::declared(ReportPackages::FILING, $records['columns']),
                        'rows' => self::each($records['rows']),
                    ];
                }

                return $taxonomy === null ? $built : [...$built, 'facts' => new XbrlFacts(
                    schema: (string) $taxonomy->entry_point,
                    // The column that holds the value, on the form and on the statement alike.
                    column: $sheet['value_column'],
                    facts: array_map(static fn (array $fact): XbrlFact => new XbrlFact(
                        row: $fact['row'],
                        namespace: $fact['namespace'],
                        name: $fact['name'],
                        value: $fact['value'],
                        periodType: $fact['period_type'],
                        from: $fact['from'],
                        to: $fact['to'],
                        scheme: $fact['scheme'],
                        identifier: $fact['identifier'],
                        unit: $fact['unit'],
                        currency: $fact['currency'],
                        decimals: $fact['decimals'],
                        sign: $fact['sign'],
                        members: $fact['members'],
                    ), $facts),
                )];
            },
        );
    }

    /**
     * Record what was made, from what, and what was found when it was checked.
     *
     * @param  list<array{key: string, label: string, label_ar: string, why: string, why_ar: string}>  $leftOut
     */
    private function keep(LegalFiling $filing, FilingContent $content, ReportExport $export, ?LegalTaxonomy $taxonomy, array $leftOut, string $locale, User $by): LegalFilingArtifact
    {
        $this->runner->hold($export, ReportExport::HELD_FOR_FILING);
        $bytes = (string) $export->file()?->contents();

        return DB::transaction(function () use ($filing, $content, $export, $taxonomy, $leftOut, $locale, $by, $bytes): LegalFilingArtifact {
            $document = LegalFilingArtifact::query()->create([
                'legal_filing_id' => $filing->id,
                'legal_entity_id' => $filing->legal_entity_id,
                'company_id' => $filing->company_id,
                'report_export_id' => $export->id,
                'calculation_artifact_id' => $this->figuresOf($filing, $content, $by)->id,
                'kind' => $taxonomy === null ? $content->kind : LegalFilingArtifact::INSTANCE,
                'format' => $export->format,
                'language' => $locale === 'ar' ? 'ar' : 'en',
                'taxonomy_id' => $taxonomy?->id,
                'figures_digest' => $content->digest(),
                'content_sha256' => $export->content_sha256,
                'validation' => [
                    ...($taxonomy === null
                        ? FilingChecks::ofFields($content)
                        : FilingChecks::ofInstance($bytes, (string) $export->format, $taxonomy, $this->validator)),
                    // Whether it was held against something of the authority's own, or something made up to try the software.
                    'invented' => $taxonomy?->isInvented() === true || $filing->form?->isInvented() === true,
                    'left_out' => $leftOut,
                ],
                'made_from' => [
                    'kind' => $content->kind,
                    'form' => $filing->form === null ? null : ['id' => (int) $filing->form->id, 'code' => $filing->form->code, 'version' => $filing->form->version],
                    'taxonomy' => $taxonomy === null ? null : ['id' => (int) $taxonomy->id, 'code' => $taxonomy->code, 'version' => $taxonomy->version],
                    'rule_version_ids' => $content->ruleVersionIds,
                    'figures' => $content->figures(),
                    'carries' => $export->filters['carries'] ?? [],
                ],
                'created_by' => $by->id,
            ]);

            $this->audit->log(self::MADE, $filing, [
                'document_id' => (int) $document->id,
                'format' => (string) $document->format,
                'outcome' => $document->validation['outcome'] ?? null,
            ], actor: $by, companyId: $filing->book()->companyId);

            $filing->forceFill(['prepared_by' => $filing->preparers($by)])->save();
            $this->register->sendBack($filing, $by, 'document_made');

            return $document->load(['export', 'taxonomy']);
        });
    }

    /** The lines as they are now, kept where every other figure somebody relied on is kept. */
    private function figuresOf(LegalFiling $filing, FilingContent $content, User $by): CalculationArtifact
    {
        return $this->calculations->keep(
            kind: self::KIND,
            book: $filing->book(),
            subject: self::KIND.':'.$filing->id,
            metricIds: $content->figures(),
            scope: $content->digest(),
            engineVersion: MetricRegistry::version(),
            rulePackVersions: array_map(static fn (array $pack): array => [
                'pack' => $pack['pack'], 'version' => $pack['version'], 'rule_version_ids' => $pack['rule_version_ids'],
            ], PackVersions::behind($content->ruleVersionIds)),
            asOf: null,
            payload: ['lines' => array_map(static fn (FilingLine $line): array => $line->toArray(), $content->lines), 'currency' => $content->currency],
            inputs: ['company_id' => $filing->book()->companyId, 'legal_entity_id' => (int) $filing->legal_entity_id, 'form_definition_id' => $filing->form_definition_id],
            by: $by,
        );
    }

    /**
     * @param  list<list<?string>>  $rows
     * @return Generator<int, list<?string>>
     */
    private static function each(array $rows): Generator
    {
        yield from $rows;
    }
}

<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\MissingPermission;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Filings\FilingChecks;
use App\Domain\Legal\Filings\FilingContent;
use App\Domain\Legal\Filings\FilingContents;
use App\Domain\Legal\Filings\FilingFacts;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Filings\FilingHeld;
use App\Domain\Legal\Filings\FilingLine;
use App\Domain\Legal\Filings\FilingRegister;
use App\Domain\Legal\Filings\FilingSheet;
use App\Domain\Legal\Filings\FilingWords;
use App\Domain\Legal\Filings\InstanceFacts;
use App\Domain\Legal\Filings\TaxonomyValidator;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\Files\LaidOut;
use App\Domain\Reporting\Files\ReportShape;
use App\Domain\Reporting\Files\XbrlFact;
use App\Domain\Reporting\Files\XbrlFacts;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\CalculationArtifacts;
use App\Domain\Support\PeriodName;
use App\Models\CalculationArtifact;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFormLayout;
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
 *
 * What a document is written in is the authority's, and is a taxonomy, or a layout of its own, or neither
 * where the document is a table to be read.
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

    /** The formats a person chooses among. An authority's own layout is in one format and says which. @return list<string> */
    public static function formats(): array
    {
        return [...ReportDefinition::DATA_FORMATS, ...ReportDefinition::TAXONOMY_FORMATS];
    }

    /**
     * What somebody asks a document to be written in, and in which format: the one they name, or the one
     * the authority's layout is in.
     *
     * @return array{0: LegalTaxonomy|LegalFormLayout|null, 1: string, 2: list<string>}
     */
    public static function asked(?string $format, ?int $taxonomyId, ?int $layoutId): array
    {
        if ($taxonomyId !== null && $layoutId !== null) {
            return [null, (string) $format, ['layout_and_taxonomy']];
        }

        $writtenIn = match (true) {
            $taxonomyId !== null => LegalTaxonomy::query()->find($taxonomyId),
            $layoutId !== null => LegalFormLayout::query()->find($layoutId),
            default => null,
        };

        if ($writtenIn === null && ($taxonomyId ?? $layoutId) !== null) {
            return [null, (string) $format, [$taxonomyId === null ? 'unknown:layout' : 'unknown:taxonomy']];
        }

        return [$writtenIn, $format ?? ($writtenIn instanceof LegalFormLayout ? $writtenIn->format() : ''), []];
    }

    /** Whether this reader may be shown what a filing says. */
    public function mayRead(FilingContent $content, User $reader): bool
    {
        return $this->figures->mayReadAFiling($reader, $content->figures());
    }

    /** The first permission they lack for that, so that whatever is withheld can say what it needs. */
    public function whatReadingLacks(FilingContent $content, User $reader): ?string
    {
        return ReportPackages::whatReadingLacks(ReportPackages::FILING, $reader, $this->figures->reportsBehind($content->figures()));
    }

    /** And the first they lack for a file of it, which takes more than being shown it. */
    public function whatAFileLacks(LegalFiling $filing, User $reader, LegalTaxonomy|LegalFormLayout|null $writtenIn = null): ?string
    {
        return ReportPackages::whatIsMissing(ReportPackages::FILING, $reader, $this->carriedBy($filing, FilingContents::figuresNamed($filing), $writtenIn));
    }

    /**
     * What a document of it carries: the reports of its figures, and the numbers tax authorities gave the
     * entity where it names one.
     *
     * @param  list<string>  $figures
     * @return list<string>
     */
    private function carriedBy(LegalFiling $filing, array $figures, LegalTaxonomy|LegalFormLayout|null $writtenIn): array
    {
        return [...$this->figures->reportsBehind($figures), ...(FilingContents::namesATaxNumber($filing, $writtenIn) ? [ReportPackages::TAX_NUMBERS] : [])];
    }

    /**
     * Whatever stops a document from being made and is known before any figure is worked out.
     *
     * @return list<string>
     */
    public function problemsMaking(LegalFiling $filing, string $format, LegalTaxonomy|LegalFormLayout|null $writtenIn, User $by): array
    {
        $behind = $this->carriedBy($filing, FilingContents::figuresNamed($filing), $writtenIn);
        $laidOut = $writtenIn instanceof LegalFormLayout;

        return array_values(array_filter([
            $filing->isFiled() ? 'already_filed' : null,
            in_array($format, $laidOut ? [$writtenIn->format()] : self::formats(), true) ? null : 'format_unknown',
            ReportPackages::permits(ReportPackages::FILING, $by, $behind) ? null : 'not_permitted',
            $laidOut && (int) $writtenIn->form_definition_id !== (int) $filing->form_definition_id ? 'layout_of_another_form' : null,
            ...match (true) {
                ! $laidOut && ! in_array($format, ReportDefinition::TAXONOMY_FORMATS, true) => [],
                $writtenIn === null => ['taxonomy_not_named'],
                default => FilingWords::whyNotUsable($writtenIn, (int) $filing->authority_id, $filing->period_to->toDateString()),
            },
        ]));
    }

    /**
     * @return array{0: ?LegalFilingArtifact, 1: list<array{code: string, message: string, message_ar: string}>}
     */
    public function make(LegalFiling $filing, string $format, LegalTaxonomy|LegalFormLayout|null $writtenIn, string $locale, User $by): array
    {
        $problems = $this->problemsMaking($filing, $format, $writtenIn, $by);

        if ($problems !== []) {
            $lacks = $this->whatAFileLacks($filing, $by, $writtenIn);

            return [null, array_map(static function (array $one) use ($lacks, $by): array {
                [$en, $ar] = $one['code'] === 'not_permitted' && $lacks !== null ? MissingPermission::said($lacks, $by) : [$one['message'], $one['message_ar']];

                return ['code' => $one['code'], 'message' => $en, 'message_ar' => $ar];
            }, FilingWords::say($problems))];
        }

        // A table is written in neither, whatever was named with it.
        $writtenIn = $writtenIn instanceof LegalFormLayout || in_array($format, ReportDefinition::TAXONOMY_FORMATS, true) ? $writtenIn : null;
        $content = $this->contents->of($filing);
        $refused = FilingSheet::refusals($content);
        $told = [];
        $leftOut = [];

        if ($refused === [] && $writtenIn instanceof LegalTaxonomy) {
            [$told, $refused, $leftOut] = InstanceFacts::of($filing, $content, $writtenIn);
            $refused = $refused === [] && $told === [] ? FilingWords::say(['nothing_to_report']) : $refused;
        }

        if ($refused === [] && $writtenIn instanceof LegalFormLayout) {
            [$told, $stopping, $leftOut] = LaidOutFilings::of($writtenIn, $content, static fn (string $fact): ?string => FilingFacts::value($fact, $filing));
            $refused = FilingWords::say($stopping);
        }

        if ($refused !== []) {
            return [null, $refused];
        }

        $export = $this->write($filing, $content, $format, $writtenIn, $told, $leftOut, $locale, $by);

        $document = $this->keep($filing, $content, $export, $writtenIn, $leftOut, $locale, $by);

        return $document === null ? [null, FilingWords::say(['already_filed'])] : [$document, []];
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
     * @param  list<array<string, mixed>>|LaidOut  $told  the facts a taxonomy is told, or the file as the authority lays it out
     * @param  list<array{key: string, label: string, label_ar: string, why: string, why_ar: string}>  $leftOut  the lines such a document does not report
     */
    private function write(
        LegalFiling $filing,
        FilingContent $content,
        string $format,
        LegalTaxonomy|LegalFormLayout|null $writtenIn,
        array|LaidOut $told,
        array $leftOut,
        string $locale,
        User $by,
    ): ReportExport {
        $arabic = $locale === 'ar';
        $taxonomy = $writtenIn instanceof LegalTaxonomy ? $writtenIn : null;
        $filters = [
            'from' => $filing->period_from->toDateString(),
            'to' => $filing->period_to->toDateString(),
            'companies' => $filing->book()->companyIds(),
            'legal_entity_id' => (int) $filing->legal_entity_id,
            // What a file of no company is kept to.
            ...($filing->book()->isOwn() ? ['legal_entity_ids' => $filing->book()->entityIds()] : []),
            'legal_filing_id' => (int) $filing->id,
            // Whoever loses one of these reports loses the file as well.
            'carries' => $this->carriedBy($filing, $content->figures(), $writtenIn),
            // Its layout says which characters it is in, and whoever sends the file on says nothing about them.
            ...($writtenIn instanceof LegalFormLayout ? ['layout_id' => (int) $writtenIn->id] : []),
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
            static function () use ($filing, $content, $format, $writtenIn, $taxonomy, $told, $leftOut, $arabic, $locale): array {
                $sheet = FilingSheet::of($filing, $content, $locale, $taxonomy);
                $built = [
                    'title' => $sheet['title'],
                    'class' => ArtifactClass::DRAFT,
                    'headers' => $sheet['headers'],
                    // What each column is: a sheet of paper puts the parts under their names and groups the sums by it.
                    ...($format === 'pdf' ? ['columns' => $sheet['columns']] : []),
                    'types' => $sheet['types'],
                    'notes' => [...$sheet['notes'], ...($writtenIn instanceof LegalFormLayout ? [self::laidOutAs($writtenIn, $arabic)] : []), ...InstanceFacts::said($leftOut, $arabic)],
                    'rows' => self::each($sheet['rows']),
                ];

                if ($told instanceof LaidOut) {
                    return [...$built, 'layout' => $told];
                }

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
                    ), $told),
                )];
            },
        );
    }

    private static function laidOutAs(LegalFormLayout $layout, bool $arabic): string
    {
        return $arabic
            ? 'تنسيق الملف: '.$layout->named()['ar'].'، كما وُصف هنا من '.PeriodName::dayOrWords((string) $layout->published_at, 'ar')
            : 'Layout of the file: '.$layout->named()['en'].', as described here from '.PeriodName::dayOrWords((string) $layout->published_at, 'en');
    }

    /**
     * Record what was made, from what, and what was found when it was checked. Null where it has been handed in since.
     *
     * @param  list<array{key: string, label: string, label_ar: string, why: string, why_ar: string}>  $leftOut
     */
    private function keep(LegalFiling $filing, FilingContent $content, ReportExport $export, LegalTaxonomy|LegalFormLayout|null $writtenIn, array $leftOut, string $locale, User $by): ?LegalFilingArtifact
    {
        $bytes = (string) $export->file()?->contents();
        $taxonomy = $writtenIn instanceof LegalTaxonomy ? $writtenIn : null;
        $layout = $writtenIn instanceof LegalFormLayout ? $writtenIn : null;

        return DB::transaction(function () use ($filing, $content, $export, $taxonomy, $layout, $leftOut, $locale, $by, $bytes): ?LegalFilingArtifact {
            FilingHeld::now($filing);

            // Handed in while the file was being written. What was handed in stays the last word on it.
            if ($filing->isFiled()) {
                return null;
            }

            $this->runner->hold($export, ReportExport::HELD_FOR_FILING);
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
                'layout_id' => $layout?->id,
                'figures_digest' => $content->digest(),
                'content_sha256' => $export->content_sha256,
                'validation' => [
                    ...match (true) {
                        $taxonomy !== null => FilingChecks::ofInstance($bytes, (string) $export->format, $taxonomy, $this->validator),
                        $layout !== null => FilingChecks::ofLayout($content, $bytes, $layout),
                        default => FilingChecks::ofFields($content),
                    },
                    // Whether it was held against something of the authority's own, or something made up to try the software.
                    'invented' => $taxonomy?->isInvented() === true || $layout?->isInvented() === true || $filing->form?->isInvented() === true,
                    'left_out' => $leftOut,
                ],
                'made_from' => [
                    'kind' => $content->kind,
                    'form' => $filing->form === null ? null : ['id' => (int) $filing->form->id, 'code' => $filing->form->code, 'version' => $filing->form->version],
                    'taxonomy' => $taxonomy === null ? null : ['id' => (int) $taxonomy->id, 'code' => $taxonomy->code, 'version' => $taxonomy->version],
                    'layout' => $layout === null ? null : ['id' => (int) $layout->id, 'code' => $layout->code, 'version' => $layout->version],
                    'rule_version_ids' => $content->ruleVersionIds,
                    'figures' => $content->figures(),
                    // What is on record and stands beside the lines, so that a later correction of it is noticed.
                    'beside' => FilingContents::besideTheLines($filing, $taxonomy ?? $layout),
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

            return $document->load(['export', 'taxonomy', 'layout']);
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

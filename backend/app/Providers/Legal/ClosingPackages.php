<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\ClosingSnapshot;
use App\Domain\Legal\Closing\FiscalAnchor;
use App\Domain\Legal\Closing\GovernanceFacts;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\ReportExecutor;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\CalculationArtifacts;
use App\Domain\Support\PeriodName;
use App\Models\Approval;
use App\Models\CalculationArtifact;
use App\Models\ClosingPackage;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use Generator;
use LogicException;

/**
 * The evidence package of a close and the annual report of a year, through the one export lifecycle.
 *
 * A package of a signed period is written from the figures that were signed and from no others, and is
 * kept. One made before that is written from the figures as they are, says that nobody has signed
 * them, and goes when any other export goes.
 *
 * Composed here because it hands the closing module's snapshot to the reporting module's writer, and
 * neither may import the other.
 */
final class ClosingPackages
{
    public const KINDS = [ReportPackages::AUDIT, ReportPackages::ANNUAL];

    public const DOWNLOADED = 'legal.closing_package_downloaded';

    public function __construct(
        private readonly ClosingReadiness $readiness,
        private readonly ClosingSnapshot $snapshots,
        private readonly CalculationArtifacts $artifacts,
        private readonly GovernanceFacts $governance,
        private readonly ReportExecutor $executor,
        private readonly ReportRunner $runner,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * What stops this reader from making one, or nothing.
     *
     * @return list<string>
     */
    public static function problemsMaking(ClosingPeriod $period, string $kind, User $by): array
    {
        return match (true) {
            ! in_array($kind, self::KINDS, true) => ['unknown:kind'],
            ! ReportPackages::permits($kind, $by) => ['not_permitted'],
            // Half a year's statements under the name of an annual report would be neither.
            $kind === ReportPackages::ANNUAL && $period->scope !== ClosingScope::YEAR => ['not_a_year'],
            default => [],
        };
    }

    /** @return array{0: ClosingPackage|null, 1: list<string>} */
    public function make(ClosingPeriod $period, string $kind, User $by, string $locale): array
    {
        $problems = self::problemsMaking($period, $kind, $by);

        if ($problems !== []) {
            return [null, $problems];
        }

        $readiness = $this->readiness->for($period);
        $signature = $this->signatureOn($readiness);
        $snapshot = $signature === null
            ? $this->snapshots->take($period, $readiness, $by)
            : $this->artifacts->holding((int) $period->company_id, BooksSnapshot::subject($period), (string) $signature['figures_digest']);

        if ($snapshot === null) {
            throw new LogicException('The figures this close was approved on are not in storage.');
        }

        $export = $this->write($period, $kind, $by, $locale, $snapshot, $readiness['approval']['chain'], $signature);

        if ($signature !== null) {
            $this->runner->hold($export, ReportExport::HELD_FOR_CLOSING);
        }

        return [ClosingPackage::query()->create([
            'company_id' => $period->company_id,
            'closing_period_id' => $period->id,
            'kind' => $kind,
            'language' => $locale === 'ar' ? 'ar' : 'en',
            'report_export_id' => $export->id,
            'calculation_artifact_id' => $snapshot->id,
            'source_fingerprint' => $readiness['source_fingerprint'],
            'approval_id' => $signature['id'] ?? null,
            'content_digest' => $export->validation['content_digest'],
            'created_by' => $by->id,
        ])->load(['export', 'maker']), []];
    }

    /**
     * Whether what a package says is still what the period says, and if not, why not.
     *
     * A package that no longer stands is kept and can still be opened. It is what was handed over.
     *
     * @return array{en: string, ar: string}|null null while it stands
     */
    public function overtaken(ClosingPackage $package, ClosingPeriod $period, string $stateNow): ?array
    {
        if ($package->source_fingerprint === $stateNow
            && ($package->approval === null || $package->approval->status === Approval::APPROVED)) {
            return null;
        }

        if ($period->reopened_at !== null && $period->reopened_at->greaterThan($package->created_at)) {
            return [
                'en' => 'The period was opened again after this was made.',
                'ar' => 'أُعيد فتح الفترة بعد إعداد هذه الحزمة.',
            ];
        }

        return [
            'en' => 'The books or the checklist changed after this was made.',
            'ar' => 'تغيّرت الدفاتر أو قائمة الإقفال بعد إعداد هذه الحزمة.',
        ];
    }

    public function recordDownload(ClosingPackage $package, User $by): void
    {
        $this->audit->log(self::DOWNLOADED, $package, context: [
            'closing_period_id' => (int) $package->closing_period_id,
            'kind' => (string) $package->kind,
            // The hash of what was taken is on that row. The trail masks anything that looks like a key.
            'report_export_id' => (int) $package->report_export_id,
        ], actor: $by, companyId: (int) $package->company_id);
    }

    /**
     * The final approval, when there is one and it covers the period as it is.
     *
     * @param  array<string, mixed>  $readiness
     * @return array<string, mixed>|null
     */
    private function signatureOn(array $readiness): ?array
    {
        $standing = $readiness['approval']['standing'];

        return ($standing['operation'] ?? null) === ClosingApproval::APPROVE ? $standing : null;
    }

    /**
     * @param  list<array<string, mixed>>  $chain
     * @param  array<string, mixed>|null  $signature
     */
    private function write(
        ClosingPeriod $period,
        string $kind,
        User $by,
        string $locale,
        CalculationArtifact $snapshot,
        array $chain,
        ?array $signature,
    ): ReportExport {
        $answer = $snapshot->answer();
        $company = Company::query()->findOrFail($period->company_id);
        $entityId = FiscalAnchor::legalEntityIdFor($company);
        $entity = $entityId === null ? null : LegalEntity::query()->find($entityId);
        $arabic = $locale === 'ar';
        // Its other half is the statements, so somebody who may not take these along still gets the report,
        // without them, and it says so.
        $lacks = $kind !== ReportPackages::ANNUAL || $entity === null ? null : $by->firstMissing(Permissions::filesNeed([Permissions::TAX_VIEW_REGISTRATIONS]));
        $taxNumbers = $kind === ReportPackages::ANNUAL && $entity !== null && $lacks === null;
        $filters = [
            'from' => $answer['period']['from'],
            'to' => $answer['period']['to'],
            'companies' => [(int) $company->id],
            'closing_period_id' => (int) $period->id,
            ...($entityId === null ? [] : ['legal_entity_id' => $entityId]),
            ...($taxNumbers ? ['carries' => [ReportPackages::TAX_NUMBERS]] : []),
        ];

        return $this->runner->runPackage(
            $by,
            $kind,
            ReportDefinition::PACKAGE_FORMAT,
            $filters,
            ReportMeta::build($filters, $locale, [
                'entity' => $arabic ? ($entity?->name_ar ?? $entity?->name) : $entity?->name,
                'currency' => $answer['statements']['balance_sheet']['currency'] ?? null,
                'rules' => PackVersions::named($answer['rules']),
            ]),
            function () use ($kind, $snapshot, $answer, $chain, $signature, $entity, $company, $arabic, $locale, $taxNumbers, $lacks): array {
                $tables = new ClosingPackageTables($this->executor, $snapshot, $arabic);
                $label = ReportPackages::label($kind)[$arabic ? 'ar' : 'en'];

                return [
                    'title' => $label.': '.$company->displayName().($arabic ? '، ' : ', ')
                        .PeriodName::between($answer['period']['from'], $answer['period']['to'], $locale),
                    'class' => $kind === ReportPackages::ANNUAL ? ArtifactClass::ACCOUNTING_STATEMENT : ArtifactClass::WORKPAPER,
                    'notes' => [
                        ...$this->statedOnEveryFile($signature, $arabic),
                        ...($lacks === null ? [] : [MissingPermission::leftOut($lacks, 'tax_numbers_left_out')[$arabic ? 1 : 0]]),
                    ],
                    'rows' => self::each($kind === ReportPackages::ANNUAL
                        ? $tables->annual($entity === null ? null : $this->governance->of($entity, $answer['period']['from'], $answer['period']['to'], $taxNumbers))
                        : $tables->audit($chain)),
                    'manifest' => [
                        'kind' => $kind,
                        'company' => $answer['company'],
                        'period' => $answer['period'],
                        'made_from' => [
                            'figures' => $snapshot->payload_digest,
                            'books_read_at' => $answer['books_read_at'],
                            'definitions' => $snapshot->engine_version,
                            'rule_packs' => $snapshot->rule_pack_versions,
                        ],
                        'approval' => $signature === null ? null : array_intersect_key($signature, array_flip([
                            'id', 'decided_by', 'decided_at', 'qualification', 'figures_digest',
                        ])),
                        'disclaimer' => ClosingReadiness::disclaimer(),
                    ],
                ];
            },
        );
    }

    /**
     * In both languages whichever the package is in, because it may be handed to somebody who reads
     * only the other one.
     *
     * @param  array<string, mixed>|null  $signature
     * @return list<string>
     */
    private function statedOnEveryFile(?array $signature, bool $arabic): array
    {
        $disclaimer = ClosingReadiness::disclaimer();

        return [
            ...($signature !== null ? [] : [$arabic
                ? 'لم يعتمد أحد هذه الأرقام بعد.'
                : 'Nobody has approved these figures yet.']),
            $disclaimer[$arabic ? 'ar' : 'en'],
            $disclaimer[$arabic ? 'en' : 'ar'],
        ];
    }

    /**
     * @param  list<BundledTable>  $tables
     * @return Generator<int, BundledTable>
     */
    private static function each(array $tables): Generator
    {
        yield from $tables;
    }
}

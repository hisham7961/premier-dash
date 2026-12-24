<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\ClosingSnapshot;
use App\Domain\Legal\Closing\ClosingVersions;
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
use App\Domain\Support\PeriodName;
use App\Models\CalculationArtifact;
use App\Models\ClosingPackage;
use App\Models\ClosingPeriod;
use App\Models\ClosingVersion;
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
 * them, and goes when any other export goes. A version of the period that no longer stands can still
 * be put together as it was signed, and says that it no longer stands.
 *
 * Composed here because it hands the closing module's snapshot to the reporting module's writer, and
 * neither may import the other.
 */
final class ClosingPackages
{
    public const KINDS = [ReportPackages::AUDIT, ReportPackages::ANNUAL];

    public const DOWNLOADED = 'legal.closing_package_downloaded';

    /** What became of the period after a package was made from a version of it: English, then Arabic. */
    private const SINCE = [
        ClosingVersion::REOPENED => ['The period was opened again after this was made.', 'أُعيد فتح الفترة بعد إعداد هذه الحزمة.'],
        ClosingVersion::APPROVAL_TAKEN_BACK => ['An approval of the period was taken back after this was made.', 'سُحب أحد اعتمادات الفترة بعد إعداد هذه الحزمة.'],
        ClosingVersion::EXCEPTION_ENDED => ['Something the period was closed without is no longer accepted as missing.', 'أُقفلت الفترة مع نقص لم يعد مقبولاً.'],
        ClosingVersion::FIGURES_MOVED => ['The books or the checklist changed after this was made.', 'تغيّرت الدفاتر أو قائمة الإقفال بعد إعداد هذه الحزمة.'],
    ];

    public function __construct(
        private readonly ClosingReadiness $readiness,
        private readonly ClosingSnapshot $snapshots,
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
            ! ReportPackages::permits($kind, $by), self::whatTheBooksLack($period, $by) !== null => ['not_permitted'],
            // Half a year's statements under the name of an annual report would be neither.
            $kind === ReportPackages::ANNUAL && $period->scope !== ClosingScope::YEAR => ['not_a_year'],
            default => [],
        };
    }

    /**
     * What somebody lacks for the figures of a company whose books are kept here, beside what a package asks
     * for of every company: it carries the statements of those books, with every account in them.
     */
    public static function whatTheBooksLack(ClosingPeriod $period, User $by): ?string
    {
        $entity = $period->legalEntity;

        if ($period->book()->companyId !== null || $entity === null) {
            return null;
        }

        $needs = [
            Permissions::BOOKS_VIEW_STATEMENTS, Permissions::BOOKS_EXPORT,
            ...AccountsClosed::areUsed($entity, null, $period->period_end?->toDateString()) ? [Permissions::BOOKS_VIEW_SENSITIVE] : [],
        ];

        foreach ($needs as $permission) {
            if (! CompanyAuthority::holdsForEntity($by, $permission, (int) $entity->id)) {
                return $permission;
            }
        }

        return null;
    }

    /**
     * @param  int|null  $number  a version of the period as it was signed, and null for the period as it is
     * @return array{0: ClosingPackage|null, 1: list<string>}
     */
    public function make(ClosingPeriod $period, string $kind, User $by, string $locale, ?int $number = null): array
    {
        $problems = self::problemsMaking($period, $kind, $by);

        if ($problems !== []) {
            return [null, $problems];
        }

        $readiness = $this->readiness->for($period);
        $chain = $readiness['approval']['chain'];
        $state = (string) $readiness['source_fingerprint'];

        if ($number === null) {
            $signature = $this->signatureOn($readiness);
            $version = $signature === null ? null : ClosingVersions::inForce($period);
            $snapshot = $signature === null
                ? $this->snapshots->take($period, $readiness, $by)
                : $this->snapshots->kept($period, (string) $signature['figures_digest']);

            if ($snapshot === null) {
                throw new LogicException('The figures this close was approved on are not in storage.');
            }
        } else {
            $version = ClosingVersions::of($period)->firstWhere('number', $number);

            if ($version === null) {
                return [null, ['unknown:version']];
            }

            $snapshot = $version->figures_digest === null ? null : $this->snapshots->kept($period, (string) $version->figures_digest);

            if ($snapshot === null) {
                return [null, ['figures_not_kept']];
            }

            [$signature, $chain] = self::asSigned($version, $chain);
            $state = (string) $version->source_fingerprint;
        }

        $export = $this->write($period, $kind, $by, $locale, $snapshot, $chain, $signature, $version);

        if ($signature !== null) {
            $this->runner->hold($export, ReportExport::HELD_FOR_CLOSING);
        }

        return [ClosingPackage::query()->create([
            ...$period->book()->columns(),
            'closing_period_id' => $period->id,
            'kind' => $kind,
            'language' => $locale === 'ar' ? 'ar' : 'en',
            'report_export_id' => $export->id,
            'calculation_artifact_id' => $snapshot->id,
            'source_fingerprint' => $state,
            'approval_id' => $signature['id'] ?? null,
            'content_digest' => $export->validation['content_digest'],
            'created_by' => $by->id,
        ])->load(['export', 'maker', 'version']), []];
    }

    /**
     * Whose names are on a version, and the record of what was asked and answered up to it.
     *
     * @param  list<array<string, mixed>>  $chain
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private static function asSigned(ClosingVersion $version, array $chain): array
    {
        $byId = array_column($chain, null, 'id');
        $last = max((int) $version->approval_id, (int) $version->second_approval_id);

        return [
            [...$byId[(int) $version->approval_id], 'second' => $byId[(int) $version->second_approval_id] ?? null],
            array_values(array_filter($chain, static fn (array $one): bool => $one['id'] <= $last)),
        ];
    }

    /**
     * Whether what a package says is still what the period says, and if not, why not.
     *
     * A package that no longer stands is kept and can still be opened. It is what was handed over.
     *
     * @param  ClosingPackage  $package  with its `version` loaded
     * @return array{en: string, ar: string}|null null while it stands
     */
    public function overtaken(ClosingPackage $package, ClosingPeriod $period, string $stateNow): ?array
    {
        $version = $package->version;
        $ended = $version?->ended_at;

        if ($ended === null && $package->source_fingerprint === $stateNow) {
            return null;
        }

        [$en, $ar] = match (true) {
            // Put together after that version had ended: it was never the period as it is.
            $ended !== null && $ended->lessThanOrEqualTo($package->created_at) => [
                'It was made from version '.$version->number.' of the period, which no longer stands.',
                'أُعدّت من النسخة '.$version->number.' من الفترة، ولم تعد قائمة.',
            ],
            $ended !== null => self::SINCE[$version->ended_because] ?? self::SINCE[ClosingVersion::FIGURES_MOVED],
            $period->reopened_at !== null && $period->reopened_at->greaterThan($package->created_at) => self::SINCE[ClosingVersion::REOPENED],
            default => self::SINCE[ClosingVersion::FIGURES_MOVED],
        };

        return ['en' => $en, 'ar' => $ar];
    }

    public function recordDownload(ClosingPackage $package, User $by): void
    {
        $this->audit->log(self::DOWNLOADED, $package, context: [
            'closing_period_id' => (int) $package->closing_period_id,
            'kind' => (string) $package->kind,
            // The hash of what was taken is on that row. The trail masks anything that looks like a key.
            'report_export_id' => (int) $package->report_export_id,
        ], actor: $by, companyId: $package->book()->companyId);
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
        ?ClosingVersion $version,
    ): ReportExport {
        $answer = $snapshot->answer();
        $company = $period->book()->isOwn() ? null : Company::query()->findOrFail($period->company_id);
        $entityId = $company === null ? (int) $period->legal_entity_id : FiscalAnchor::legalEntityIdFor($company);
        $entity = $entityId === null ? null : LegalEntity::query()->find($entityId);
        $arabic = $locale === 'ar';
        // Its other half is the statements, so somebody who may not take these along still gets the report,
        // without them, and it says so.
        $lacks = $kind !== ReportPackages::ANNUAL || $entity === null ? null : $by->firstMissing(Permissions::filesNeed([Permissions::TAX_VIEW_REGISTRATIONS]));
        $taxNumbers = $kind === ReportPackages::ANNUAL && $entity !== null && $lacks === null;
        $filters = [
            'from' => $answer['period']['from'],
            'to' => $answer['period']['to'],
            'companies' => $company === null ? [] : [(int) $company->id],
            'closing_period_id' => (int) $period->id,
            ...($entityId === null ? [] : ['legal_entity_id' => $entityId]),
            // Whoever takes it is asked for the entity, because there is no company to ask them for.
            ...($company === null ? ['legal_entity_ids' => [$entityId]] : []),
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
            function () use ($kind, $snapshot, $answer, $chain, $signature, $version, $entity, $period, $arabic, $locale, $taxNumbers, $lacks): array {
                $tables = new ClosingPackageTables($this->executor, $snapshot, $arabic);
                $label = ReportPackages::label($kind)[$arabic ? 'ar' : 'en'];

                return [
                    'title' => $label.': '.$period->books($arabic ? 'ar' : 'en').($arabic ? '، ' : ', ')
                        .PeriodName::between($answer['period']['from'], $answer['period']['to'], $locale),
                    'class' => $kind === ReportPackages::ANNUAL ? ArtifactClass::ACCOUNTING_STATEMENT : ArtifactClass::WORKPAPER,
                    'notes' => [
                        ...self::statedOnEveryFile($signature, $version, $answer['accepted_as_missing'] ?? [], $arabic),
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
                        'approval' => $signature === null ? null : [
                            ...array_intersect_key($signature, array_flip(['id', 'decided_by', 'decided_at', 'qualification', 'figures_digest'])),
                            // The other name, where it took two.
                            ...(($signature['second'] ?? null) === null ? [] : ['second' => array_intersect_key(
                                $signature['second'],
                                array_flip(['id', 'decided_by', 'decided_at', 'qualification']),
                            )]),
                        ],
                        'version' => $version === null ? null : ['number' => $version->number, 'stands' => $version->isInForce()],
                        'disclaimer' => ClosingReadiness::disclaimer(),
                    ],
                ];
            },
        );
    }

    /**
     * What a reader of any one file has to know: that nobody has signed these figures, or that they no
     * longer stand, and what the period was closed without. The last sentence is in both languages
     * whichever the package is in, because it may be handed to somebody who reads only the other one.
     *
     * @param  array<string, mixed>|null  $signature
     * @param  list<array<string, mixed>>  $accepted
     * @return list<string>
     */
    private static function statedOnEveryFile(?array $signature, ?ClosingVersion $version, array $accepted, bool $arabic): array
    {
        $disclaimer = ClosingReadiness::disclaimer();

        return [
            ...($signature !== null ? [] : [$arabic
                ? 'لم يعتمد أحد هذه الأرقام بعد.'
                : 'Nobody has approved these figures yet.']),
            ...($version === null || $version->isInForce() ? [] : [$arabic
                ? 'هذه هي النسخة '.$version->number.' من الفترة كما اعتُمدت في '.PeriodName::day(BusinessTime::dayOf($version->approved_at), 'ar').'، ولم تعد قائمة.'
                : 'This is version '.$version->number.' of the period as it was approved on '.PeriodName::day(BusinessTime::dayOf($version->approved_at), 'en').'. It no longer stands.']),
            ...array_map(static fn (array $one): string => $arabic
                ? 'أُقفلت الفترة من دون هذا، وقُبل النقص حتى '.PeriodName::day($one['until'], 'ar').': '.$one['missing_ar']
                : 'The period was closed without this, which was accepted until '.PeriodName::day($one['until'], 'en').': '.$one['missing'], $accepted),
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

<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Domain\Legal\Modules\Reports\ComplianceReports;
use App\Domain\Legal\Modules\Reports\ReportColumn;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\MadeLater;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\Figures;
use App\Models\AuditLog;
use App\Models\ComplianceAssessment;
use App\Models\ComplianceControlTest;
use App\Models\ComplianceEvidence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Support\Collection;

/**
 * What the registers of one legal person rest on, as one file for whoever comes to check them.
 *
 * The reports of the page in full, and what a page does not hold: every judgement and every test
 * there has been, and every time an original was handed over. The originals stay where they are. Each is
 * opened from its own page, where opening it leaves a line, and its fingerprint here tells whether a
 * copy somebody brings is the file that was relied on.
 *
 * Composed here because it hands the legal module's registers to the reporting module's writer, and
 * neither may import the other.
 */
final class EvidencePackages implements MadeLater
{
    /** The page's own reports, in the order somebody checking reads them. */
    private const REPORTS = [ComplianceReports::REQUIREMENTS, ComplianceReports::REGISTERS, ComplianceReports::CONTROLS, ComplianceReports::EVIDENCE];

    /** An empty table reads as one that failed to load, so each says that there was nothing to put in it. */
    private const NOTHING = [
        ComplianceReports::REQUIREMENTS => ['No requirement has been listed.', 'لم يُدرج أي متطلب.'],
        ComplianceReports::REGISTERS => ['No entry has been made.', 'لم يُسجَّل أي قيد.'],
        ComplianceReports::CONTROLS => ['No control has been set up.', 'لم يُنشأ أي ضابط.'],
        ComplianceReports::EVIDENCE => self::ON_NO_DOCUMENT,
        'judgements' => ['Nobody has assessed a requirement yet.', 'لم يُقيِّم أحد أي متطلب بعد.'],
        'tests' => ['No control has been tested yet.', 'لم يُختبر أي ضابط بعد.'],
        'openings' => ['Nobody has opened an original yet.', 'لم يفتح أحد مستنداً أصلياً بعد.'],
    ];

    private const ON_NO_DOCUMENT = ['Nothing recorded here rests on a document.', 'لا يستند شيء مما هو مسجَّل هنا إلى مستند.'];

    public function __construct(
        private readonly ReportRunner $runner,
        private readonly ComplianceReports $reports,
    ) {}

    /** The permission somebody lacks for one, or null where they may have it. */
    public static function whatIsMissing(User $reader): ?string
    {
        return ReportPackages::whatIsMissing(ReportPackages::EVIDENCE, $reader);
    }

    public function make(LegalEntity $entity, User $by, string $locale, ?ReportExport $export = null): ReportExport
    {
        $arabic = $locale === 'ar';
        $name = $entity->displayName($locale);
        $filters = ['legal_entity_id' => (int) $entity->id];

        return $this->runner->runPackage(
            $by,
            ReportPackages::EVIDENCE,
            'zip',
            $filters,
            ReportMeta::build($filters, $locale, ['entity' => $name, 'period' => (new EntityClock)->today($entity)->toDateString(), 'synced' => null]),
            fn (): array => [
                'title' => ReportPackages::label(ReportPackages::EVIDENCE)[$arabic ? 'ar' : 'en'].($arabic ? '، ' : ', ').$name,
                'class' => ArtifactClass::MANAGEMENT_REPORT,
                // The second is fenced off, or its full stop would be drawn at the wrong end.
                'notes' => [self::statement()[$arabic ? 'ar' : 'en'], Figures::name(self::statement()[$arabic ? 'en' : 'ar'])],
                'rows' => $this->tables($entity, $by, $arabic),
                'manifest' => [
                    'kind' => ReportPackages::EVIDENCE,
                    'legal_entity' => ['id' => (int) $entity->id, 'name' => $entity->name, 'name_ar' => $entity->name_ar],
                    'originals_included' => false,
                    'statement' => self::statement(),
                ],
            ],
            $export,
        );
    }

    /** Whether there is more in it than its reader is made to wait for. */
    public function takesLong(LegalEntity $entity): bool
    {
        $lines = array_sum(array_map(fn (string $report): int => $this->reports->linesBehind([(int) $entity->id], $report), self::REPORTS));

        return ComplianceReportFiles::hasAWorker() && $lines > (int) config('premier.exports.inline_rows', 3000);
    }

    public function later(LegalEntity $entity, User $by, string $locale): ReportExport
    {
        return $this->runner->queue($by, ReportPackages::EVIDENCE, 'zip', ['legal_entity_id' => (int) $entity->id, 'language' => $locale]);
    }

    public function makes(ReportExport $export): bool
    {
        return $export->report_key === ReportPackages::EVIDENCE;
    }

    public function isStillTheirs(ReportExport $export, User $reader): bool
    {
        return self::whatIsMissing($reader) === null;
    }

    public function finish(ReportExport $export, User $reader): void
    {
        $this->make(LegalEntity::query()->findOrFail($export->legalEntityIds()[0]), $reader, $export->filters['language'] ?? 'en', $export);
    }

    /**
     * What the package says about itself on each of its files, in both languages whichever it is in,
     * because it may be handed to somebody who reads only the other one.
     *
     * @return array{en: string, ar: string}
     */
    public static function statement(): array
    {
        return [
            'en' => 'The original documents are not in this package. Each is opened from its own page, where opening it is recorded. A copy is the file that was relied on only if it has the fingerprint given here. What nobody has assessed is not met, and what is not listed is not proof that it does not exist.',
            'ar' => 'لا تتضمن هذه الحزمة المستندات الأصلية. يُفتح كل منها من صفحته حيث يُسجَّل فتحه، ولا تكون النسخة هي الملف الذي جرى الاستناد إليه إلا إذا طابقت بصمتها البصمة المذكورة هنا. وما لم يقيّمه أحد ليس مستوفى، وما لم يرد هنا ليس دليلاً على أنه غير موجود.',
        ];
    }

    /** @return Generator<int, BundledTable> */
    private function tables(LegalEntity $entity, User $by, bool $arabic): Generator
    {
        foreach (self::REPORTS as $report) {
            yield $this->report($entity, $report, $by, $arabic);
        }

        yield $this->judgements($entity, $arabic);
        yield $this->tests($entity, $arabic);
        yield $this->openings($entity, $by, $arabic);
    }

    /** One report of the page with every column and every line it has. */
    private function report(LegalEntity $entity, string $report, User $by, bool $arabic): BundledTable
    {
        $columns = $this->reports->chosen($report, [], $by);
        $keys = array_map(static fn (ReportColumn $column): string => $column->key, $columns);

        return self::table(
            $report,
            ComplianceReports::nameOf($report),
            array_combine($keys, array_map(static fn (ReportColumn $column): array => [$column->label, $column->labelAr, $column->type], $columns)),
            array_map(
                static fn (object $row): array => array_combine($keys, array_map(static fn (ReportColumn $column): string|int|null => $column->printed($row, $arabic ? 'ar' : 'en'), $columns)),
                $this->reports->rows([$entity], $report, [], $by)['rows'],
            ),
            $arabic,
        );
    }

    /** Every judgement, and not only the one that stands: what changed is what a check asks about. */
    private function judgements(LegalEntity $entity, bool $arabic): BundledTable
    {
        $say = static fn (?string $en, ?string $ar): string => (string) ($arabic ? $ar ?? $en : $en);

        return self::table(
            'judgements',
            ['Every assessment there has been', 'كل ما جرى من تقييم'],
            [
                'assessed_on' => ['Assessed on', 'تاريخ التقييم', 'date'],
                'module' => ['Area', 'المجال', 'text'],
                'requirement' => ['Requirement', 'المتطلب', 'text'],
                'outcome' => ['Result', 'النتيجة', 'text'],
                'by' => ['By', 'بواسطة', 'text'],
                'found' => ['What was found', 'ما تبيَّن', 'text'],
                'policy' => ['Judged against', 'قيس على', 'text'],
                'rule_version' => ['Rule version', 'نسخة القاعدة', 'text'],
                'documents' => ['Documents', 'المستندات', 'number'],
                'stands' => ['Still stands', 'ما زال قائماً', 'text'],
            ],
            ComplianceAssessment::query()
                ->where('legal_entity_id', $entity->id)
                ->with(['requirement', 'policy', 'ruleVersion'])
                ->withCount('evidence')
                ->orderBy('assessed_on')->orderBy('id')
                ->get()
                ->map(static function (ComplianceAssessment $one) use ($say): array {
                    $area = ComplianceModuleRegistry::get((string) $one->requirement?->module_key);

                    return [
                        'assessed_on' => $one->assessed_on->toDateString(),
                        'module' => $say($area?->label, $area?->labelAr),
                        'requirement' => $say($one->requirement?->title, $one->requirement?->title_ar),
                        'outcome' => $say(...array_values(RequirementVocabulary::statusLabels()[$one->outcome])),
                        'by' => $one->assessed_by_name,
                        'found' => $one->note,
                        'policy' => $say($one->policy?->label, $one->policy?->label_ar),
                        'rule_version' => $one->ruleVersion?->version_label,
                        'documents' => (int) $one->evidence_count,
                        'stands' => (int) $one->requirement?->current_assessment_id === (int) $one->id ? $say('Yes', 'نعم') : $say('No', 'لا'),
                    ];
                })->all(),
            $arabic,
        );
    }

    /** Every test of a control as it was carried out, with what became of each failure it found. */
    private function tests(LegalEntity $entity, bool $arabic): BundledTable
    {
        $say = static fn (?string $en, ?string $ar): string => (string) ($arabic ? $ar ?? $en : $en);

        return self::table(
            'tests',
            ['Every test of a control there has been', 'كل ما جرى من اختبار للضوابط'],
            [
                'tested_on' => ['Tested on', 'تاريخ الاختبار', 'date'],
                'control' => ['Control', 'الضابط', 'text'],
                'period_start' => ['Period from', 'الفترة من', 'date'],
                'period_end' => ['Period to', 'الفترة إلى', 'date'],
                'result' => ['Result', 'النتيجة', 'text'],
                'by' => ['By', 'بواسطة', 'text'],
                'looked_at' => ['What was looked at', 'ما جرى فحصه', 'text'],
                'documents' => ['Documents', 'المستندات', 'number'],
                'failure' => ['Failure found', 'الإخفاق المكتشف', 'text'],
                'plan' => ['How it is to be put right', 'خطة المعالجة', 'text'],
                'target' => ['To be put right by', 'موعد المعالجة', 'date'],
                'closed_on' => ['Put right on', 'تاريخ المعالجة', 'date'],
                'closed_by' => ['Confirmed by', 'أكد المعالجة', 'text'],
            ],
            ComplianceControlTest::query()
                ->where('legal_entity_id', $entity->id)
                ->with(['control', 'tester:id,name', 'exceptions.closer:id,name'])
                ->orderBy('tested_on')->orderBy('id')
                ->get()
                ->map(static function (ComplianceControlTest $one) use ($say): array {
                    $failure = $one->exceptions->first();
                    $severity = $failure === null ? null : ControlVocabulary::severityLabels()[$failure->severity];
                    $looked = collect($one->evidence_examined ?? []);

                    return [
                        'tested_on' => $one->tested_on->toDateString(),
                        'control' => $say($one->control?->title, $one->control?->title_ar),
                        'period_start' => $one->period_start->toDateString(),
                        'period_end' => $one->period_end->toDateString(),
                        'result' => $say(...array_values(ControlVocabulary::resultLabels()[$one->result])),
                        'by' => $one->tester?->name,
                        // A document is named in the list of evidence, where its title is masked for whoever may not read it.
                        'looked_at' => $looked->pluck('what')->filter()->implode($say('; ', '؛ ')),
                        'documents' => $looked->pluck('legal_document_id')->filter()->count(),
                        'failure' => $severity === null ? null : $say($severity['en'], $severity['ar']),
                        'plan' => $failure?->remediation_plan,
                        'target' => $failure?->target_date?->toDateString(),
                        'closed_on' => $failure?->closed_at?->timezone(BusinessTime::zone())->toDateString(),
                        'closed_by' => $failure?->closer?->name,
                    ];
                })->all(),
            $arabic,
        );
    }

    /** Every time an original that something here rests on was handed to somebody. */
    private function openings(LegalEntity $entity, User $by, bool $arabic): BundledTable
    {
        $relied = self::documents($entity);
        $words = DocumentDisclosure::visibleTo($by);

        return self::table(
            'openings',
            ['Who opened the originals, and when', 'من فتح المستندات الأصلية ومتى'],
            [
                'opened_at' => ['Opened at', 'وقت الفتح', 'text'],
                'by' => ['By', 'بواسطة', 'text'],
                'document' => ['Document', 'المستند', 'text'],
                'version' => ['Version', 'النسخة', 'number'],
                'sha256' => ['Fingerprint of the file handed over', 'بصمة الملف الذي سُلِّم', 'text'],
            ],
            AuditLog::query()
                ->where('action', 'legal.document.downloaded')
                ->where('subject_type', LegalDocument::class)
                ->whereIn('subject_id', $relied->keys()->map(strval(...))->all())
                ->orderBy('id')
                ->get(['id', 'subject_id', 'actor_label', 'context', 'created_at'])
                ->map(static function (AuditLog $line) use ($relied, $words, $arabic): array {
                    /** @var LegalDocument $document */
                    $document = $relied->get((int) $line->subject_id);

                    return [
                        'opened_at' => self::moment($line->created_at),
                        'by' => $line->actor_label,
                        'document' => $words->showsWordsOf($document) ? ($arabic ? $document->title_ar ?? $document->title : $document->title) : DocumentDisclosure::MASK,
                        'version' => (int) $document->version,
                        // As it was written down that day, to be held against the one that was relied on. Told
                        // with the paper only: whoever has a file in hand could tell by it that this is the one.
                        'sha256' => $words->reaches($document) ? $line->context['sha256'] ?? null : null,
                    ];
                })->all(),
            $arabic,
            nothing: $relied->isEmpty() ? self::ON_NO_DOCUMENT : null,
        );
    }

    /** @return Collection<int, LegalDocument> by number */
    private static function documents(LegalEntity $entity): Collection
    {
        return LegalDocument::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('id', ComplianceEvidence::query()->where('legal_entity_id', $entity->id)->select('legal_document_id'))
            ->with(LegalDocument::FILED_UNDER)
            ->get()->keyBy(static fn (LegalDocument $document): int => (int) $document->id)->toBase();
    }

    /**
     * @param  array{0: string, 1: string}  $title
     * @param  array<string, array{0: string, 1: string, 2: string}>  $columns  by key: the heading in both languages, and the type
     * @param  list<array<string, string|int|null>>  $rows
     * @param  array{0: string, 1: string}|null  $nothing  why there are none, where the usual sentence would not do
     */
    private static function table(string $name, array $title, array $columns, array $rows, bool $arabic, ?array $nothing = null): BundledTable
    {
        $language = $arabic ? 1 : 0;

        return new BundledTable(
            $name,
            $title[$language],
            array_map(static fn (array $column): array => [$column[$language], $column[2]], $columns),
            $rows,
            $rows === [] ? [($nothing ?? self::NOTHING[$name])[$language]] : [],
            ArtifactClass::MANAGEMENT_REPORT,
        );
    }

    private static function moment(?CarbonInterface $at): ?string
    {
        return $at?->copy()->timezone(BusinessTime::zone())->format('Y-m-d H:i');
    }
}

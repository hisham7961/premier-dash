<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\MissingPermission;
use App\Domain\Ai\Tools\AdvisorPackOffer;
use App\Domain\Ai\Tools\TaxesOwed;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Obligations\ObligationPeriod;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\OutcomeWords;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\Figures;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\ReportExport;
use App\Models\User;
use Generator;
use Illuminate\Support\Collection;

/**
 * What an outside accountant or lawyer needs to start on one legal person, as one file.
 *
 * Its duties, returns and tax over a period, the papers on file and the rules all of it rests on. A
 * privileged paper is not in it and is not named either: that it was left out is said, with a count.
 * The originals stay here, and are opened from their own pages by somebody who was let in.
 */
final readonly class AdvisorPacks implements AdvisorPackOffer
{
    /** What it is wanted for. Said on the file, and it changes nothing that is in it. */
    public const PURPOSES = [
        'tax_review' => ['en' => 'Tax review', 'ar' => 'مراجعة ضريبية'],
        'audit' => ['en' => 'Audit', 'ar' => 'تدقيق'],
        'legal_review' => ['en' => 'Legal review', 'ar' => 'مراجعة قانونية'],
    ];

    /** The longest period one pack covers, in days: three years, as the tax pages read. */
    public const MOST_DAYS = 1096;

    /** @var array<string, array{0: string, 1: string}> the tables in it, in order */
    private const TABLES = [
        'obligations' => ['Duties', 'الالتزامات'],
        'filings' => ['Returns and filings', 'الإقرارات'],
        'figures' => ['Tax for the period', 'ضرائب الفترة'],
        'documents' => ['Documents on file', 'المستندات المحفوظة'],
        'rules' => ['Rules relied on', 'القواعد المستند إليها'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    private const NOTHING = [
        'obligations' => ['No duty is on record for this period. That is not proof that nothing was owed.', 'لا التزام مسجَّلاً لهذه الفترة، وليس ذلك دليلاً على أنه لم يكن شيء مستحقاً.'],
        'filings' => ['No return was prepared here for this period.', 'لم يُعَدّ هنا إقرار لهذه الفترة.'],
        'figures' => ['No tax figure could be read for this period.', 'تعذَّرت قراءة أي رقم ضريبي لهذه الفترة.'],
        'documents' => ['No document is on file.', 'لا مستند محفوظاً.'],
        'rules' => ['Nothing here rests on an approved rule.', 'لا يستند شيء هنا إلى قاعدة معتمدة.'],
    ];

    public function __construct(
        private ReadableBooks $books,
        private TaxesOwed $taxes,
    ) {}

    /** The permission somebody lacks for one, or null where they may have it. */
    public static function whatIsMissing(User $reader): ?string
    {
        return ReportPackages::whatIsMissing(ReportPackages::ADVISOR, $reader);
    }

    public function purposes(): array
    {
        return self::PURPOSES;
    }

    public function mostDays(): int
    {
        return self::MOST_DAYS;
    }

    public function label(): array
    {
        return ReportPackages::label(ReportPackages::ADVISOR);
    }

    public function holds(): array
    {
        return array_values(array_map(static fn (array $both): array => ['en' => $both[0], 'ar' => $both[1]], self::TABLES));
    }

    public function pathFor(LegalEntity $entity): string
    {
        return RecordPage::about($entity).'/advisor-packs';
    }

    public function whyNot(User $reader): ?array
    {
        $lacks = self::whatIsMissing($reader);

        return $lacks === null ? null : MissingPermission::of($lacks, $reader, 'legal.advisor_pack_not_permitted')->inBoth();
    }

    public function make(LegalEntity $entity, string $purpose, string $from, string $to, User $by, string $locale): ReportExport
    {
        $arabic = $locale === 'ar';
        $companies = $this->books->of($entity);
        $filters = array_filter([
            'legal_entity_id' => (int) $entity->id,
            'purpose' => $purpose,
            'from' => $from,
            'to' => $to,
            'companies' => $companies,
            'currency' => EntityBooks::currencyFor($entity, $companies),
        ], static fn (mixed $value): bool => $value !== null);

        $about = ReportMeta::build($filters, $locale, ['entity' => $entity->displayName($locale)]);

        // Asked for here and not at construction: it reaches the Odoo connection, and the offer is part
        // of every conversation, also where none is set up yet.
        return app(ReportRunner::class)->runPackage(
            $by,
            ReportPackages::ADVISOR,
            'zip',
            $filters,
            $about,
            fn (): array => [
                'title' => ReportPackages::label(ReportPackages::ADVISOR)[$locale].($arabic ? '، ' : ', ').$entity->displayName($locale),
                'class' => ArtifactClass::MANAGEMENT_REPORT,
                // Both languages, because it goes to somebody who may read only one. The second is fenced
                // off, or its full stop would be drawn at the wrong end.
                'notes' => [
                    self::PURPOSES[$purpose][$locale],
                    LegalDisclosure::statement()[$locale],
                    Figures::name(LegalDisclosure::statement()[$arabic ? 'en' : 'ar']),
                ],
                'rows' => $this->tables($entity, $from, $to, $by, $arabic),
                'manifest' => [
                    'kind' => ReportPackages::ADVISOR,
                    'purpose' => $purpose,
                    'period' => ['from' => $from, 'to' => $to],
                    'legal_entity' => ['id' => (int) $entity->id, 'name' => $entity->name, 'name_ar' => $entity->name_ar],
                    // Null where it is not known, and not left out: whoever opens this has only the file to ask.
                    'companies' => $about['companies'] === '' ? null : $about['companies'],
                    'currency' => $about['currency'],
                    'data_arrived' => $about['synced'],
                    'originals_included' => false,
                    'statement' => LegalDisclosure::statement(),
                ],
            ],
        );
    }

    /** @return Generator<int, BundledTable> */
    private function tables(LegalEntity $entity, string $from, string $to, User $by, bool $arabic): Generator
    {
        $duties = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where(static fn ($either) => $either->whereBetween('due_on', [$from, $to])->orWhereNull('due_on'))
            ->with(['rule', 'jurisdiction', 'determinedByVersion.rule', 'determinedByVersion.sourceVersions.source'])
            ->orderBy('due_on')->orderBy('id')
            ->get();

        yield $this->duties($duties, $arabic);
        yield $this->filings($entity, $from, $to, $arabic);
        yield $this->figures($entity, $from, $to, $by, $arabic);
        yield $this->documents($entity, $by, $arabic);
        yield $this->rules($duties->pluck('determinedByVersion')->filter()->unique('id')->values(), $arabic);
    }

    /** @param Collection<int, LegalObligation> $duties */
    private function duties(Collection $duties, bool $arabic): BundledTable
    {
        $say = $arabic ? 'ar' : 'en';

        return self::table('obligations', [
            'duty' => ['Duty', 'الالتزام', 'text'],
            'place' => ['Jurisdiction', 'الولاية القضائية', 'text'],
            'period' => ['Period', 'الفترة', 'text'],
            'due_on' => ['Due on', 'تاريخ الاستحقاق', 'date'],
            'status' => ['Status', 'الحالة', 'text'],
            'rule_version' => ['Rule version', 'نسخة القاعدة', 'text'],
        ], $duties->map(static fn (LegalObligation $duty): array => [
            'duty' => $duty->called()[$say],
            'place' => $duty->jurisdiction?->displayName($say),
            'period' => (string) $duty->period_key,
            'due_on' => $duty->due_on?->toDateString(),
            'status' => LegalObligation::LABELS[$duty->compliance_status][$say],
            'rule_version' => $duty->determinedByVersion?->version_label,
        ])->all(), $arabic, words: ['period' => [ObligationPeriod::ONCE => __('legal_registers.once', locale: $say)]]);
    }

    private function filings(LegalEntity $entity, string $from, string $to, bool $arabic): BundledTable
    {
        $say = $arabic ? 'ar' : 'en';
        $books = $this->books->of($entity);

        return self::table('filings', [
            'form' => ['Form', 'النموذج', 'text'],
            'place' => ['Jurisdiction', 'الولاية القضائية', 'text'],
            'from' => ['Period from', 'الفترة من', 'date'],
            'to' => ['Period to', 'الفترة إلى', 'date'],
            'version' => ['Version', 'النسخة', 'number'],
            'state' => ['State', 'الحالة', 'text'],
        ], $this->books->opened($books, static fn (): Collection => LegalFiling::query()
            ->where('legal_entity_id', $entity->id)
            // One of no company is of the entity's own books.
            ->where(static fn ($whose) => $whose->whereIn('company_id', $books)->orWhereNull('company_id'))
            ->where('period_from', '<=', $to)->where('period_to', '>=', $from)
            ->with(['jurisdiction', 'obligation.rule'])
            ->orderBy('period_from')->orderBy('id')
            ->get())
            ->map(static fn (LegalFiling $filing): array => [
                'form' => $filing->form_code ?? $filing->obligation?->called()[$say],
                'place' => $filing->jurisdiction?->displayName($say),
                'from' => $filing->period_from->toDateString(),
                'to' => $filing->period_to->toDateString(),
                'version' => (int) $filing->version,
                'state' => LegalFiling::describe((string) $filing->status)[$say],
            ])->all(), $arabic);
    }

    private function figures(LegalEntity $entity, string $from, string $to, User $by, bool $arabic): BundledTable
    {
        $basis = [
            'assessed' => ['The authority’s assessment', 'الربط الصادر عن الجهة'],
            'filed' => ['The return handed in', 'الإقرار المقدَّم'],
            'worked_out' => ['Worked out from approved rules', 'محتسب من القواعد المعتمدة'],
            'not_known' => ['Not known', 'غير معروف'],
        ];
        $written = static fn (Metric $figure): ?string => $figure->isAvailable() ? $figure->decimal() : null;

        return self::table('figures', [
            'book' => ['Books of', 'دفاتر', 'text'],
            'tax' => ['Tax', 'الضريبة', 'text'],
            'from' => ['Period from', 'الفترة من', 'date'],
            'to' => ['Period to', 'الفترة إلى', 'date'],
            'due_on' => ['Due on', 'تاريخ الاستحقاق', 'date'],
            'kind' => ['Recorded or estimated', 'مسجَّل أم مقدَّر', 'text'],
            'basis' => ['Where the amount comes from', 'مصدر المبلغ', 'text'],
            'due' => ['Amount', 'المبلغ', 'money'],
            'charged' => ['Penalties and interest', 'الغرامات والفوائد', 'money'],
            'removed' => ['Reversed, cancelled or settled another way', 'ما عُكس أو أُلغي أو سُوّي بطريقة أخرى', 'money'],
            'paid' => ['Paid', 'المدفوع', 'money'],
            'left' => ['Left to pay', 'المتبقي', 'money'],
            'currency' => ['Currency', 'العملة', 'text'],
            'why_not' => ['Why an amount is missing', 'سبب غياب المبلغ', 'text'],
        ], array_map(static function (array $row) use ($basis, $written, $arabic): array {
            $told = $row['outstanding']->jsonSerialize();

            return [
                'book' => $arabic ? $row['book_ar'] : $row['book'],
                'tax' => $arabic ? $row['label_ar'] : $row['label'],
                'from' => $row['from'],
                'to' => $row['to'],
                'due_on' => $row['due_on'],
                'kind' => $arabic ? $row['kind_label_ar'] : $row['kind_label'],
                'basis' => $basis[$row['basis']][$arabic ? 1 : 0],
                'due' => $written($row['due']),
                'charged' => $written($row['charged']),
                'removed' => $written($row['removed']),
                'paid' => $written($row['paid']),
                'left' => $written($row['outstanding']),
                'currency' => $told['currency'] ?? $row['due']->jsonSerialize()['currency'] ?? null,
                'why_not' => $row['outstanding']->isAvailable() ? null : ($arabic ? $told['detail_ar'] : $told['detail']),
            ];
        }, $this->taxes->of($entity, $from, $to, $by)), $arabic);
    }

    private function documents(LegalEntity $entity, User $by, bool $arabic): BundledTable
    {
        $say = $arabic ? 'ar' : 'en';
        $words = DocumentDisclosure::visibleTo($by);
        $labels = DocumentCategory::labels();
        $filed = LegalDocument::query()
            ->where('legal_entity_id', $entity->id)
            ->where('state', LegalDocument::ACTIVE)
            ->with('attachment')
            ->orderBy('classification')->orderBy('id')
            ->get();
        // A paper that arrived under a company this reader does not reach is not theirs to hand on.
        $reached = $filed->filter($words->reaches(...));
        $given = $reached->whereNull('privileged_at');
        $left = $filed->count() - $given->count();

        return self::table('documents', [
            'document' => ['Document', 'المستند', 'text'],
            'kind' => ['Kind', 'النوع', 'text'],
            'reference' => ['Number', 'الرقم', 'text'],
            'issued_on' => ['Issued on', 'تاريخ الإصدار', 'date'],
            'expires_on' => ['Ends on', 'تاريخ الانتهاء', 'date'],
            'version' => ['Version', 'النسخة', 'number'],
            'sha256' => ['Fingerprint of the file', 'بصمة الملف', 'text'],
        ], $given->map(static fn (LegalDocument $document): array => [
            'document' => $words->showsWordsOf($document) ? ($arabic ? $document->title_ar ?: $document->title : $document->title) : DocumentDisclosure::MASK,
            'kind' => $labels[$document->classification][$say] ?? $document->classification,
            'reference' => $words->showsWordsOf($document) ? $document->reference : null,
            'issued_on' => $document->issued_on?->toDateString(),
            'expires_on' => $document->expires_on?->toDateString(),
            'version' => (int) $document->version,
            'sha256' => $document->attachment?->sha256,
        ])->values()->all(), $arabic, $left === 0 ? [] : [$arabic
            ? 'تُركت مستندات أخرى خارج هذا الملف لأنها سرية أو لا يحق لمعدّه تسليمها، وعددها '.$left.'.'
            : 'Other documents were left out, because they are privileged or not this reader’s to hand on: '.$left.' of them.']);
    }

    /** @param Collection<int, LegalRuleVersion> $versions */
    private function rules(Collection $versions, bool $arabic): BundledTable
    {
        $say = $arabic ? 'ar' : 'en';

        return self::table('rules', [
            'rule' => ['Rule', 'القاعدة', 'text'],
            'states' => ['What it states', 'ما تنص عليه', 'text'],
            'version' => ['Version', 'النسخة', 'text'],
            'from' => ['In force from', 'سارية من', 'date'],
            'to' => ['In force to', 'سارية حتى', 'date'],
            'source' => ['Published text', 'النص المنشور', 'text'],
        ], $versions->map(static fn (LegalRuleVersion $version): array => [
            'rule' => $arabic ? ($version->rule?->title_ar ?: $version->rule?->title) : $version->rule?->title,
            'states' => OutcomeWords::of((string) $version->rule?->kind, $version->outcome)[$say] ?? null,
            'version' => $version->version_label,
            'from' => $version->effective_from?->toDateString(),
            'to' => $version->effective_to?->toDateString(),
            'source' => $version->sourceVersions->map(static fn ($source): string => implode(', ', array_filter([
                $arabic ? ($source->source?->name_ar ?: $source->source?->name) : $source->source?->name, $source->article_section,
            ])))->implode($arabic ? '؛ ' : '; '),
        ])->all(), $arabic);
    }

    /**
     * @param  array<string, array{0: string, 1: string, 2: string}>  $columns
     * @param  list<array<string, string|int|null>>  $rows
     * @param  list<string>  $notes
     * @param  array<string, array<string, string>>  $words
     */
    private static function table(string $name, array $columns, array $rows, bool $arabic, array $notes = [], array $words = []): BundledTable
    {
        $language = $arabic ? 1 : 0;

        return new BundledTable(
            $name,
            self::TABLES[$name][$language],
            array_map(static fn (array $column): array => [$column[$language], $column[2]], $columns),
            $rows,
            $rows === [] ? [self::NOTHING[$name][$language], ...$notes] : $notes,
            ArtifactClass::MANAGEMENT_REPORT,
            words: $words,
        );
    }
}

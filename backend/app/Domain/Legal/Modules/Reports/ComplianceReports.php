<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Reports;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry as Modules;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Domain\Legal\Modules\Due\DueItem;
use App\Domain\Legal\Modules\Due\DueItems;
use App\Domain\Legal\Modules\Evidence\Supported;
use App\Domain\Legal\Modules\Records\RecordPosition;
use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Models\ComplianceControl;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use WeakMap;

/**
 * The questions a compliance report answers, each with its columns.
 *
 * The screen and the file are both read from here, so a file cannot hold a column the screen did
 * not show. No column holds a person's name taken from a register, an identity number or an
 * amount: a file travels further than the page it came from.
 */
final readonly class ComplianceReports
{
    public const REQUIREMENTS = 'requirements';

    public const REGISTERS = 'registers';

    public const DATES = 'dates';

    public const CONTROLS = 'controls';

    public const EVIDENCE = 'evidence';

    private const NEVER_TESTED = 'never_tested';

    /** @var array<string, array{0: string, 1: string, 2: string, 3: string}> Name and question, twice. */
    private const NAMES = [
        self::REQUIREMENTS => ['Requirements', 'المتطلبات', 'What is required of this entity, who asks for it, and where each stands.', 'ما هو مطلوب من هذا الكيان، ومن يطلبه، وحالة كل متطلب.'],
        self::REGISTERS => ['Registers', 'السجلات', 'Every entry of the registers, and whether it is current.', 'كل قيود السجلات، وهل هي سارية.'],
        self::DATES => ['Dates to meet', 'مواعيد يجب الالتزام بها', 'What expires, falls due or is to be reviewed over the next year.', 'ما ينتهي أو يستحق أو تحين مراجعته خلال السنة القادمة.'],
        self::CONTROLS => ['Internal controls', 'الضوابط الداخلية', 'Each control, its last test and what is still open.', 'كل ضابط، وآخر اختبار له، وما زال مفتوحاً.'],
        self::EVIDENCE => ['Evidence', 'الأدلة', 'The documents relied on, the exact version of each, and what it supports.', 'المستندات التي جرى الاستناد إليها، والنسخة المحددة من كل منها، وما تثبته.'],
    ];

    /** @var array<string, array{0: string, 1: string}> What a period leaves of each report. */
    private const PERIODS = [
        self::REQUIREMENTS => ['Only what falls due in the period.', 'ما يستحق خلال الفترة فقط.'],
        self::REGISTERS => ['Only entries in force at some time in the period.', 'القيود السارية في أي وقت من الفترة فقط.'],
        self::DATES => ['Only dates inside the period.', 'المواعيد الواقعة ضمن الفترة فقط.'],
        self::CONTROLS => ['Only controls last tested in the period.', 'الضوابط التي جرى آخر اختبار لها خلال الفترة فقط.'],
        self::EVIDENCE => ['Only documents first relied on in the period.', 'المستندات التي بدأ الاستناد إليها خلال الفترة فقط.'],
    ];

    /** How far ahead the dates run where nobody names a last day. */
    private const DAYS_AHEAD = 365;

    public const WITH_DOCUMENTS = 'with';

    public const WITHOUT_DOCUMENTS = 'without';

    public function __construct(private DueItems $due, private LegalEntityContext $context) {}

    public static function exists(string $dataset): bool
    {
        return isset(self::NAMES[$dataset]);
    }

    /** @return list<array<string, mixed>> */
    public function describe(): array
    {
        return array_map(fn (string $key): array => [
            'key' => $key,
            'label' => self::NAMES[$key][0],
            'label_ar' => self::NAMES[$key][1],
            'about' => self::NAMES[$key][2],
            'about_ar' => self::NAMES[$key][3],
            'columns' => array_map(static fn (ReportColumn $column): array => $column->toArray(), array_values($this->columns($key, null))),
            'statuses' => self::statuses($key),
            'period' => self::PERIODS[$key][0],
            'period_ar' => self::PERIODS[$key][1],
            // Whether a line can have documents behind it, and so be asked for by whether it has.
            'counts_documents' => self::countsDocuments($key),
        ], array_keys(self::NAMES));
    }

    /**
     * The other legal entities a report can be about as well: every one this reader was let into,
     * whichever companies are on show, because a report names each of its entities.
     *
     * @return list<array{id: int, label: string, label_ar: string}>
     */
    public function others(LegalEntity $entity): array
    {
        return array_values(LegalEntity::query()->withoutLegalEntityScope()
            ->whereKeyNot($entity->id)->orderBy('name')->orderBy('id')->get()
            ->filter(fn (LegalEntity $other): bool => $this->context->isGranted((int) $other->id))
            ->map(static fn (LegalEntity $other): array => [
                'id' => (int) $other->id, 'label' => $other->displayName('en'), 'label_ar' => $other->displayName('ar'),
            ])->all());
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function documentLabels(): array
    {
        return [
            self::WITH_DOCUMENTS => ['en' => 'With documents', 'ar' => 'لها مستندات'],
            self::WITHOUT_DOCUMENTS => ['en' => 'Without any document', 'ar' => 'بلا أي مستند'],
        ];
    }

    /** Requirements and entries have a country and documents of their own. The other reports have neither. */
    private static function countsDocuments(string $dataset): bool
    {
        return in_array($dataset, [self::REQUIREMENTS, self::REGISTERS], true);
    }

    /**
     * What was asked that this report cannot be narrowed by. Asked anyway it would answer an empty
     * list, which reads as nothing being on file.
     *
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    public static function problemsWith(string $dataset, array $filters): array
    {
        $status = $filters['status'] ?? null;
        $own = self::countsDocuments($dataset);

        return array_values(array_filter([
            filled($status) && ! isset(self::statuses($dataset)[$status]) ? 'invalid:status' : null,
            filled($filters['jurisdiction_id'] ?? null) && ! $own ? 'not_in_this_report:jurisdiction_id' : null,
            filled($filters['documents'] ?? null) && ! $own ? 'not_in_this_report:documents' : null,
        ]));
    }

    /**
     * What the rows of one report can be narrowed to, which between them are all of its rows.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    private static function statuses(string $dataset): array
    {
        return match ($dataset) {
            self::REQUIREMENTS => RequirementVocabulary::statusLabels(),
            self::REGISTERS => array_intersect_key(RecordVocabulary::statusLabels(), array_flip(RecordVocabulary::LIVE)),
            self::DATES => [
                'overdue' => ['en' => 'Already passed', 'ar' => 'فات موعده'],
                'ahead' => ['en' => 'Still to come', 'ar' => 'لم يحن بعد'],
            ],
            self::CONTROLS => [
                ...ControlVocabulary::resultLabels(),
                self::NEVER_TESTED => ['en' => 'Never tested', 'ar' => 'لم يُختبر قط'],
            ],
            self::EVIDENCE => [
                LegalDocument::ACTIVE => ['en' => 'Current version', 'ar' => 'النسخة الحالية'],
                LegalDocument::DRAFT => ['en' => 'Draft, not signed', 'ar' => 'مسودة غير موقّعة'],
                LegalDocument::SUPERSEDED => ['en' => 'Replaced since', 'ar' => 'حلّت محلها نسخة أحدث'],
                LegalDocument::RETIRED => ['en' => 'No longer in use', 'ar' => 'لم تعد مستخدمة'],
            ],
        };
    }

    /** @return array{0: string, 1: string} */
    public static function nameOf(string $dataset): array
    {
        return [self::NAMES[$dataset][0], self::NAMES[$dataset][1]];
    }

    /**
     * The columns asked for, in the order the report declares them, or all of them.
     *
     * Over several entities the first column says whose each line is, and cannot be left out.
     *
     * @param  list<string>  $wanted
     * @param  list<LegalEntity>  $entities
     * @return list<ReportColumn>
     */
    public function chosen(string $dataset, array $wanted, User $reader, array $entities = []): array
    {
        $columns = $this->columns($dataset, $reader);
        $chosen = array_values($wanted === [] ? $columns : array_intersect_key($columns, array_flip($wanted)));

        return count($entities) > 1 && $chosen !== [] ? [self::whose($entities), ...$chosen] : $chosen;
    }

    /** @param  list<LegalEntity>  $entities */
    private static function whose(array $entities): ReportColumn
    {
        $names = [];

        foreach ($entities as $entity) {
            $names[(int) $entity->id] = ['en' => $entity->displayName('en'), 'ar' => $entity->displayName('ar')];
        }

        return new ReportColumn('entity', 'text', 'Legal entity', 'الكيان القانوني', static fn (object $row): array => $names[$row instanceof DueItem ? $row->legalEntityId : (int) $row->legal_entity_id]);
    }

    /**
     * The rows of one report about one entity or several, over the modules this reader may open.
     *
     * @param  list<LegalEntity>  $entities
     * @param  array{module?: string|null, status?: string|null, jurisdiction_id?: int|null, from?: string|null, to?: string|null, documents?: string|null}  $filters
     * @return array{rows: list<object>, withheld: int, undated: int, relies_on: list<string>}
     */
    public function rows(array $entities, string $dataset, array $filters, User $reader): array
    {
        $wanted = filled($filters['module'] ?? null) ? [(string) $filters['module']] : array_keys(Modules::every());
        $status = $filters['status'] ?? null;
        $country = $filters['jurisdiction_id'] ?? null;
        $documents = $filters['documents'] ?? null;
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        $rows = $dataset === self::DATES
            // What comes next comes next, whichever entity it belongs to.
            ? collect($this->due->ofSeveral(array_map(static fn (LegalEntity $entity): int => (int) $entity->id, $entities), self::daysAhead($from, $to))['items'])
            : collect($entities)->flatMap(fn (LegalEntity $entity): iterable => match ($dataset) {
                self::REQUIREMENTS => $this->requirements($entity),
                self::REGISTERS => $this->registers($entity),
                self::CONTROLS => $this->controls($entity),
                self::EVIDENCE => $this->evidence($entity),
            });

        $asked = $rows->filter(static fn (object $row): bool => in_array(self::moduleOf($row), $wanted, true)
            && (blank($status) || self::statusOf($row) === $status)
            && (blank($country) || (int) ($row->jurisdiction_id ?? 0) === (int) $country)
            && (blank($documents) || ((int) $row->evidence_count > 0) === ($documents === self::WITH_DOCUMENTS)));

        $mayOpen = static fn (object $row): bool => $reader->hasPermission(Modules::get(self::moduleOf($row))->permission);
        $undated = 0;

        if (filled($from) || filled($to)) {
            // A line with no day to go by is in no period. It is counted, or the list would look whole.
            $undated = $asked->filter(static fn (object $row): bool => self::inPeriod($row, $from, $to) === null && $mayOpen($row))->count();
            $asked = $asked->filter(static fn (object $row): bool => self::inPeriod($row, $from, $to) === true);
        }

        $shown = $asked->filter($mayOpen);

        return [
            'rows' => $shown->values()->all(),
            'withheld' => $asked->count() - $shown->count(),
            'undated' => $undated,
            // What had to be held to see these rows, so a file can be refused to whoever loses it.
            'relies_on' => $shown->map(static fn (object $row): string => Modules::get(self::moduleOf($row))->permission)->unique()->sort()->values()->all(),
        ];
    }

    /**
     * What a report was narrowed to, for a file that leaves the page it was chosen on.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{en: string, ar: string}>
     */
    public static function narrowedTo(string $dataset, array $filters, ?Jurisdiction $country): array
    {
        $module = filled($filters['module'] ?? null) ? self::moduleWords((string) $filters['module']) : null;
        $status = self::statuses($dataset)[$filters['status'] ?? ''] ?? null;
        $period = filled($filters['from'] ?? null) || filled($filters['to'] ?? null);

        return array_values(array_filter([
            $module === null ? null : ['en' => 'Area: '.$module['en'].'.', 'ar' => 'المجال: '.$module['ar'].'.'],
            $status === null ? null : ['en' => 'Status: '.$status['en'].'.', 'ar' => 'الحالة: '.$status['ar'].'.'],
            $country === null ? null : ['en' => 'Country: '.$country->name.'.', 'ar' => 'الدولة: '.($country->name_ar ?? $country->name).'.'],
            match ($filters['documents'] ?? null) {
                self::WITH_DOCUMENTS => ['en' => 'Only lines with documents.', 'ar' => 'السطور التي لها مستندات فقط.'],
                self::WITHOUT_DOCUMENTS => ['en' => 'Only lines without any document.', 'ar' => 'السطور التي ليس لها أي مستند فقط.'],
                default => null,
            },
            $period ? ['en' => self::PERIODS[$dataset][0], 'ar' => self::PERIODS[$dataset][1]] : null,
        ]));
    }

    private static function daysAhead(?string $from, ?string $to): int
    {
        $today = BusinessTime::today();
        $last = filled($to)
            ? CarbonImmutable::parse($to, BusinessTime::zone())
            : (filled($from) ? CarbonImmutable::parse($from, BusinessTime::zone()) : $today)->max($today)->addDays(self::DAYS_AHEAD);

        return max(0, (int) $today->diffInDays($last));
    }

    /** Whether a line falls in the period, or null where it carries no day to go by. */
    private static function inPeriod(object $row, ?string $from, ?string $to): ?bool
    {
        [$first, $last] = match (true) {
            // An entry is in force from the day it begins to the day it ends, and either can be open.
            $row instanceof ComplianceRecord => [$row->starts_on?->toDateString(), $row->ends_on?->toDateString()],
            $row instanceof DueItem => [$row->dueOn, $row->dueOn],
            $row instanceof ComplianceControl => array_fill(0, 2, $row->tests->first()?->tested_on?->toDateString()),
            $row instanceof ComplianceEvidence => array_fill(0, 2, $row->linked_at?->setTimezone(BusinessTime::zone())->toDateString()),
            default => array_fill(0, 2, $row->due_on?->toDateString()),
        };

        // With no first day written down, nobody can say what was in force before it was recorded.
        $unsaid = $row instanceof ComplianceRecord && $first === null && filled($to) && $to < $row->created_at->setTimezone(BusinessTime::zone())->toDateString();

        if ($unsaid || ($first === null && $last === null)) {
            return null;
        }

        return (blank($from) || $last === null || $last >= $from) && (blank($to) || $first === null || $first <= $to);
    }

    /**
     * How many lines have to be read for a report, before it is narrowed to anything but one area.
     *
     * @param  list<int>  $entities
     */
    public function linesBehind(array $entities, string $dataset, ?string $module = null): int
    {
        $of = static fn (Builder $all): int => $all->whereIn('legal_entity_id', $entities)
            ->when(filled($module) && $dataset !== self::EVIDENCE && $dataset !== self::CONTROLS, static fn (Builder $all): Builder => $all->where('module_key', $module))
            ->count();

        return match ($dataset) {
            self::REQUIREMENTS => $of(ComplianceRequirement::query()->current()),
            self::REGISTERS => $of(ComplianceRecord::query()->live()),
            self::CONTROLS => $of(ComplianceControl::query()->active()),
            self::EVIDENCE => $of(ComplianceEvidence::query()),
            // The days are those of both, and nobody knows how many fall in the period until they are read.
            self::DATES => $of(ComplianceRequirement::query()->current()) + $of(ComplianceRecord::query()->live()),
            default => 0,
        };
    }

    /** @return Collection<int, ComplianceRequirement> */
    private function requirements(LegalEntity $entity): Collection
    {
        return ComplianceRequirement::query()
            ->where('legal_entity_id', $entity->id)
            ->current()
            ->with(['jurisdiction', 'owner:id,name', 'ruleVersion', 'subject', 'currentAssessment'])
            ->withCount('evidence')
            ->orderBy('module_key')->orderBy('id')
            ->get()->toBase();
    }

    /** @return Collection<int, ComplianceRecord> */
    private function registers(LegalEntity $entity): Collection
    {
        return ComplianceRecord::query()
            ->where('legal_entity_id', $entity->id)
            ->live()
            ->with(['jurisdiction', 'owner:id,name', 'amounts', 'links', 'approval'])
            ->withCount('evidence')
            ->orderBy('module_key')->orderBy('kind')->orderBy('id')
            ->get()->toBase()
            // Every entry is asked what day it is for its company, and the company is at hand.
            ->each(static fn (ComplianceRecord $record): ComplianceRecord => $record->setRelation('legalEntity', $entity));
    }

    /** @return Collection<int, ComplianceControl> */
    private function controls(LegalEntity $entity): Collection
    {
        return ComplianceControl::query()
            ->where('legal_entity_id', $entity->id)
            ->active()
            ->with(['owner:id,name', 'tests' => static fn ($tests) => $tests->orderByDesc('tested_on')->orderByDesc('id')])
            ->withCount(['exceptions as open_failures' => static fn ($exceptions) => $exceptions->stillOpen()])
            ->orderBy('id')
            ->get()->toBase();
    }

    /** @return Collection<int, ComplianceEvidence> */
    private function evidence(LegalEntity $entity): Collection
    {
        return ComplianceEvidence::query()
            ->where('legal_entity_id', $entity->id)
            ->with(['document.attachment', 'linker:id,name', ...Supported::WITH])
            ->orderBy('legal_document_id')->orderBy('id')
            ->get()->toBase();
    }

    private static function moduleOf(object $row): string
    {
        return match (true) {
            $row instanceof DueItem => $row->module,
            $row instanceof ComplianceControl => Modules::INTERNAL_CONTROLS,
            $row instanceof ComplianceEvidence => Supported::by($row)->module,
            default => (string) $row->module_key,
        };
    }

    private static function statusOf(object $row): ?string
    {
        return match (true) {
            $row instanceof DueItem => $row->isOverdue() ? 'overdue' : 'ahead',
            $row instanceof ComplianceControl => $row->tests->first()?->result ?? self::NEVER_TESTED,
            $row instanceof ComplianceEvidence => $row->document?->state,
            default => $row->status,
        };
    }

    /** @return array<string, ReportColumn> */
    private function columns(string $dataset, ?User $reader): array
    {
        $module = new ReportColumn('module', 'text', 'Area', 'المجال', static fn (object $row): array => self::moduleWords(self::moduleOf($row)));
        $country = new ReportColumn('jurisdiction', 'text', 'Country', 'الدولة', static fn (object $row): ?array => $row->jurisdiction === null ? null
            : ['en' => $row->jurisdiction->name, 'ar' => $row->jurisdiction->name_ar ?? $row->jurisdiction->name]);
        $owner = new ReportColumn('owner', 'text', 'Owner', 'المسؤول', static fn (object $row): ?string => $row instanceof DueItem ? $row->ownerName : $row->owner?->name);
        $proof = new ReportColumn('evidence', 'number', 'Documents', 'المستندات', static fn (object $row): int => (int) $row->evidence_count);
        $title = static fn (object $row): array => ['en' => (string) $row->title, 'ar' => (string) ($row->title_ar ?? $row->title)];

        $stands = self::positions();

        $columns = match ($dataset) {
            self::REQUIREMENTS => [
                $module,
                new ReportColumn('title', 'text', 'Requirement', 'المتطلب', $title),
                new ReportColumn('subject', 'text', 'About', 'يتعلق بـ', static fn (ComplianceRequirement $row): ?array => $row->subject === null ? null
                    : ['en' => $row->subject->label, 'ar' => $row->subject->label_ar ?? $row->subject->label]),
                $country,
                new ReportColumn('source', 'text', 'Asked for by', 'مصدره', static fn (ComplianceRequirement $row): array => RequirementVocabulary::sourceLabels()[$row->source_class]),
                new ReportColumn('applicability', 'text', 'Applies', 'الانطباق', static fn (ComplianceRequirement $row): array => RequirementVocabulary::applicabilityLabels()[$row->applicability]),
                new ReportColumn('status', 'text', 'Status', 'الحالة', static fn (ComplianceRequirement $row): array => RequirementVocabulary::statusLabels()[$row->status]),
                new ReportColumn('assessed_on', 'date', 'Assessed on', 'تاريخ التقييم', static fn (ComplianceRequirement $row): ?string => $row->currentAssessment?->assessed_on?->toDateString()),
                new ReportColumn('due_on', 'date', 'Due', 'الموعد', static fn (ComplianceRequirement $row): ?string => $row->due_on?->toDateString()),
                $owner, $proof,
                new ReportColumn('rule_version', 'text', 'Rule version', 'نسخة القاعدة', static fn (ComplianceRequirement $row): ?string => $row->ruleVersion?->version_label),
            ],
            self::REGISTERS => [
                $module,
                new ReportColumn('kind', 'text', 'Register', 'السجل', static fn (ComplianceRecord $row): array => ['en' => (string) $row->definition()?->plural, 'ar' => (string) $row->definition()?->pluralAr]),
                new ReportColumn('label', 'text', 'Entry', 'القيد', static fn (ComplianceRecord $row): array => ['en' => (string) $row->label, 'ar' => (string) ($row->label_ar ?? $row->label)]),
                // A number on a document, except where the document is a person's.
                new ReportColumn('reference', 'text', 'Reference', 'المرجع', static fn (ComplianceRecord $row): ?string => $row->definition()?->namesPeople === true ? null : $row->reference),
                $country,
                new ReportColumn('status', 'text', 'Status', 'الحالة', static fn (ComplianceRecord $row): array => RecordVocabulary::statusLabels()[$row->status]),
                new ReportColumn('standing', 'text', 'Standing', 'الوضع', static fn (ComplianceRecord $row): array => RecordVocabulary::standingLabels()[$stands($row)->standing]),
                new ReportColumn('starts_on', 'date', 'From', 'من', static fn (ComplianceRecord $row): ?string => $row->starts_on?->toDateString()),
                new ReportColumn('ends_on', 'date', 'To', 'إلى', static fn (ComplianceRecord $row): ?string => $row->ends_on?->toDateString()),
                new ReportColumn('days_left', 'number', 'Days left', 'الأيام المتبقية', static fn (ComplianceRecord $row): ?int => $stands($row)->daysLeft),
                $owner, $proof,
            ],
            self::DATES => [
                new ReportColumn('due_on', 'date', 'Date', 'التاريخ', static fn (DueItem $row): string => $row->dueOn),
                new ReportColumn('days_left', 'number', 'Days left', 'الأيام المتبقية', static fn (DueItem $row): int => $row->daysLeft),
                new ReportColumn('event', 'text', 'What happens', 'ما يحدث', static fn (DueItem $row): array => ['en' => $row->event, 'ar' => $row->eventAr]),
                new ReportColumn('title', 'text', 'What it is about', 'ما يتعلق به', static fn (DueItem $row): array => ['en' => $row->title, 'ar' => $row->titleAr]),
                $module,
                new ReportColumn('reference', 'text', 'Reference', 'المرجع', static fn (DueItem $row): ?string => $row->reference),
                $owner,
                new ReportColumn('set_by_law', 'text', 'Set by a rule', 'حددته قاعدة', static fn (DueItem $row): bool => $row->setByLaw),
            ],
            self::CONTROLS => [
                new ReportColumn('title', 'text', 'Control', 'الضابط', $title),
                $owner,
                new ReportColumn('frequency', 'text', 'Tested', 'يُختبر', static fn (ComplianceControl $row): ?array => ControlVocabulary::frequencyLabels()[$row->test_frequency] ?? null),
                new ReportColumn('defined', 'text', 'Fully defined', 'مكتمل التعريف', static fn (ComplianceControl $row): bool => $row->isComplete()),
                new ReportColumn('last_tested_on', 'date', 'Last tested', 'آخر اختبار', static fn (ComplianceControl $row): ?string => $row->tests->first()?->tested_on?->toDateString()),
                // Never tested is not a control that worked, so it is said and not left blank.
                new ReportColumn('result', 'text', 'Result', 'النتيجة', static fn (ComplianceControl $row): array => ControlVocabulary::resultLabels()[$row->tests->first()?->result] ?? ['en' => 'Never tested', 'ar' => 'لم يُختبر قط']),
                new ReportColumn('open_failures', 'number', 'Failures still open', 'إخفاقات ما زالت مفتوحة', static fn (ComplianceControl $row): int => (int) $row->open_failures),
            ],
            self::EVIDENCE => $this->evidenceColumns($module, $reader),
        };

        return array_column(array_map(static fn (ReportColumn $column): array => [$column->key, $column], $columns), 1, 0);
    }

    /**
     * Where an entry stands, worked out once for each entry and the day once for each company: two columns
     * ask it of every row, and the registers of a business have tens of thousands.
     *
     * @return Closure(ComplianceRecord): RecordPosition
     */
    private static function positions(): Closure
    {
        /** @var WeakMap<ComplianceRecord, RecordPosition> $known */
        $known = new WeakMap;
        $today = [];

        return static function (ComplianceRecord $row) use ($known, &$today): RecordPosition {
            $day = $today[(int) $row->legal_entity_id] ??= RecordPosition::dayOf($row);

            return $known[$row] ??= RecordPosition::of($row, $day);
        };
    }

    /** @return list<ReportColumn> */
    private function evidenceColumns(ReportColumn $module, ?User $reader): array
    {
        $words = $reader === null ? null : DocumentDisclosure::visibleTo($reader);
        $title = static function (ComplianceEvidence $row) use ($words): ?array {
            $document = $row->document;

            return match (true) {
                $document === null, $words === null => null,
                ! $words->showsWordsOf($document) => ['en' => DocumentDisclosure::MASK, 'ar' => DocumentDisclosure::MASK],
                default => ['en' => (string) $document->title, 'ar' => (string) $document->title_ar],
            };
        };
        // That something rests on a paper is said to everybody. What is said of the paper goes with the paper.
        $where = static fn (Closure $said): Closure => static fn (ComplianceEvidence $row): mixed => $row->document !== null
            && $words !== null && $words->reaches($row->document) ? $said($row) : null;

        return [
            new ReportColumn('document', 'text', 'Document', 'المستند', $title),
            new ReportColumn('version', 'number', 'Version', 'النسخة', static fn (ComplianceEvidence $row): int => (int) $row->document_version),
            new ReportColumn('supports', 'text', 'What it supports', 'ما يثبته', static function (ComplianceEvidence $row): array {
                $supported = Supported::by($row);

                return ['en' => $supported->title, 'ar' => $supported->titleAr];
            }),
            new ReportColumn('supports_a', 'text', 'Relied on for', 'نوع ما يثبته', static function (ComplianceEvidence $row): array {
                $supported = Supported::by($row);

                return ['en' => $supported->sort, 'ar' => $supported->sortAr];
            }),
            $module,
            new ReportColumn('replaced', 'text', 'Replaced since', 'حلّ محله غيره', static fn (ComplianceEvidence $row): bool => $row->document !== null && $row->document->state !== LegalDocument::ACTIVE),
            new ReportColumn('file_held', 'text', 'File held', 'الملف محفوظ', static fn (ComplianceEvidence $row): bool => $row->document !== null && ! $row->document->bytesAreGone()),
            new ReportColumn('retain_until', 'date', 'Kept until', 'يُحفظ حتى', $where(static fn (ComplianceEvidence $row): ?string => $row->document?->retain_until?->toDateString())),
            new ReportColumn('on_hold', 'text', 'On legal hold', 'تحت حفظ قانوني', $where(static fn (ComplianceEvidence $row): bool => (bool) $row->document?->legal_hold)),
            new ReportColumn('linked_on', 'date', 'Relied on since', 'جرى الاستناد إليه في', static fn (ComplianceEvidence $row): ?string => $row->linked_at?->setTimezone(BusinessTime::zone())->toDateString()),
            new ReportColumn('linked_by', 'text', 'By', 'بواسطة', static fn (ComplianceEvidence $row): ?string => $row->linker?->name),
            new ReportColumn('sha256', 'text', 'Fingerprint of the file', 'بصمة الملف', $where(static fn (ComplianceEvidence $row): ?string => $row->document_sha256)),
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function moduleWords(string $key): array
    {
        $module = Modules::get($key);

        return ['en' => $module instanceof ComplianceModule ? $module->label : $key, 'ar' => $module instanceof ComplianceModule ? $module->labelAr : $key];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Evidence\EvidenceLinks;
use App\Domain\Legal\Modules\Notices\NoticeDisclosure;
use App\Domain\Legal\Modules\Records\ComplianceRecords;
use App\Domain\Legal\Modules\Records\PaperReading;
use App\Domain\Legal\Modules\Records\PaperReadings;
use App\Domain\Legal\Modules\Records\RecordDecision;
use App\Domain\Legal\Modules\Records\RecordDisclosure;
use App\Domain\Legal\Modules\Records\RecordField;
use App\Domain\Legal\Modules\Records\RecordFindings;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use App\Domain\Legal\Modules\Records\RecordVocabulary as Words;
use App\Domain\Legal\Modules\Requirements\RequirementDisclosure;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\WorkAbout;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalDocumentView;
use App\Http\Support\ListAcross;
use App\Http\Support\SpokenValidator;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Every register of every compliance module, through one set of endpoints.
 *
 * What a register holds is its declaration's business. This controller knows only that a record is
 * kept, replaced by a later version, confirmed, decided on and backed by documents.
 */
class ComplianceRegisterController extends Controller
{
    use AnswersForCompliance;

    public function __construct(
        private readonly ComplianceRecords $records,
        private readonly EvidenceLinks $evidence,
        private readonly TaskBoard $tasks,
        private readonly AuditLogger $audit,
        private readonly PaperReadings $readings,
        private readonly LegalDocumentView $papers,
    ) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        [$rows, $meta] = $this->register($request, [$entity]);

        return response()->json(['data' => $rows, 'meta' => ['legal_entity_id' => (int) $entity->id] + $meta]);
    }

    /**
     * What is on these registers for every company that was asked about. A module that is named is
     * described with it, because no page of one company does that here.
     */
    public function across(Request $request, ListAcross $lists): JsonResponse
    {
        $named = $request->input('module');
        $module = is_string($named) ? ComplianceModuleRegistry::get($named) : null;
        abort_unless($module === null || $this->mayRead($module, $this->reader($request)), 403);

        return $lists->over($request, function (array $companies, int $off) use ($request, $module): JsonResponse {
            [$rows, $meta, $counted] = $this->register($request, $companies);

            return response()->json([
                'data' => ListAcross::naming($companies, $rows),
                'meta' => [
                    ...($module === null ? [] : [
                        'module' => array_intersect_key($module->toArray(), array_flip(['key', 'label', 'label_ar', 'about', 'about_ar', 'serves_every_entity', 'record_kinds'])),
                        'registers' => array_values(array_map(static fn (RecordKind $kind): array => $kind->toArray(), $module->kinds())),
                    ]),
                    ...array_intersect_key($meta, array_flip(['may_read_people', 'may_read_money'])),
                    ...ListAcross::pages($meta['total'], $meta['page'], $meta['per_page']),
                    ...ListAcross::about(ListAcross::counting($companies, $counted), $off),
                ],
            ]);
        });
    }

    /**
     * One page of what is on the registers of these companies, each line judged by its own company's day.
     *
     * @param  list<LegalEntity>  $companies
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>, 2: array<int, array{live: int, ended: int, expired: int, names_no_place: int, names_no_activity: int, on_file: object}>} the lines, what holds for them all, and what was counted for each company
     */
    private function register(Request $request, array $companies): array
    {
        $data = $request->validate([
            'kind' => ['sometimes', 'string', 'in:'.implode(',', array_keys(RecordKindRegistry::all()))],
            'module' => ['sometimes', 'string', 'in:'.implode(',', array_keys(ComplianceModuleRegistry::every()))],
            'parent_record_id' => ['sometimes', 'integer'],
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            // By the answer of one of the register's own closed lists: a language, a type, a class.
            'filter' => ['sometimes', 'array', 'max:4'],
            'filter.*' => ['string', 'max:64'],
            'include_ended' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', Words::STATUSES)],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'activity_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        $reader = $this->reader($request);
        $disclosure = RecordDisclosure::visibleTo($reader);
        $search = trim((string) ($data['search'] ?? ''));
        $chosen = $this->choicesOf($data['kind'] ?? null, $data['filter'] ?? []);

        $registers = ComplianceRecord::query()
            ->whereIn('legal_entity_id', ListAcross::numbers($companies))
            ->whereIn('module_key', $this->readableModules($reader))
            ->when($data['kind'] ?? null, fn (Builder $q, string $kind) => $q->where('kind', $kind))
            ->when($data['module'] ?? null, fn (Builder $q, string $module) => $q->where('module_key', $module))
            ->when($data['parent_record_id'] ?? null, fn (Builder $q, int $id) => $q->where('parent_record_id', $id))
            ->when($chosen !== [], function (Builder $q) use ($chosen): void {
                foreach ($chosen as $field => $value) {
                    $q->where('data->'.$field, $value);
                }
            })
            // Titles and reference numbers only. A name inside a record is encrypted, and finding
            // it here would tell a reader it is there.
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $any) => $any
                ->where('label', 'ilike', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('label_ar', 'ilike', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('reference', 'ilike', '%'.addcslashes($search, '%_\\').'%')));

        [$place, $activity] = [$data['jurisdiction_id'] ?? null, $data['activity_code'] ?? null];
        $scope = (clone $registers)
            ->when($place, fn (Builder $q, int|string $id) => $q->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $id)))
            ->when($activity, fn (Builder $q, string $code) => $q->where('activity_code', $code));

        // One state that was asked for is shown, whether or not what has ended is among the rest.
        $page = (clone $scope)
            ->when($data['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when(! $request->boolean('include_ended') && ($data['status'] ?? null) === null, fn (Builder $q) => $q->live())
            ->with(RecordDisclosure::WITH)
            // What has a date first, soonest first; then the newest.
            ->orderByRaw('ends_on IS NULL, ends_on')
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 50));

        $clock = new EntityClock;
        [$today, $counted] = [[], []];

        foreach ($companies as $company) {
            $id = (int) $company->id;
            $today[$id] = $clock->today($company);
            $its = static fn (): Builder => (clone $scope)->where('legal_entity_id', $id);
            $whole = static fn (): Builder => (clone $registers)->where('legal_entity_id', $id);
            $counted[$id] = [
                'live' => $its()->live()->count(),
                'ended' => $its()->whereNotIn('status', Words::LIVE)->count(),
                'expired' => $its()->live()->whereDate('ends_on', '<', $today[$id]->toDateString())->count(),
                // Left out by a country or an activity because nobody wrote one on them, and so not ruled out by it.
                'names_no_place' => $place === null ? 0 : $whole()->live()->whereNull('jurisdiction_id')->count(),
                'names_no_activity' => $activity === null ? 0 : $whole()->live()->whereNull('activity_code')->count(),
                // By register, whatever became of the entry and wherever it is: which of them hold anything.
                'on_file' => (object) $whole()->toBase()
                    ->groupBy('kind')->selectRaw('kind, count(*) as n')->pluck('n', 'kind')->map(static fn (mixed $n): int => (int) $n)->all(),
            ];
        }

        $unread = $this->readings->waitingIn(array_filter(
            $page->items(), fn (ComplianceRecord $record): bool => $record->document !== null && $this->papers->reaches($record->document),
        ));

        return [
            array_map(static function (ComplianceRecord $record) use ($disclosure, $today, $unread): array {
                $line = ['legal_entity_id' => (int) $record->legal_entity_id] + $disclosure->line($record, $today[(int) $record->legal_entity_id]);

                if (isset($unread[(int) $record->id])) {
                    $line['findings'][] = RecordFindings::readInItsPaper($unread[(int) $record->id]);
                }

                return $line;
            }, $page->items()),
            [
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'pages' => $page->lastPage(),
                // Of the one company the list is of.
                ...(count($companies) === 1 ? array_diff_key($counted[(int) $companies[0]->id], ['on_file' => true]) : []),
                'may_read_people' => $disclosure->people,
                'may_read_money' => $disclosure->money,
            ],
            $counted,
        ];
    }

    public function show(Request $request, LegalEntity $entity, ComplianceRecord $record): JsonResponse
    {
        $this->reachable($request, $entity, $record);

        $reader = $this->reader($request);

        if ($record->personal_data !== null && RecordDisclosure::visibleTo($reader)->people) {
            // Who opened somebody's details is part of looking after them.
            $this->audit->log('legal.record.people_read', $record, [], [
                'legal_entity_id' => (int) $entity->id, 'kind' => $record->kind,
            ], $reader);
        }

        return $this->answer($request, $record);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'max:32'],
            'parent_record_id' => ['sometimes', 'nullable', 'integer'],
            'provenance' => ['sometimes', 'string', 'max:16'],
            'confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],
            ...self::sharedRules(),
        ]);

        $kind = RecordKindRegistry::get($data['kind']);

        if ($kind !== null) {
            abort_unless($this->mayRead($this->moduleOr404($kind->module), $this->reader($request)), 403);
        }

        [$record, $problems] = $this->records->create($entity, $data, $this->reader($request));

        return $record === null ? $this->refused($problems, $kind) : $this->answer($request, $record, 201);
    }

    /**
     * The form of an entry about a contract that is on file, with what its paper was read to say.
     *
     * Nothing is written. Whoever records the contract sees each value in its box and saves the
     * entry themselves, and what else was read waits on the entry's own page.
     */
    public function beginFromPaper(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->papers->admit($entity, $document);

        $reader = $this->reader($request);
        $kind = RecordKindRegistry::get('contract');
        abort_unless($kind !== null && $this->mayRead($this->moduleOr404($kind->module), $reader), 403);

        // A paper that may name somebody is shown by its number to whoever may not read the name.
        $mention = $this->papers->mentions([$document], $reader)[0] ?? null;
        $people = RecordDisclosure::visibleTo($reader)->people;
        $first = [
            'legal_document_id' => (int) $document->id,
            'fields' => $people ? $this->readings->toBeginWith($document, $kind, $people) : [],
        ];

        return response()->json(['data' => [
            'definition' => $kind->toArray(),
            'document' => $mention,
            'begins_with' => $people && $document->title !== null ? ['label' => $document->title, 'label_ar' => $document->title_ar, ...$first] : $first,
        ]]);
    }

    public function update(Request $request, LegalEntity $entity, ComplianceRecord $record): JsonResponse
    {
        $this->reachable($request, $entity, $record);

        [$revised, $problems] = $this->records->revise($record, $request->validate(self::sharedRules()), $this->reader($request));

        return $revised === null ? $this->refused($problems, $record->definition()) : $this->answer($request, $revised);
    }

    /** Record a new version and keep the old one readable. */
    public function supersede(Request $request, LegalEntity $entity, ComplianceRecord $record): JsonResponse
    {
        $this->reachable($request, $entity, $record);

        [$next, $problems] = $this->records->supersede($record, $request->validate(self::sharedRules()), $this->reader($request));

        return $next === null ? $this->refused($problems, $record->definition()) : $this->answer($request, $next, 201);
    }

    public function move(Request $request, LegalEntity $entity, ComplianceRecord $record): JsonResponse
    {
        $this->reachable($request, $entity, $record);

        $data = $request->validate(['status' => ['required', 'string', 'in:'.implode(',', Words::STATUSES)]]);
        [$moved, $problems] = $this->records->move($record, $data['status'], $this->reader($request));

        return $moved === null ? $this->refused($problems, $record->definition()) : $this->answer($request, $moved);
    }

    /** A person says that what a machine read out of a document is right. */
    public function confirm(Request $request, LegalEntity $entity, ComplianceRecord $record): JsonResponse
    {
        $this->reachable($request, $entity, $record);

        [$confirmed, $problems] = $this->records->confirm($record, $this->reader($request));

        return $confirmed === null ? $this->refused($problems, $record->definition()) : $this->answer($request, $confirmed);
    }

    /** Ask for a decision. Whoever decides does it on the shared approvals page, and is somebody else. */
    public function askForDecision(Request $request, LegalEntity $entity, ComplianceRecord $record): JsonResponse
    {
        $this->reachable($request, $entity, $record);

        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']]);
        [$asked, $problems] = $this->records->askForDecision($record, $this->reader($request), $data['note'] ?? null);

        return $asked === null ? $this->refused($problems, $record->definition()) : $this->answer($request, $asked, 201);
    }

    /**
     * Take over one thing that was read in the entry's paper, or say that the entry stays as it is.
     *
     * Named by the fingerprint the page was shown, so that a page left open cannot take over what
     * the paper is no longer read to say.
     */
    public function compare(Request $request, LegalEntity $entity, ComplianceRecord $record): JsonResponse
    {
        $this->reachable($request, $entity, $record);
        abort_unless($record->legal_document_id !== null && $this->papers->opens((int) $record->legal_document_id), 404);

        $data = $request->validate([
            'about' => ['required', 'string', 'max:48'],
            'reading' => ['required', 'string', 'size:64'],
            'outcome' => ['required', 'string', 'in:taken,left'],
            // What a clause's own entry says, as the person who read the passage puts it.
            'label' => ['sometimes', 'nullable', 'string', 'max:255'],
            'label_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'owner_user_id' => ['sometimes', 'nullable', 'integer'],
            'fields' => ['sometimes', 'array'],
        ]);

        [$compared, $problems] = $data['outcome'] === 'taken'
            ? $this->readings->take($record, $data['about'], $data['reading'], $data, $this->reader($request))
            : $this->readings->leave($record, $data['about'], $data['reading'], $this->reader($request));

        return $compared === null
            ? $this->refused($problems, RecordKindRegistry::get($data['about']) ?? $record->definition())
            : $this->answer($request, $compared);
    }

    public function attach(Request $request, LegalEntity $entity, ComplianceRecord $record): JsonResponse
    {
        $this->reachable($request, $entity, $record);

        $data = $request->validate([
            'legal_document_id' => ['required', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        [$link, $problems] = $this->evidence->link($record, (int) $data['legal_document_id'], $data['note'] ?? null, $this->reader($request));

        return $link === null ? $this->refused($problems) : $this->answer($request, $record->refresh(), 201);
    }

    public function detach(Request $request, LegalEntity $entity, ComplianceRecord $record, ComplianceEvidence $evidence): JsonResponse
    {
        $this->reachable($request, $entity, $record);
        // The paper an entry is read from goes when the entry names another, and not from here.
        abort_unless((int) $evidence->compliance_record_id === (int) $record->id
            && $evidence->legal_document_id !== $record->legal_document_id, 404);

        $problems = $this->evidence->unlink($evidence, $this->reader($request));

        return $problems === [] ? $this->answer($request, $record->refresh()) : $this->refused($problems);
    }

    public function reviewTask(Request $request, LegalEntity $entity, ComplianceRecord $record): JsonResponse
    {
        $this->reachable($request, $entity, $record);

        // The register's own name for a person's entry, never the person's.
        [$task, $problems] = $this->openReviewTask($request, $entity, $record, (string) $record->label, $this->tasks);

        return $task === null
            ? $this->refused($problems)
            : response()->json(['data' => ['task_id' => (int) $task->id, 'state' => $task->state]], 201);
    }

    /**
     * Only a closed list of the register asked about, and never one that describes a person.
     *
     * @param  array<string, string>  $filter
     * @return array<string, string>
     */
    private function choicesOf(?string $kind, array $filter): array
    {
        $declared = $kind === null ? null : RecordKindRegistry::get($kind);

        foreach ($filter as $key => $value) {
            $field = $declared?->field((string) $key);

            if ($field === null || $field->type !== RecordField::CHOICE || $field->personal || ! isset($field->options[$value])) {
                throw ValidationException::withMessages(['filter.'.$key => __('validation.in', ['attribute' => SpokenValidator::nameOf((string) $key)])]);
            }
        }

        return $filter;
    }

    private function reachable(Request $request, LegalEntity $entity, ComplianceRecord $record): void
    {
        $this->sameEntity($entity, $record);
        abort_unless($this->mayRead($this->moduleOr404((string) $record->module_key), $this->reader($request)), 403);
    }

    private function answer(Request $request, ComplianceRecord $record, int $status = 200): JsonResponse
    {
        $reader = $this->reader($request);
        $records = RecordDisclosure::visibleTo($reader);
        $requirements = RequirementDisclosure::visibleTo($reader);
        $notices = NoticeDisclosure::visibleTo($reader);

        $record->load(RecordDisclosure::WITH);
        $children = $record->children()->with(RecordDisclosure::WITH)->orderBy('id')->get();
        $about = $record->requirements()->with(RequirementDisclosure::WITH)->orderBy('id')->get();
        $drafts = ComplianceNotice::query()
            ->where('legal_entity_id', $record->legal_entity_id)
            ->where('compliance_record_id', $record->id)
            ->with(NoticeDisclosure::WITH)
            ->orderByDesc('id')
            ->get();

        $body = [
            'data' => [
                ...$records->full($record),
                'definition' => $record->definition()?->toArray(),
                // What may be recorded under it, declared the way its own fields are.
                'registers_under' => array_values(array_map(
                    static fn (RecordKind $kind): array => $kind->toArray(), RecordKindRegistry::under((string) $record->kind),
                )),
                'under_it' => $children->map(static fn (ComplianceRecord $child): array => $records->line($child))->values()->all(),
                'requirements' => $about->map(static fn (ComplianceRequirement $row): array => $requirements->line($row))->values()->all(),
                'notices' => $drafts->map(static fn (ComplianceNotice $notice): array => $notices->payload($notice))->values()->all(),
                'from_its_paper' => $this->fromItsPaper($record, $records->people),
                'may' => $this->openMoves($record),
                // Who was asked to review it, by when, and whether they did.
                'work' => WorkAbout::of($record, $reader),
            ],
            'meta' => [
                'legal_entity_id' => (int) $record->legal_entity_id,
                'may_read_people' => $records->people,
                'may_read_money' => $records->money,
                'notices' => $record->definition()?->notices === [] ? null : NoticeDisclosure::words(),
                'words' => self::requirementWords(),
            ],
        ];

        return $status === 201 ? response()->json($body, 201) : response()->json($body);
    }

    /**
     * What was read in the paper this entry rests on, beside what the entry says.
     *
     * The words of a paper, and what was read out of them, are for whoever may read the names in
     * them. Anybody else is told how much waits, and not what.
     *
     * @return array<string, mixed>|null
     */
    private function fromItsPaper(ComplianceRecord $record, bool $people): ?array
    {
        $kind = $record->definition();

        if ($kind === null || ! $record->isLive() || $record->legal_document_id === null
            || $record->document === null || ! $this->papers->reaches($record->document)) {
            return null;
        }

        $readings = $this->readings->of($record);

        return [
            'read' => $this->readings->wereRead($record),
            'withheld' => ! $people,
            'waiting' => PaperReadings::waiting($readings),
            'readings' => $people ? array_map(static fn (PaperReading $one): array => $one->toArray($kind), $readings) : [],
        ];
    }

    /**
     * What can be done from here, so a page offers that and nothing it would have to refuse.
     *
     * @return array<string, mixed>
     */
    private function openMoves(ComplianceRecord $record): array
    {
        $kind = $record->definition();
        $replaced = $record->status === Words::SUPERSEDED;
        $live = $record->isLive() && ! $replaced;
        $decision = $kind?->decided === true ? RecordDecision::of($record)->state : null;
        $relied = $kind?->versioned === true && $this->records->isReliedOn($record);

        return [
            'revise' => $live && ! $relied,
            'supersede' => $live && $kind?->versioned === true,
            'confirm' => $record->awaitsConfirmation(),
            'ask_for_decision' => $live && ! $record->awaitsConfirmation()
                && in_array($decision, [Words::DECISION_NONE, Words::DECISION_REFUSED], true),
            'move_to' => $replaced ? [] : array_values(array_diff($kind?->statuses ?? [], [$record->status])),
            'draft_notice' => $live ? ($kind?->notices ?? []) : [],
        ];
    }

    /** @return array<string, list<string>> */
    private static function sharedRules(): array
    {
        return [
            'label' => ['sometimes', 'nullable', 'string', 'max:255'],
            'label_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'authority_id' => ['sometimes', 'nullable', 'integer'],
            'activity_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'owner_user_id' => ['sometimes', 'nullable', 'integer'],
            'retain_until' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
            // The words of the paper an entry was read from.
            'citation' => ['sometimes', 'nullable', 'string', 'max:4000'],
            // Read by the register's own declaration, which is stricter than a rule here could be.
            'fields' => ['sometimes', 'array'],
        ];
    }
}

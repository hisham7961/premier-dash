<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Books\BooksInTurn;
use App\Domain\Legal\Calendar\Dates\ApprovalDates;
use App\Domain\Legal\Capabilities\PagesOfParts;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Worded;
use App\Domain\Support\PeriodName;
use App\Models\Approval;
use App\Models\ClosingBlocker;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAdviceRequest;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationEscalation;
use App\Models\ProductComplianceProfile;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What waits for one person: the work given to them, the decisions they may take, and the duties
 * they were asked to step in on. And everybody's work, for whoever gives it out.
 *
 * It lists what is already on record elsewhere and keeps nothing. Finishing a task, deciding a
 * request and answering an escalation each happen where they always did. What belongs to a part of
 * the centre that is turned off is not listed: its pages are not there, and it comes back with them.
 */
final class Inbox
{
    public const TASK = 'task';

    public const DECISION = 'decision';

    public const STEP_IN = 'step_in';

    /** @var list<string> */
    public const KINDS = [self::TASK, self::DECISION, self::STEP_IN];

    public const OVERDUE = 'overdue';

    public const THIS_WEEK = 'next_7_days';

    public const THIS_MONTH = 'next_30_days';

    public const LATER = 'later';

    public const NO_DATE = 'no_date';

    /** @var list<string> the most pressing first */
    public const DUE = [self::OVERDUE, self::THIS_WEEK, self::THIS_MONTH, self::LATER, self::NO_DATE];

    /** What a decision and an escalation are until somebody acts: a task says more about itself. */
    public const WAITING = 'waiting';

    /** @var list<string> */
    public const STATES = [Task::OPEN, Task::IN_PROGRESS, Task::BLOCKED, self::WAITING];

    public const LIMIT = 500;

    /** @var list<string> what everybody's work can be narrowed to: what is still to do, and what was finished */
    public const WORK_STATES = [...Task::LIVE, ...Task::SETTLED];

    /** How many rows of everybody's work are one page, unless somebody asks for more or fewer. */
    public const PAGE = 25;

    /** @var array<int, ?LegalEntity> */
    private array $entities = [];

    /** @var array<int, string> */
    private array $today = [];

    public function __construct(
        private readonly LegalEntityContext $context,
        private readonly ApprovalGate $gate,
        private readonly RequestsOutOfReach $elsewhere,
        private readonly PagesOfParts $pages,
        private readonly EntityClock $clock = new EntityClock,
    ) {}

    /**
     * @param  array{kind?: ?string, due?: ?string, state?: ?string, entity?: ?int, company?: ?int, jurisdiction?: ?int}  $only
     * @return array{items: list<array<string, mixed>>, counts: array<string, int>, in_view: int}
     */
    public function of(User $reader, array $only = []): array
    {
        $this->look();

        $inView = $this->all($reader);
        $all = $this->belongingTo($inView, $only);

        // Counted before the kind, the state and the date narrow the list, so that a reader who has
        // narrowed it still sees what they are not looking at.
        $counts = ['total' => count($all)];

        foreach (['kind' => self::KINDS, 'due' => self::DUE] as $by => $values) {
            foreach ($values as $value) {
                $counts[$value] = count(array_filter($all, static fn (array $item): bool => $item[$by] === $value));
            }
        }

        $items = array_values(array_filter($all, static fn (array $item): bool => (($only['kind'] ?? null) === null || $item['kind'] === $only['kind'])
            && (($only['due'] ?? null) === null || $item['due'] === $only['due'])
            && (($only['state'] ?? null) === null || $item['state'] === $only['state'])));

        usort($items, self::byDay(...));

        return [
            'items' => $this->worded(array_slice($items, 0, self::LIMIT)),
            'counts' => $counts,
            // Before anything narrowed it. What waits beyond that is in companies nobody chose.
            'in_view' => count($inView),
        ];
    }

    /**
     * Everybody's work: who has each piece and by when, and what nobody has.
     *
     * Only work. A decision is taken by whoever may, and a request to step in is one person's to answer.
     * The counts, the people and the kinds are of all that is still to do for the entity, the company and
     * the place asked about, so that they stand still while the list is narrowed further.
     *
     * @param  array{assigned_to?: ?int, unassigned?: bool, work?: ?string, state?: ?string, due?: ?string, entity?: ?int, company?: ?int, jurisdiction?: ?int}  $only
     * @return array{items: list<array<string, mixed>>, total: int, is_cut: bool, counts: array<string, int>, people: list<int>, works: list<string>}
     */
    public function everybodys(User $reader, array $only = [], int $page = 1, int $perPage = self::PAGE): array
    {
        $this->look();

        $toDo = $this->belongingTo($this->open($this->tasks($reader, Task::query()->live())), $only);
        $of = static fn (string $by, mixed $value): int => count(array_filter($toDo, static fn (array $item): bool => $item[$by] === $value));
        $counts = ['total' => count($toDo), 'unassigned' => $of('who_has_it', null)];

        foreach (['state' => Task::LIVE, 'due' => self::DUE] as $by => $values) {
            foreach ($values as $value) {
                $counts[$value] = $of($by, $value);
            }
        }

        $settled = in_array($only['state'] ?? null, Task::SETTLED, true);
        // The latest of what is over. What is older is found by narrowing the list.
        $over = $settled
            ? $this->tasks($reader, $this->over($only)->orderByDesc('updated_at')->orderByDesc('id')->limit(self::LIMIT))
            : [];
        $rows = $settled ? $this->belongingTo($this->open($over), $only) : $toDo;

        $items = array_values(array_filter($rows, static fn (array $item): bool => (($only['assigned_to'] ?? null) === null || ($item['holder']['id'] ?? null) === $only['assigned_to'])
            && (! ($only['unassigned'] ?? false) || $item['who_has_it'] === null)
            && (($only['work'] ?? null) === null || $item['work'] === $only['work'])
            && (($only['due'] ?? null) === null || $item['due'] === $only['due'])
            && (($only['state'] ?? null) === null || $item['state'] === $only['state'])));

        if (! $settled) {
            usort($items, self::byDay(...));
        }

        return [
            'items' => $this->worded(array_slice($items, (max(1, $page) - 1) * $perPage, $perPage)),
            'total' => count($items),
            'is_cut' => count($over) === self::LIMIT,
            'counts' => $counts,
            'people' => array_values(array_unique(array_filter(array_map(static fn (array $item): ?int => $item['holder']['id'] ?? null, $toDo)))),
            'works' => array_values(array_intersect(Task::KINDS, array_column($toDo, 'work'))),
        ];
    }

    /**
     * What is over, narrowed before it is cut to the latest, so that asking for one company's or one
     * person's finds theirs however much of everybody else's is newer.
     *
     * @param  array<string, mixed>  $only
     * @return Builder<Task>
     */
    private function over(array $only): Builder
    {
        $within = ($only['jurisdiction'] ?? null) === null ? null : Jurisdiction::idsWithin((int) $only['jurisdiction']);
        $company = $only['company'] ?? null;

        return Task::query()->where('state', $only['state'])
            ->when($only['assigned_to'] ?? null, static fn (Builder $query, int $who): Builder => $query->where('assigned_to', $who))
            ->when($only['unassigned'] ?? false, static fn (Builder $query): Builder => $query->heldByNobody())
            ->when($only['work'] ?? null, static fn (Builder $query, string $kind): Builder => $query->where('kind', $kind))
            ->when($only['entity'] ?? null, static fn (Builder $query, int $id): Builder => $query->where('legal_entity_id', $id))
            ->when($company !== null, fn (Builder $query): Builder => $query->where(fn (Builder $either): Builder => $either
                ->where('company_id', $company)
                ->orWhere(fn (Builder $entitys): Builder => $entitys->whereNull('company_id')->whereIn('legal_entity_id', $this->holding((int) $company)))))
            // The place it names, else where its entity is registered.
            ->when($within !== null, fn (Builder $query): Builder => $query->where(fn (Builder $either): Builder => $either
                ->whereIn('jurisdiction_id', $within)
                ->orWhere(fn (Builder $entitys): Builder => $entitys->whereNull('jurisdiction_id')->whereIn('legal_entity_id', array_keys(array_filter(
                    $this->entities,
                    static fn (?LegalEntity $entity): bool => $entity?->jurisdiction_id !== null && in_array((int) $entity->jurisdiction_id, $within, true),
                ))))));
    }

    /** The entities in view, each with the place whose clock says what is late. */
    private function look(): void
    {
        $this->entities = LegalEntity::query()->whereKey($this->context->ids())->with('jurisdiction')->get()->keyBy('id')->all();
    }

    /**
     * How near each is, and only those of the entity, the company and the place asked about.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $only
     * @return list<array<string, mixed>>
     */
    private function belongingTo(array $items, array $only): array
    {
        $company = $only['company'] ?? null;
        $entity = $only['entity'] ?? null;
        $ofTheCompany = $company === null ? [] : $this->holding($company);
        $within = ($only['jurisdiction'] ?? null) === null ? null : Jurisdiction::idsWithin((int) $only['jurisdiction']);

        return array_values(array_filter(
            array_map(fn (array $item): array => [...$item, 'due' => $this->dueState($item['on'], $item['entity_id'])], $items),
            fn (array $item): bool => ($entity === null || $item['entity_id'] === $entity)
                && ($within === null || in_array($this->placeOf($item), $within, true))
                && ($company === null || $item['company_id'] === $company
                    || ($item['company_id'] === null && in_array($item['entity_id'], $ofTheCompany, true))),
        ));
    }

    /**
     * By the date that matters, and what has none by how long it has waited.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private static function byDay(array $a, array $b): int
    {
        return [$a['on'] === null, $a['on'], $a['since'], $a['id']] <=> [$b['on'] === null, $b['on'], $b['since'], $b['id']];
    }

    /**
     * How much waits for this reader in all they may open, whichever companies they are looking at.
     *
     * For the one entry of the menu, which stands beside every page. It is counted from the rows the
     * list is made of, so the two cannot disagree.
     */
    public function waiting(User $reader): int
    {
        return $reader->hasPermission(Permissions::LEGAL_VIEW)
            ? $this->context->runOverGranted($reader, fn (): int => count($this->all($reader)))
            : 0;
    }

    /** @return list<array<string, mixed>> what waits in the entities in view, before anything narrows it */
    private function all(User $reader): array
    {
        // The count for the menu is of all the reader may open, which is most often what is in view.
        return $this->context->once('what waits for '.$reader->id, fn (): array => $this->open([
            ...$this->tasks($reader, Task::query()->live()->assignedTo((int) $reader->id)),
            ...$this->decisions($reader),
            ...$this->escalations($reader),
        ]));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>> without what belongs to a part of the centre that is turned off
     */
    private function open(array $items): array
    {
        return array_values(array_filter(
            $items,
            fn (array $item): bool => $this->pages->isOpen($item['record'] ?? $item['link'], $item['entity_id'], $item['company_id']),
        ));
    }

    /**
     * @param  Builder<Task>  $which
     * @return list<array<string, mixed>>
     */
    private function tasks(User $reader, Builder $which): array
    {
        $items = [];
        $tasks = $which->withSubjectNamed()->with(['assigner:id,name', 'assignee:id,name,is_active,deleted_at', 'completer:id,name'])->get();
        $this->readElsewhere($reader, $tasks);
        $closed = WorkIsAbout::to($reader)->closedAmong($tasks);

        foreach ($tasks as $task) {
            // Some work says who a dispute is with, whose bill it is about or who was hurt, and some what stands
            // in a record that is closed to this reader. It still has
            // to be done, so it is listed with its words withheld and not left out.
            $withheld = isset($closed[(int) $task->id]);
            $target = $task->target_on?->toDateString();
            $statutory = $task->statutoryDueOn();
            $duty = $task->subject instanceof LegalObligation ? $task->subject : null;

            $items[] = [
                'kind' => self::TASK,
                'id' => (int) $task->id,
                'title' => $withheld ? null : $task->called(),
                'is_title_withheld' => $withheld,
                // What was typed says what to do. The duty it is for says whose return and which one, a product's
                // file which product and where, and a closing which period of whose books.
                'about' => ($duty ?? ($task->subject instanceof ProductComplianceProfile ? $task->subject : null))?->called()
                    ?? self::closingBehind($task),
                'period_key' => $duty?->period_key,
                // Some work ends with what it is about, or with what proves it, and is finished there.
                'closes_here' => ! in_array($task->kind, [...Task::CLOSES_WITH_ITS_SUBJECT, ...Task::CLOSES_ON_EVIDENCE], true),
                'may_hand_on' => WorkHolder::mayHandOn($reader, (string) $task->kind),
                'detail' => $withheld ? null : $task->detail,
                'what' => TaskSubjects::called((string) $task->kind),
                'work' => (string) $task->kind,
                // An employee has no number among the people, and is marked as one in its name.
                'holder' => $task->assignee === null ? ($task->assigned_deployment_id === null ? null : ['id' => null, 'name' => (string) WhoHasIt::named($task, $reader), 'has_left' => false]) : [
                    'id' => (int) $task->assignee->id,
                    'name' => (string) $task->assignee->name,
                    // Work on the list of somebody who no longer signs in is nobody's.
                    'has_left' => ! $task->assignee->is_active || $task->assignee->trashed(),
                ],
                'who_has_it' => WhoHasIt::of($task, $reader),
                'hand_on' => WorkHolder::handOn($task, $reader),
                'finished' => $task->completed_at === null ? null : [
                    'at' => $task->completed_at->toIso8601String(),
                    'by' => WhoHasIt::finishedBy($task, $reader),
                    'note' => $withheld ? null : $task->completion_note,
                ],
                'state' => (string) $task->state,
                'blocked_reason' => $withheld ? null : $task->blocked_reason,
                'on' => self::earlier($target, $statutory),
                'target_on' => $target,
                'statutory_due_on' => $statutory,
                'deadline_absence' => $task->deadlineAbsence(),
                'since' => ($task->assigned_at ?? $task->created_at)?->toIso8601String(),
                // What the officer gave says so by its mark, and not by the name of whoever let it work.
                'from' => $task->wasGivenByTheOfficer() ? null : $task->assigner?->only(['id', 'name']),
                'entity_id' => $task->legal_entity_id === null ? null : (int) $task->legal_entity_id,
                'company_id' => $task->company_id === null ? null : (int) $task->company_id,
                'place_id' => $task->jurisdiction_id,
                'link' => RecordPage::ofWork($task),
            ];
        }

        return $items;
    }

    /**
     * What work on a product is about, while its reader looks at another company.
     *
     * One company keeps such a record, and the work on it stays on the list. Without this the list would
     * say that what it is about is closed to somebody who may open it. It is read over all they may open,
     * so what is closed to them stays so.
     *
     * @param  Collection<int, Task>  $tasks
     */
    private function readElsewhere(User $reader, Collection $tasks): void
    {
        $elsewhere = $tasks->filter(static fn (Task $task): bool => $task->subject === null
            && in_array($task->subject_type, RecordPage::KEPT_BY_ONE_COMPANY, true));

        if ($elsewhere->isEmpty()) {
            return;
        }

        $read = $this->context->runOverGranted(
            $reader,
            static fn (): Collection => Task::query()->withSubjectNamed()->findMany($elsewhere->modelKeys()),
        )->keyBy('id');

        foreach ($elsewhere as $task) {
            $task->setRelation('subject', $read->get($task->id)?->subject);
        }
    }

    /**
     * The period that waits for this piece of work. What the closing itself asks for is given to
     * somebody who opens those books. An adviser's question is given under an engagement, so there the
     * books are asked about.
     *
     * @return array{en: string, ar: string}|null
     */
    private static function closingBehind(Task $task): ?array
    {
        $period = match (true) {
            $task->subject instanceof ClosingBlocker => $task->subject->period,
            $task->subject instanceof LegalAdviceRequest && $task->subject->closing?->book()->isHeld() === true => $task->subject->closing,
            default => null,
        };

        return $period === null ? null : [
            'en' => implode(', ', array_filter([PeriodName::of($period, 'en'), $period->books('en')])),
            'ar' => implode('، ', array_filter([PeriodName::of($period, 'ar'), $period->books('ar')])),
        ];
    }

    /**
     * Requests this reader may decide, leaving out what they asked for or prepared where that takes
     * somebody else.
     *
     * @return list<array<string, mixed>>
     */
    private function decisions(User $reader): array
    {
        $items = [];
        $pending = Approval::query()->pending()->with('requester:id,name')->orderBy('id')->get();
        $withheld = array_flip($this->elsewhere->among($pending));
        $mine = $pending->filter(fn (Approval $request): bool => ! isset($withheld[(int) $request->id])
            && $this->gate->mayAnswer($reader, $request));
        [$ofBooks, $mine] = $mine->partition(static fn (Approval $request): bool => $request->operation === ApprovalOperation::OWN_BOOKS_RECORD);
        $pages = RequestedRecords::pagesOf($mine);

        foreach ($mine as $request) {
            // Only what the list is counted, narrowed and put in order by. Thousands can wait, and a page
            // shows some of them, so the words are put to those: {@see told()}.
            $items[] = [
                'kind' => self::DECISION,
                'id' => (int) $request->id,
                'state' => self::WAITING,
                'on' => null,
                'since' => self::instant($request->getRawOriginal('requested_at')),
                'entity_id' => $request->legal_entity_id === null ? null : (int) $request->legal_entity_id,
                'company_id' => $request->company_id === null ? null : (int) $request->company_id,
                'place_id' => $request->jurisdiction_id,
                // It is decided where the whole of it can be read. What it is about is a page of its own.
                'link' => '/legal/approvals?request='.$request->id,
                'record' => $pages[(int) $request->id],
                'request' => $request,
            ];
        }

        return [...$items, ...$this->books($reader, $ofBooks)];
    }

    /**
     * The records of books kept here that wait for this reader: one line for each company, because a month
     * brings many of them and they are answered one after the other on its page.
     *
     * @param  Collection<int, Approval>  $toApprove  the ones they may approve
     * @return list<array<string, mixed>>
     */
    private function books(User $reader, Collection $toApprove): array
    {
        $waiting = [];

        foreach ($toApprove as $request) {
            $entity = (int) $request->legal_entity_id;

            if ($request->subject_id !== null && BooksInTurn::isClosedTo($reader, $entity, (int) $request->subject_id)) {
                continue;
            }

            $waiting[$entity]['approve'] = ($waiting[$entity]['approve'] ?? 0) + 1;
            $waiting[$entity]['since'][] = (string) self::instant($request->getRawOriginal('requested_at'));
        }

        foreach (BooksInTurn::toReview($reader) as $entity => $records) {
            $waiting[$entity]['review'] = $records['records'];
            $waiting[$entity]['since'][] = $records['since'];
        }

        $items = [];

        foreach ($waiting as $entity => $one) {
            $say = static fn (string $locale): string => implode(' ', array_filter([
                isset($one['review']) ? trans_choice('legal_books.waits_for_review', $one['review'], ['count' => $one['review']], $locale) : null,
                isset($one['approve']) ? trans_choice('legal_books.waits_for_approval', $one['approve'], ['count' => $one['approve']], $locale) : null,
            ]));

            $items[] = [
                'key' => 'books:'.$entity,
                'kind' => self::DECISION,
                'id' => $entity,
                'state' => self::WAITING,
                'on' => null,
                'since' => min($one['since']),
                'entity_id' => $entity,
                'company_id' => null,
                'place_id' => null,
                'link' => RecordPage::booksOf($entity),
                'title' => ['en' => $say('en'), 'ar' => $say('ar')],
                'is_title_withheld' => false,
                'about' => null,
                'period_key' => null,
                'closes_here' => false,
                'may_hand_on' => false,
                'detail' => null,
                'what' => null,
                'blocked_reason' => null,
                'target_on' => null,
                'statutory_due_on' => null,
                'deadline_absence' => null,
                'from' => null,
            ];
        }

        return $items;
    }

    /**
     * What a request for a decision says beside its place in the list.
     *
     * @return array<string, mixed>
     */
    private static function told(Approval $request): array
    {
        return [
            'title' => ApprovalDates::called((string) $request->operation),
            'is_title_withheld' => false,
            'about' => null,
            'period_key' => null,
            'closes_here' => false,
            'may_hand_on' => false,
            'detail' => $request->request_note,
            'what' => null,
            'blocked_reason' => null,
            'target_on' => null,
            'statutory_due_on' => null,
            // A request waits for its answer. No law gives it a day of its own.
            'deadline_absence' => null,
            'from' => $request->requester?->only(['id', 'name']),
        ];
    }

    /** A time as the database keeps it, written as every other in the list without building a date for it. */
    private static function instant(?string $kept): ?string
    {
        return $kept === null ? null : (preg_match('/^(\d{4}-\d\d-\d\d) (\d\d:\d\d:\d\d)\+00$/', $kept, $told) === 1
            ? $told[1].'T'.$told[2].'+00:00'
            : CarbonImmutable::parse($kept)->toIso8601String());
    }

    /** @return list<array<string, mixed>> */
    private function escalations(User $reader): array
    {
        $items = [];

        $asked = LegalObligationEscalation::query()
            ->where('raised_to', $reader->id)
            ->whereNull('answered_at')
            ->with(['obligation.rule', 'raiser:id,name'])
            ->get();

        foreach ($asked as $escalation) {
            $duty = $escalation->obligation;

            $items[] = [
                'kind' => self::STEP_IN,
                'id' => (int) $escalation->id,
                'title' => $duty?->called(),
                'is_title_withheld' => false,
                'about' => null,
                'period_key' => $duty?->period_key,
                'closes_here' => false,
                'may_hand_on' => false,
                'detail' => $escalation->reason,
                'what' => null,
                'state' => self::WAITING,
                'blocked_reason' => null,
                'on' => $duty?->due_on?->toDateString(),
                'target_on' => null,
                'statutory_due_on' => $duty?->due_on?->toDateString(),
                'deadline_absence' => match (true) {
                    $duty === null => Task::DEADLINE_OUT_OF_REACH,
                    $duty->due_on === null => Task::DEADLINE_UNDATED,
                    default => null,
                },
                'since' => $escalation->raised_at?->toIso8601String(),
                'from' => $escalation->raiser?->only(['id', 'name']),
                'entity_id' => (int) $escalation->legal_entity_id,
                'company_id' => null,
                'place_id' => $duty?->jurisdiction_id,
                'link' => RecordPage::about($duty),
            ];
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function worded(array $items): array
    {
        $companyIds = array_values(array_unique(array_filter(array_column($items, 'company_id'))));
        $companies = $companyIds === [] ? collect() : Company::query()->whereKey($companyIds)->pluck('name', 'id');

        return array_map(function (array $item) use ($companies): array {
            $item += isset($item['request']) ? self::told($item['request']) : [];
            $entity = $item['entity_id'] === null ? null : ($this->entities[$item['entity_id']] ?? null);
            $company = $item['company_id'] === null ? null : $companies->get($item['company_id']);

            return [
                'key' => $item['key'] ?? $item['kind'].':'.$item['id'],
                'kind' => Worded::of('inbox_kind', $item['kind']),
                'id' => $item['id'],
                'what' => $item['what'],
                'title' => $item['title'],
                'is_title_withheld' => $item['is_title_withheld'],
                'about' => $item['about'],
                'period_key' => $item['period_key'],
                // Whether its holder may say here that it is done, or has to on the page it leads to.
                'closes_here' => $item['closes_here'],
                // Whether they may give it to somebody else.
                'may_hand_on' => $item['may_hand_on'],
                // Of work alone: who has it, what giving it to somebody else takes, and what came of it.
                'holder' => $item['holder'] ?? null,
                'hand_on' => $item['hand_on'] ?? null,
                'finished' => $item['finished'] ?? null,
                'detail' => $item['detail'],
                // What a request for a decision is about, beside the request itself.
                'record' => $item['record'] ?? null,
                'state' => Worded::of('work_state', $item['state']),
                'blocked_reason' => $item['blocked_reason'],
                'due' => Worded::of('due_state', $item['due']),
                'on' => $item['on'],
                'days_left' => $item['on'] === null ? null : (int) CarbonImmutable::parse($this->todayFor($item['entity_id']))
                    ->diffInDays(CarbonImmutable::parse($item['on']), false),
                'target_on' => $item['target_on'],
                'statutory_due_on' => $item['statutory_due_on'],
                // Why the law's day is not there: it gives none, nobody knows it, or this reader may not.
                'deadline_absence' => $item['deadline_absence'],
                'since' => $item['since'],
                'from' => $item['from'],
                'entity' => $entity === null ? null : [
                    'id' => (int) $entity->id, 'name' => $entity->displayName('en'), 'name_ar' => $entity->displayName('ar'),
                ],
                'company' => $company === null ? null : ['id' => $item['company_id'], 'name' => $company],
                'link' => RecordPage::of($item['link'], $item['entity_id']),
            ];
        }, $items);
    }

    /**
     * Where a piece of work belongs: the place it names, else where its entity is registered.
     *
     * @param  array<string, mixed>  $item
     */
    private function placeOf(array $item): ?int
    {
        $place = $item['place_id'] ?? ($item['entity_id'] === null ? null : ($this->entities[$item['entity_id']] ?? null)?->jurisdiction_id);

        return $place === null ? null : (int) $place;
    }

    /** Late by the day it is where the entity answers to the law. */
    private function dueState(?string $on, ?int $entityId): string
    {
        if ($on === null) {
            return self::NO_DATE;
        }

        $today = CarbonImmutable::parse($this->todayFor($entityId));

        return match (true) {
            $on < $today->toDateString() => self::OVERDUE,
            $on <= $today->addDays(7)->toDateString() => self::THIS_WEEK,
            $on <= $today->addDays(30)->toDateString() => self::THIS_MONTH,
            default => self::LATER,
        };
    }

    private function todayFor(?int $entityId): string
    {
        $entity = $entityId === null ? null : ($this->entities[$entityId] ?? null);

        return $entity === null
            ? BusinessTime::today()->toDateString()
            : $this->today[(int) $entity->id] ??= $this->clock->today($entity)->toDateString();
    }

    /** @return list<int> */
    private function holding(int $companyId): array
    {
        return array_values(array_map(
            static fn (LegalEntity $entity): int => (int) $entity->id,
            array_filter($this->entities, static fn (?LegalEntity $entity): bool => $entity !== null
                && in_array($companyId, EntityBooks::verifiedCompanies($entity), true)),
        ));
    }

    private static function earlier(?string $a, ?string $b): ?string
    {
        return $a === null || $b === null ? $a ?? $b : min($a, $b);
    }
}

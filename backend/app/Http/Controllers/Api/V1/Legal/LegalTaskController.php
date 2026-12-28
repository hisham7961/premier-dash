<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Refusal;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Http\Controllers\Api\V1\Legal\Concerns\ReachesWhatIsNamed;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalDocumentView;
use App\Models\Jurisdiction;
use App\Models\LegalCorrespondence;
use App\Models\LegalObligation;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * §7's other half: who is doing something about a duty, and how far along.
 *
 * Reading costs `legal.view`, on the group. Writing costs `legal.manage_obligations` — "create,
 * assign, progress and close an obligation and its tasks", in that permission's own words, so the
 * tasks are already named by the key the obligations use and no new permission is needed.
 *
 * ## A task is opened from its obligation, not from a generic route
 *
 * There is no `POST legal/tasks` taking a subject type and id. `TaskBoard::scopeOf()` derives a
 * task's scope from its subject and refuses a subject it cannot resolve, so a generic route would
 * exist mainly to answer `no_scope_rule_for_subject` — and a caller supplying its own subject type is
 * a caller one validation slip away from opening a legal-entity-scoped task against the wrong row.
 * Opening from `{obligation}` means the subject is a model this reader already reached through
 * `LegalEntityScope`, and the scope follows from it.
 *
 * ## What this endpoint will not do
 *
 * **It will not take a statutory deadline.** `target_on` is the team's own target and the only date
 * this route accepts. The obligation's date is read through the subject and reported beside the
 * target, with `target_misses_the_deadline` saying when the two disagree. A route that accepted a
 * due date would reintroduce the drift `tasks` was shaped to prevent.
 *
 * **It will not read a missing deadline as no deadline.** Every task is presented with
 * `deadline_absence`, which distinguishes "this subject states no date" from "this caller cannot
 * reach the subject". The second is reachable — a scoped relation answers null for a reader outside
 * the scope — and presenting it as the first is the false clean bill §4 forbids.
 *
 * **It will not mark anything compliant.** Finishing a task says the work was done; whether the
 * obligation is met is `ObligationRegistry::markCompliant()`'s answer and it requires evidence. A
 * hundred per cent on a task is a claim about effort.
 *
 * **It will not reopen a settled task.** Done and cancelled are the end, and new work is a new task.
 */
class LegalTaskController extends Controller
{
    use ReachesWhatIsNamed;

    public function __construct(
        private readonly TaskBoard $board,
        private readonly TaskTrail $trail,
        private readonly LegalDocumentView $papers,
    ) {}

    /** The board: what is open, who holds it, and how it stands against the statute. */
    public function index(Request $request): JsonResponse
    {
        $query = Task::query()->with(['assignee', 'completer', 'subject', 'completionDocument:id,legal_entity_id']);

        if ($request->filled('state')) {
            $query->where('state', (string) $request->string('state'));
        }

        if ($request->boolean('live_only')) {
            $query->live();
        }

        if ($request->filled('kind')) {
            $query->where('kind', (string) $request->string('kind'));
        }

        if ($request->filled('assigned_to')) {
            $query->assignedTo((int) $request->integer('assigned_to'));
        }

        if ($request->boolean('unassigned')) {
            $query->heldByNobody();
        }

        if ($request->filled('legal_entity_id')) {
            $query->where('legal_entity_id', (int) $request->integer('legal_entity_id'));
        }

        if ($request->filled('jurisdiction_id')) {
            $query->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $request->integer('jurisdiction_id')));
        }

        $rows = $query
            // A task with no target sorts last rather than first: a null is not an urgent date.
            ->orderByRaw('target_on is null, target_on asc')
            ->orderBy('id')
            ->paginate(min(200, max(1, (int) $request->integer('per_page', 50))));

        $closed = WorkIsAbout::to($request->user())->closedAmong($rows->items());

        return response()->json([
            'data' => collect($rows->items())
                ->map(fn (Task $t): array => $this->present($t, isset($closed[(int) $t->id])))
                ->all(),
            'meta' => [
                'total' => $rows->total(),
                'per_page' => $rows->perPage(),
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'states' => Task::STATES,
                'live_states' => Task::LIVE,
                'settled_states' => Task::SETTLED,
                'kinds' => Task::KINDS,
                'deadline_note' => __('legal.task_deadline_belongs_to_the_obligation'),
            ],
        ]);
    }

    /**
     * Who work of one kind could be given to, in one legal entity, one company or both. Work on a letter
     * is for whoever reaches the letter, so there the letter is named as well.
     *
     * Work that stands on the board is named by its number, and the list then leaves out whoever may not open
     * what it is about. A review is asked for in one area, which may ask for more than the centre does.
     *
     * Every form that names somebody asks here. It is a list of colleagues, so it costs what giving
     * that work out costs.
     */
    public function people(Request $request, CompanyContext $companies, TaskSubjects $others): JsonResponse
    {
        // Looked up before anything is checked: somebody else's number reads like one nobody has.
        $named = static fn (string $name): ?int => is_numeric($request->query($name)) ? (int) $request->query($name) : null;

        if ($refusal = $this->outOfReach($named('entity'), $named('company'))) {
            return $refusal;
        }

        $task = $named('task') === null ? null : Task::query()->find($named('task'));
        abort_if($named('task') !== null && $task === null, 404);
        $letter = $named('letter') === null ? null : LegalCorrespondence::query()
            ->stillReachedWith($companies->grantedIds())->where('legal_entity_id', $named('entity'))->find($named('letter'));
        abort_if($named('letter') !== null && $letter === null, 404);

        // Work that another module gives out stands on the board as well, and is handed on from there like the rest.
        $another = is_string($request->query('kind')) ? $others->kind($request->query('kind')) : null;
        $ofNoCompany = $task !== null && $task->legal_entity_id === null && $task->company_id === null;

        // An adviser's verdict stays with the adviser who was asked for it.
        $asked = $request->validate([
            'kind' => ['required', Rule::in($another !== null ? [$another->key] : array_diff(Task::KINDS, [Task::ADVISER_REVIEW]))],
            // An official text belongs to no company, whether it changed or has to be compared, and nor does what
            // is done for a whole group. All other work does.
            'entity' => [Rule::requiredIf(! in_array($request->query('kind'), [Task::SOURCE_REVIEW, Task::RULE_REVIEW], true) && $named('company') === null && ! $ofNoCompany), 'nullable', 'integer'],
            'company' => ['nullable', 'integer'],
            'task' => ['nullable', 'integer'],
            'area' => ['nullable', 'string', Rule::in(array_keys(ComplianceModuleRegistry::every()))],
            'letter' => ['nullable', 'integer'],
        ]);

        abort_unless($request->user()?->hasPermission(WorkHolder::givenWith($asked['kind'])) === true, 403, 'You do not have permission to view this.');

        $area = $asked['area'] ?? null;

        return response()->json(['data' => WorkHolder::listed(WorkHolder::people($named('entity'), $named('company'), $asked['kind'], $letter)
            ->filter(static fn (User $person): bool => ($task === null || TaskBoard::keepsFrom($task, $person) === [])
                && ($area === null || WorkIsAbout::to($person)->problemsIn($area) === [])))]);
    }

    /** Open a task against an obligation, or hand back the one already open for it. */
    public function store(Request $request, int $obligation): JsonResponse
    {
        $subject = LegalObligation::query()->find($obligation);

        if (! $subject instanceof LegalObligation) {
            return response()->json(['message' => __('legal.obligation_not_found')], 404);
        }

        $validated = $request->validate([
            'kind' => ['required', 'string', 'max:48'],
            'title' => ['required', 'string', 'max:255'],
            'detail' => ['nullable', 'string', 'max:4000'],
            'target_on' => ['nullable', 'date_format:Y-m-d'],
            'assign_to' => ['nullable', 'integer'],
        ]);

        [$task, $problems] = $this->board->openFor(
            $subject,
            (string) $validated['kind'],
            [
                'title' => $validated['title'],
                'detail' => $validated['detail'] ?? null,
                'target_on' => $validated['target_on'] ?? null,
            ],
            $request->user(),
        );

        if ($problems !== [] || ! $task instanceof Task) {
            return response()->json([
                'message' => __('legal.task_rejected'),
                'problems' => $problems,
            ], 422);
        }

        // The board hands back the task already open for this duty, and nothing was opened then.
        $wasOpened = $task->wasRecentlyCreated;
        $before = $this->trail->of($task);
        $assignmentProblems = [];

        if (($validated['assign_to'] ?? null) !== null) {
            $assignee = User::query()->find((int) $validated['assign_to']);
            $actor = $request->user();

            if (! $assignee instanceof User) {
                $assignmentProblems = ['assignee_not_found'];
            } elseif (! $actor instanceof User) {
                $assignmentProblems = ['assignment_needs_a_signed_in_caller'];
            } else {
                [$task, $assignmentProblems] = $this->board->assign($task, $assignee, $actor);
            }
        }

        if ($wasOpened) {
            $this->trail->opened($task, $request->user(), ['obligation_id' => (int) $subject->id]);
        } elseif ($this->trail->of($task) !== $before) {
            $this->trail->changed($task, $before, $request->user(), 'legal.task.assigned');
        }

        return response()->json([
            'data' => $this->presentTo($request, $task),
            'meta' => [
                'assignment_problems' => $assignmentProblems,
                'deadline_note' => __('legal.task_deadline_belongs_to_the_obligation'),
            ],
        ], 201);
    }

    /** Move a task's state, record progress, or set the team's own target. */
    public function update(Request $request, int $task): JsonResponse
    {
        $subject = Task::query()->find($task);

        if (! $subject instanceof Task) {
            return response()->json(['message' => __('legal.task_not_found')], 404);
        }

        abort_unless(WorkHolder::mayChange($request->user(), $subject), 403, 'You do not have permission to change this.');

        $validated = $request->validate([
            'state' => ['nullable', 'string', 'max:16'],
            'reason' => ['nullable', 'string', 'max:500'],
            'progress_percent' => ['nullable', 'integer'],
            'progress_note' => ['nullable', 'string', 'max:1000'],
            'target_on' => ['nullable', 'date_format:Y-m-d'],
            'clear_target' => ['nullable', 'boolean'],
            // What was done, and the paper that shows it, for work that closes on evidence.
            'completion_note' => ['nullable', 'string', 'max:2000'],
            'completion_document_id' => ['nullable', 'integer'],
        ]);

        $paper = isset($validated['completion_document_id']) ? (int) $validated['completion_document_id'] : null;
        // Nobody shows something with a paper they could not open themselves.
        $problems = $paper === null || $this->papers->opens($paper) ? [] : ['unknown:completion_document'];

        if ($problems === []) {
            // The day and the progress before the state: finished work takes neither.
            $problems = $this->board->together($subject, function (Task $held) use ($validated, $paper, $request): array {
                $before = $this->trail->of($held);
                $problems = [];

                if (($validated['target_on'] ?? null) !== null || ($validated['clear_target'] ?? false)) {
                    [, $problems] = $this->board->setTarget($held, ($validated['clear_target'] ?? false) ? null : (string) $validated['target_on']);
                }

                if ($problems === [] && (($validated['progress_percent'] ?? null) !== null || ($validated['progress_note'] ?? null) !== null)) {
                    [, $problems] = $this->board->recordProgress($held, $validated['progress_percent'] ?? null, $validated['progress_note'] ?? null);
                }

                if ($problems === [] && ($validated['state'] ?? null) !== null) {
                    [, $problems] = $this->board->move(
                        $held,
                        (string) $validated['state'],
                        $request->user(),
                        $validated['reason'] ?? null,
                        array_filter([
                            'note' => $validated['completion_note'] ?? null,
                            'document_id' => $paper,
                        ], static fn (mixed $given): bool => $given !== null),
                    );
                }

                if ($problems === []) {
                    $this->trail->changed($held, $before, $request->user());
                }

                return $problems;
            });
        }

        if ($problems !== []) {
            return response()->json([
                'message' => __('legal.task_rejected'),
                'problems' => $problems,
                'refusals' => Refusal::explain($problems),
                'data' => $this->presentTo($request, $subject->fresh() ?? $subject),
            ], 422);
        }

        return response()->json(['data' => $this->presentTo($request, $subject->fresh() ?? $subject)]);
    }

    /** Assign a task, recording who assigned it. */
    public function assign(Request $request, int $task): JsonResponse
    {
        $subject = Task::query()->find($task);

        if (! $subject instanceof Task) {
            return response()->json(['message' => __('legal.task_not_found')], 404);
        }

        abort_unless(WorkHolder::mayChange($request->user(), $subject), 403, 'You do not have permission to change this.');

        $validated = $request->validate(['assigned_to' => ['required', 'integer']]);

        $assignee = User::query()->find((int) $validated['assigned_to']);
        $actor = $request->user();

        if (! $assignee instanceof User) {
            return response()->json([
                'message' => __('legal.task_rejected'),
                'problems' => ['assignee_not_found'],
            ], 422);
        }

        if (! $actor instanceof User) {
            return response()->json([
                'message' => __('legal.task_rejected'),
                'problems' => ['assignment_needs_a_signed_in_caller'],
            ], 422);
        }

        $before = $this->trail->of($subject);
        [$assigned, $problems] = $this->board->assign($subject, $assignee, $actor);

        if ($problems !== [] || ! $assigned instanceof Task) {
            return response()->json([
                'message' => __('legal.task_rejected'),
                'problems' => $problems,
            ], 422);
        }

        $this->trail->changed($assigned, $before, $actor, 'legal.task.assigned');

        return response()->json(['data' => $this->presentTo($request, $assigned)]);
    }

    // ---------------------------------------------------------------- presentation

    /**
     * One task as whoever asks may read it.
     *
     * Whether its words are theirs is asked here and handed to the presenter, rather than asked inside it: a
     * presenter that reaches for the request is one that answers "nobody" when there is no request,
     * which is how a background export comes to publish what a screen withholds.
     *
     * @return array<string, mixed>
     */
    private function presentTo(Request $request, Task $task): array
    {
        return $this->present($task, WorkIsAbout::to($request->user())->isClosed($task));
    }

    /**
     * One task, with the statutory date read through its subject and the absence named.
     *
     * `statutory_due_on` and `deadline_absence` are always both present, and exactly one of them
     * carries an answer. A client that rendered only the first would print an empty cell for a task
     * whose obligation falls due next week but whose subject this caller cannot reach, which is why
     * the second is not optional.
     *
     * @param  bool  $masked  its reader is not told its words: {@see WorkIsAbout}
     * @return array<string, mixed>
     */
    private function present(Task $task, bool $masked): array
    {
        /*
         * ── Some kinds of task name the people a record is about ──
         *
         * An obligation task says "file the Q4 return", and a rule review says which rule. A
         * corrective action on a risk says "write to the registrar about the Al-X filing", and the
         * register masks exactly these four fields behind `legal.view_sensitive_parties` — so
         * published here in the clear they were the same words at a second address for less, which
         * is a gate removed rather than narrowed. What there is to do about a report of harm costs
         * what the report costs, which is another permission.
         *
         * Masked by kind rather than for every task, because masking an obligation's title would
         * blank the board for a reader the words were never about. What somebody asked for after an
         * audit may say who a payment went to, and a task from a letter says who wrote. A review of
         * what stands in an area that asks for more is masked by the record it is about.
         */
        // Its number, and only where this reader may know of the paper.
        $task->loadMissing('completionDocument:id,legal_entity_id');

        return [
            'id' => (int) $task->id,
            'kind' => (string) $task->kind,
            'title' => $masked ? null : (string) $task->title,
            'detail' => $masked ? null : $task->detail,
            'masked' => $masked,
            'state' => (string) $task->state,
            'is_settled' => $task->isSettled(),
            'blocked_reason' => $masked ? null : $task->blocked_reason,
            'progress_percent' => $task->progress_percent === null ? null : (int) $task->progress_percent,
            'progress_note' => $masked ? null : $task->progress_note,
            'scope_kind' => (string) $task->scope_kind,
            'legal_entity_id' => $task->legal_entity_id === null ? null : (int) $task->legal_entity_id,
            'jurisdiction_id' => $task->jurisdiction_id === null ? null : (int) $task->jurisdiction_id,
            'subject' => $task->subject_type === null ? null : [
                'type' => (string) $task->subject_type,
                'id' => (int) $task->subject_id,
            ],
            'assigned_to' => $task->assigned_to === null ? null : (int) $task->assigned_to,
            'assignee_name' => WhoHasIt::named($task, $reader = request()->user()),
            'who_has_it' => WhoHasIt::of($task, $reader),
            // Nobody where the legal officer gave it out. Whoever let the officer work gave nobody anything.
            'assigned_by' => $task->assigned_by === null || $task->wasGivenByTheOfficer() ? null : (int) $task->assigned_by,
            'assigned_at' => $task->assigned_at?->toIso8601String(),
            'target_on' => $task->target_on?->toDateString(),

            // The pair that cannot be read apart. See the method docblock.
            'statutory_due_on' => $task->statutoryDueOn(),
            'deadline_absence' => $task->deadlineAbsence(),

            'target_misses_the_deadline' => $task->targetMissesTheDeadline(),
            'completed_at' => $task->completed_at?->toIso8601String(),
            'completed_by' => $task->completed_by === null ? null : (int) $task->completed_by,
            'who_finished_it' => WhoHasIt::finished($task, $reader),
            'completion_note' => $masked ? null : $task->completion_note,
            'completion_document_id' => $task->completionDocument === null ? null : (int) $task->completionDocument->id,
            // What it will ask for before it can be marked done, so that a client asks first.
            'closes_on_evidence' => TaskBoard::closesOnEvidence($task),
        ];
    }
}

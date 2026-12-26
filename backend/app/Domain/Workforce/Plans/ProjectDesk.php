<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Planner;
use App\Domain\Workforce\Governance\AtTheGate;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Orders\WhoIsMeant;
use App\Domain\Workforce\Work\PlanDraft;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePlan;
use App\Models\WorkforcePlanStep;
use App\Models\WorkforceProject;
use Illuminate\Support\Facades\DB;

/**
 * Everything somebody does with a project: ask for it, answer, change the plan, say yes or no, go on without a step,
 * decide on the result and say what became of it. A plan somebody said yes to is never changed; a change is another
 * version, which wants its own yes.
 */
final readonly class ProjectDesk
{
    /** What somebody may say beside a request, as {@see Planner::for()} reads it. */
    public const KNOWN = [...Asked::KNOWN, 'who', 'without', 'add', 'take_instead', 'chief', 'reviewer', 'fields', 'model', 'proposed'];

    public const OUTCOMES = ['came_true', 'partly', 'did_not', 'cannot_say'];

    public function __construct(
        private Planner $planner,
        private OrderBoard $orders,
        private AtTheGate $gate,
        private Capabilities $capabilities,
        private Book $book,
        private CarriesOut $work,
        private LaysBefore $before,
    ) {}

    /**
     * Asks for something. The same words of the same person about the same thing and the same days are one
     * project as long as that is open.
     *
     * @param  array<string, mixed>  $known  by {@see self::KNOWN}
     * @param  array{title?: string|null, due_on?: string|null, look_on?: string|null, expected_outcome?: string|null, responsible?: int|null, priority?: string|null, came_from?: string|null, came_from_id?: int|null, once?: string|null, beside?: bool}  $about  `once` names the hour or the change it comes of; `beside` begins another next to one that is open under the same words
     * @param  bool  $begins  whether it may begin at once where every step is routine and the Chief of Staff may
     * @return array{0: WorkforceProject|null, 1: list<string>, 2: bool} whether it is new
     */
    public function open(string $request, ActingFor $by, array $known = [], array $about = [], bool $begins = false): array
    {
        $draft = $this->planner->for($request, $by, $known);
        $key = self::key((int) $by->user->id, $request, $draft);
        [$once, $isBeside] = [$about['once'] ?? null, ($about['beside'] ?? false) === true];
        $under = static fn (): ?WorkforceProject => WorkforceProject::query()->where(['office_id' => $by->office->id, 'dedupe_key' => $key])->first();
        $there = static fn (): ?WorkforceProject => ($once === null ? null : WorkforceProject::query()->where(['office_id' => $by->office->id, 'once_as' => $once])->first()) ?? ($isBeside ? null : $under());

        if (($stood = $there()) !== null) {
            return [$stood, [], false];
        }

        return DB::transaction(function () use ($request, $by, $about, $draft, $key, $there, $under, $once, $isBeside, $begins): array {
            OrderBoard::holdTheWorkOf((int) $by->office->id);
            $office = $by->office;

            if (($stood = $there()) !== null) {
                return [$stood, [], false];
            }

            if (WorkforceProject::query()->where('office_id', $office->id)->whereIn('state', WorkforceProject::OPEN)->count() >= (int) config('premier.workforce.projects.open')) {
                return [null, ['too_many_open_projects'], false];
            }

            $said = $draft->understood;
            // What an hour or a change asks for was done by nobody at that moment. It is for the person it is worked for.
            $who = $once === null ? $by->user : null;
            $project = new WorkforceProject([
                'office_id' => $office->id, 'title' => self::title($draft, $request, $about['title'] ?? null), 'request' => trim($request), 'language' => $said['language'], 'playbook_key' => $said['playbook'],
                'priority' => $about['priority'] ?? $said['priority'], 'decides' => $this->decides($draft), 'due_on' => $about['due_on'] ?? $said['due_on'], 'look_on' => $about['look_on'] ?? null, 'expected_outcome' => $about['expected_outcome'] ?? null,
                'asked_by' => $by->user->id, 'responsible_user_id' => $about['responsible'] ?? $by->user->id, 'came_from' => $about['came_from'] ?? null, 'came_from_id' => $about['came_from_id'] ?? null, 'once_as' => $once, 'dedupe_key' => $isBeside && $under() !== null ? null : $key, 'state_at' => now(), 'risk' => ChiefPlanner::risk($draft->steps),
            ]);
            $project->save();
            $this->book->write('workforce.project.asked', $project, $office, $who, ['playbook' => $project->playbook_key]);
            $this->propose($project, $office, $draft, $who, null, $project->request, $project->title);
            $plan = $project->plans()->latest('number')->firstOrFail();

            if ($begins && $plan->state === WorkforcePlan::PROPOSED && $this->whyNotByItself($project, $draft, $by) === null) {
                // Whatever keeps it from beginning leaves the plan there for a person to say yes to, and nothing of it on the board.
                $this->book->turn($project, null, fn (WorkforceOffice $office): array => $this->starts($project, $plan, $office, null, 'policy'));
            }

            // Nobody is there who would see that it waits.
            $who === null && in_array($project->refresh()->state, [WorkforceProject::PLANNING, WorkforceProject::PROPOSED], true) && $this->book->waits($project, $office);

            return [$project->refresh(), [], true];
        });
    }

    /**
     * Another version: an answer, somebody else for a step, one step more or less, or another aim. What runs goes on by
     * the version that was accepted until this one is.
     *
     * @param  array<string, mixed>  $known  put over what was said before
     * @return list<string>
     */
    public function change(WorkforceProject $project, ActingFor $by, array $known, ?string $because, ?string $request = null, ?int $seen = null): array
    {
        return $this->book->turn($project, $seen, function (WorkforceOffice $office) use ($project, $by, $known, $because, $request): array {
            $last = $project->plans()->latest('number')->firstOrFail();

            if (! $project->isOpen()) {
                return ['project_is_over'];
            }

            if ($last->number >= (int) config('premier.workforce.projects.versions')) {
                return ['too_many_versions'];
            }

            // A version somebody said no to is no beginning for another one.
            $from = $last->state === WorkforcePlan::REFUSED && $project->plan !== null ? $project->plan : $last;
            $was = $from->draft()->understood;
            $isAnother = $request !== null && trim($request) !== ($was['request'] ?? $project->request);
            $request = $isAnother ? trim($request) : ($was['request'] ?? $project->request);
            // What was settled belonged to the words. Who joins and who reviews goes on with the project.
            $before = $isAnother ? array_intersect_key($was['known'] ?? [], array_flip(['chief', 'reviewer', 'take_instead'])) : $was['known'] ?? [];
            $draft = $this->planner->for($request, $by, self::over($known, $before));
            $title = $isAnother ? self::title($draft, $request) : ($was['title'] ?? $project->title);

            // Work is given for whoever asked, and somebody answers for it. Where they are gone, whoever plans it anew takes their place.
            $instead = array_keys(array_filter([
                'asked_by' => ! self::isStillAskedFor($project, $office), 'responsible_user_id' => OfficesInReach::person($project->responsible_user_id, (int) $office->id) === null,
            ]));

            if ($instead === [] && $from->digest === self::named($draft, $request, $title)->digest()) {
                return ['nothing_changed'];
            }

            $project->fill(array_fill_keys($instead, $by->user->id));

            $this->propose($project, $office, $draft, $by->user, $because, $request, $title);

            return [];
        });
    }

    /**
     * The yes of a person who may have plans begun. It is a yes to the version they looked at.
     *
     * @return list<string>
     */
    public function accept(WorkforceProject $project, ActingFor $by, int $number, ?int $seen = null): array
    {
        return $this->book->turn($project, $seen, function (WorkforceOffice $office) use ($project, $by, $number): array {
            [$plan, $problems] = $this->waiting($project, $number);

            if ($problems !== []) {
                return $problems;
            }

            if ((int) $project->asked_by !== (int) $by->user->id) {
                $problems = $this->mayNotGive($project, $office);
            }

            return $problems !== [] ? $problems : $this->starts($project, $plan, $office, $by->user, 'person');
        });
    }

    /** Asks somebody who may for the yes. @return array{0: Approval|null, 1: list<string>} */
    public function askForAYes(WorkforceProject $project, ActingFor $by, int $number, ?string $note): array
    {
        [$plan, $problems] = $this->waiting($project, $number);

        if ($problems !== []) {
            return [null, $problems];
        }

        $draft = $plan->draft();
        [$asked, $problems] = $this->gate->ask($by->office, ApprovalOperation::WORKFORCE_PLAN_START, $project, (string) $plan->number, [
            'purpose' => $draft->understood['title'] ?? $project->title, 'digest' => $plan->digest, 'steps' => count($draft->steps), 'risk' => ChiefPlanner::risk($draft->steps), 'cost' => $draft->cost, 'plan' => (int) $plan->id,
        ], $by->user, $note, ['deployment' => $draft->chief]);
        $asked === null || $this->book->write('workforce.project.yes_asked', $project, $by->office, $by->user, ['approval' => (int) $asked->id]);

        return [$asked, $problems];
    }

    /** What the gate said to a plan. @return list<string> */
    public function answered(WorkforceProject $project, Approval $approval, WorkforceOffice $office, User $by): array
    {
        return $this->book->turn($project, null, function (WorkforceOffice $here) use ($project, $approval, $by): array {
            [$plan, $problems] = $this->waiting($project, (int) $approval->subject_version);

            if ($problems !== [] || ! hash_equals($plan->digest, (string) ($approval->payload['digest'] ?? ''))) {
                return $problems !== [] ? $problems : ['plan_changed_since'];
            }

            if ($approval->status !== Approval::APPROVED) {
                return $this->saysNo($project, $plan, $here, $by, $approval->decision_note);
            }

            $problems = $this->mayNotGive($project, $here);

            return $problems !== [] ? $problems : $this->starts($project, $plan, $here, $by, 'approval', (int) $approval->id);
        });
    }

    /**
     * What a yes at the gate would meet now. It is begun and undone again, so that it is what would really be met.
     *
     * @return list<string>
     */
    public function whatKeepsIt(WorkforceProject $project, Approval $approval, WorkforceOffice $office, User $by): array
    {
        $as = clone $approval;
        $as->status = Approval::APPROVED;
        DB::beginTransaction();

        try {
            return $this->answered($project, $as, $office, $by);
        } finally {
            DB::rollBack();
        }
    }

    /** A no to the plan as it stands. What runs by a former version is not touched. @return list<string> */
    public function refuse(WorkforceProject $project, ActingFor $by, int $number, string $why, ?int $seen = null): array
    {
        return $this->book->turn($project, $seen, function (WorkforceOffice $office) use ($project, $by, $number, $why): array {
            [$plan, $problems] = $this->waiting($project, $number);

            return $problems !== [] ? $problems : $this->saysNo($project, $plan, $office, $by->user, $why);
        });
    }

    /** Call it off, with all that is still open of it. @return list<string> */
    public function cancel(WorkforceProject $project, ActingFor $by, string $why, ?int $seen = null): array
    {
        return $this->book->turn($project, $seen, function (WorkforceOffice $office) use ($project, $by, $why): array {
            if (! $project->isOpen()) {
                return ['project_is_over'];
            }

            $whole = $project->whole;

            if ($whole !== null && ! $whole->stage->isSettled() && ($problems = $this->orders->cancel($whole, $by, $why)) !== []) {
                return $problems;
            }

            $this->gate->drop(ApprovalOperation::WORKFORCE_PLAN_START, $project, $by->user);
            $this->before->takeBack($project, $by->user);
            $this->book->put($project, $office, WorkforceProject::CANCELLED, $by->user, 'called_off_by_a_person', ['note' => $why]);

            return [];
        });
    }

    /** Go on without a step that does not come. Whoever joins the parts says so. @return list<string> */
    public function without(WorkforceProject $project, ActingFor $by, string $step, string $why, ?int $seen = null): array
    {
        return $this->book->turn($project, $seen, function (WorkforceOffice $office) use ($project, $by, $step): array {
            $one = in_array($project->state, WorkforceProject::UNDER_WAY, true) ? WorkforcePlanStep::query()->with('order')->where(['plan_id' => $project->plan_id, 'key' => $step])->first() : null;
            $others = WorkforcePlanStep::query()->where('plan_id', $project->plan_id)->whereNull('left_out')->where('key', '<>', $step)->exists();

            if ($one === null || $one->left_out !== null || ! $others) {
                return [$one === null ? 'step_not_found' : ($others ? 'nothing_to_do' : 'plan_has_no_steps')];
            }

            $this->work->without($one, 'a_person_went_on_without_it', $by, $by->user);
            $this->book->write('workforce.project.without', $project, $office, $by->user, ['step' => $step]);
            $this->work->follow($project, $office);

            return [];
        });
    }

    /**
     * What a person decides on the result, and the pieces of work that follow from it. What lies on another board is
     * decided there.
     *
     * @param  list<array{title: string, to?: string|null, due_on?: string|null}>  $next
     * @return list<string>
     */
    public function decide(WorkforceProject $project, ActingFor $by, bool $yes, ?string $note, array $next = [], ?int $seen = null): array
    {
        return $this->book->turn($project, $seen, function (WorkforceOffice $office) use ($project, $by, $yes, $note, $next): array {
            if ($project->state !== WorkforceProject::TO_DECIDE) {
                return ['nothing_to_decide'];
            }

            if (($lies = LaysBefore::liesWith($project)) !== null) {
                return [$lies['kind'] === LaysBefore::ON_THE_BOARD ? 'decided_on_the_board' : 'decided_at_the_gate'];
            }

            if (! LaysBefore::mayBeDecidedBy($project, $by->user, $office)) {
                return ['needs_the_right_to_decide'];
            }

            [$given, $problems] = $yes ? $this->whatFollows($project, $office, $by, $next) : [[], []];

            return $problems !== [] ? $problems : $this->settled($project, $office, $yes, $note, $by->user, $given);
        });
    }

    /** What the gate or the board of the company decided on one result. It says nothing of another. @return list<string> */
    public function decidedElsewhere(WorkforceProject $project, int $result, bool $yes, ?string $note, ?User $by): array
    {
        return $this->book->turn($project, null, fn (WorkforceOffice $office): array => $project->state === WorkforceProject::TO_DECIDE && $project->result_id === $result ? $this->settled($project, $office, $yes, $note, $by) : ['nothing_to_decide']);
    }

    /** Whether what was promised came true. @return list<string> */
    public function outcome(WorkforceProject $project, ActingFor $by, string $outcome, ?string $note, ?int $seen = null): array
    {
        return $this->book->turn($project, $seen, function (WorkforceOffice $office) use ($project, $by, $outcome, $note): array {
            if ($project->state !== WorkforceProject::COMPLETED) {
                return ['not_finished_yet'];
            }

            $project->fill(['outcome' => $outcome, 'outcome_note' => $note, 'outcome_by' => $by->user->id, 'outcome_at' => now(), 'lock_version' => $project->lock_version + 1])->save();
            $this->book->write('workforce.project.outcome', $project, $office, $by->user, ['outcome' => $outcome]);

            return [];
        });
    }

    /** What keeps a plan from beginning without somebody's yes, by key, or null. Asked of the Chief of Staff, for the person. */
    public function whyNotByItself(WorkforceProject $project, PlanDraft $draft, ActingFor $by): ?string
    {
        $chief = $draft->chief === null ? null : WorkforceDeployment::query()->with(['employee', 'department', 'version', 'responsible', 'office'])->find($draft->chief);

        return match (true) {
            ! $draft->canBegin() => 'plan_is_not_whole',
            ChiefPlanner::risk($draft->steps) !== 'routine' => 'not_every_step_is_routine',
            $draft->cost['state'] === 'unknown' => 'cost_is_not_known',
            $chief?->version === null || ! in_array('plan_work', $chief->version->terms['may_begin'] ?? [], true) => 'may_not_begin_a_plan',
            default => $this->capabilities->of(ActingFor::employee($chief, $by->user, $by->office, $chief->version->terms['permissions'] ?? []), 'plan_work')->why,
        };
    }

    /** Keeps a plan as the next version. It is asked or proposed, and the one before that waited does not wait any more. */
    private function propose(WorkforceProject $project, WorkforceOffice $office, PlanDraft $draft, ?User $by, ?string $because, string $request, string $title): void
    {
        $draft = self::named($draft, $request, $title);
        $project->plans()->whereIn('state', [WorkforcePlan::ASKS, WorkforcePlan::PROPOSED])->update(['state' => WorkforcePlan::REPLACED]);
        $this->gate->drop(ApprovalOperation::WORKFORCE_PLAN_START, $project, $by);
        $project->plans()->create([
            'office_id' => $office->id, 'number' => 1 + (int) $project->plans()->max('number'), 'state' => $draft->canBegin() ? WorkforcePlan::PROPOSED : WorkforcePlan::ASKS, 'made_by' => $draft->by,
            'model' => $draft->understood['model'] ?? null, 'user_id' => $by?->id, 'because' => $because, 'content' => $draft->toArray(), 'digest' => $draft->digest(),
        ]);
        $isUnderWay = $project->plan_id !== null;
        // What was asked for is another thing now, and what is known of it is.
        $isUnderWay || $this->isAbout($project, $draft);
        $this->book->put($project, $office, $isUnderWay ? $project->state : ($draft->canBegin() ? WorkforceProject::PROPOSED : WorkforceProject::PLANNING), $by, $isUnderWay ? $project->why : null);
        $this->book->write('workforce.project.planned', $project, $office, $by, ['made_by' => $draft->by, 'steps' => count($draft->steps)]);
    }

    /** @return list<string> */
    private function starts(WorkforceProject $project, WorkforcePlan $plan, WorkforceOffice $office, ?User $by, string $as, ?int $approval = null): array
    {
        $draft = $plan->draft();
        $this->isAbout($project, $draft);

        if (($problems = $this->work->begin($project, $plan, $office, $by)) !== []) {
            return $problems;
        }

        $project->plans()->where('state', WorkforcePlan::ACCEPTED)->update(['state' => WorkforcePlan::REPLACED]);
        $plan->fill(['state' => WorkforcePlan::ACCEPTED, 'accepted_as' => $as, 'accepted_by' => $by?->id, 'accepted_at' => now(), 'approval_id' => $approval])->save();
        $this->gate->drop(ApprovalOperation::WORKFORCE_PLAN_START, $project, $by, $approval);
        // It works for another result now: nobody decides on the last one any more.
        $this->before->takeBack($project, $by);
        $this->book->write('workforce.project.accepted', $project, $office, $by, ['plan' => $plan->number, 'as' => $as]);

        return [];
    }

    /** @return list<string> */
    private function saysNo(WorkforceProject $project, WorkforcePlan $plan, WorkforceOffice $office, User $by, ?string $why): array
    {
        $plan->fill(['state' => WorkforcePlan::REFUSED])->save();
        $this->book->write('workforce.project.refused', $project, $office, $by, ['plan' => $plan->number]);
        $project->plan_id === null && $this->book->put($project, $office, WorkforceProject::REFUSED, $by, 'refused_by_a_person', ['note' => $why]);

        return [];
    }

    /** @param  list<int>  $given  @return list<string> */
    private function settled(WorkforceProject $project, WorkforceOffice $office, bool $yes, ?string $note, ?User $by, array $given = []): array
    {
        $this->gate->drop(ApprovalOperation::WORKFORCE_PLAN_START, $project, $by);
        $this->book->put($project, $office, WorkforceProject::COMPLETED, $by, null, [
            'verdict' => $yes ? 'accepted' : 'refused', 'verdict_note' => $note, 'decided_by' => $by?->id, 'decided_at' => now(),
            'led_to' => [...$project->led_to, ...array_map(static fn (int $one): array => ['kind' => 'order', 'id' => $one], $given)],
        ]);

        return [];
    }

    /** @return array{0: list<int>, 1: list<string>} what was put on the board of work */
    private function whatFollows(WorkforceProject $project, WorkforceOffice $office, ActingFor $by, array $next): array
    {
        $given = [];

        foreach ($next as $at => $one) {
            $to = isset($one['to']) ? WhoIsMeant::by($one['to'], $office) : Assignee::person($by->user);
            $answer = $to === null ? null : $this->orders->give(new OrderDraft($one['title'], $project->title.' — '.$one['title'], $to, kind: 'follow_up', expects: ['result' => $one['title']], project: (int) $project->id, responsible: (int) $by->user->id, dueOn: $one['due_on'] ?? null, key: 'project:'.$project->id.':next:'.$at.':'.$one['title']), $by);

            if ($answer === null || $answer->problems !== []) {
                return [[], $answer === null ? ['nobody_like_that'] : $answer->problems];
            }

            $given[] = (int) $answer->order->id;
        }

        return [$given, []];
    }

    /** @return array{0: WorkforcePlan|null, 1: list<string>} the version that waits for a yes, if it is the one that was looked at */
    private function waiting(WorkforceProject $project, int $number): array
    {
        $last = $project->plans()->latest('number')->first();

        return match (true) {
            ! $project->isOpen() => [null, ['project_is_over']],
            $last === null || $last->number !== $number => [null, ['plan_changed_since']],
            $last->state === WorkforcePlan::ASKS => [null, array_values(array_unique(['plan_is_not_whole', ...$last->content['problems']]))],
            $last->state !== WorkforcePlan::PROPOSED => [null, ['plan_does_not_wait']],
            default => [$last, []],
        };
    }

    /** Work is given for whoever asked, so they have to be able to. @return list<string> */
    private function mayNotGive(WorkforceProject $project, WorkforceOffice $office): array
    {
        return self::isStillAskedFor($project, $office) ? [] : ['the_asker_is_not_there_any_more'];
    }

    /** Whether whoever asked is there and may give work, without which no yes can begin it. */
    public static function isStillAskedFor(WorkforceProject $project, WorkforceOffice $office): bool
    {
        $asker = OfficesInReach::person($project->asked_by, (int) $office->id);

        return $asker !== null && OfficesInReach::holdsFor($asker, Permissions::WORKFORCE_ASSIGN, $office);
    }

    /** A result over the usual risk is decided on by somebody, whatever the playbook says. */
    private function decides(PlanDraft $draft): string
    {
        $decides = $draft->understood['decides'] ?? 'none';

        return $decides === 'none' && ChiefPlanner::risk($draft->steps) !== 'routine' ? 'person' : $decides;
    }

    /** What a project is about, by the version that counts. */
    private function isAbout(WorkforceProject $project, PlanDraft $draft): void
    {
        $said = $draft->understood;
        $request = $said['request'] ?? $project->request;
        $key = self::key((int) $project->asked_by, $request, $draft);
        // The same words asked for again lead here, unless another project stands under them already.
        $isTaken = WorkforceProject::query()->where(['office_id' => $project->office_id, 'dedupe_key' => $key])->whereKeyNot($project->id)->exists();
        $project->fill([
            'title' => $said['title'] ?? $project->title, 'request' => $request, 'playbook_key' => $said['playbook'], 'decides' => $this->decides($draft), 'risk' => ChiefPlanner::risk($draft->steps),
            'dedupe_key' => $isTaken ? null : $key,
        ]);
    }

    private static function title(PlanDraft $draft, string $request, ?string $named = null): string
    {
        return mb_substr(trim((string) ($named ?? $draft->understood['purpose'][$draft->understood['language']] ?? $request)), 0, 200);
    }

    /** A version keeps the words it was made of: they become those of the project with the yes to it. */
    private static function named(PlanDraft $draft, string $request, string $title): PlanDraft
    {
        return $draft->with(['understood' => ['request' => trim($request), 'title' => $title] + $draft->understood]);
    }

    /** What is said now over what was said before. Who does a step, and each thing a step asked for, are kept one by one. */
    private static function over(array $known, array $before): array
    {
        $fields = $before['fields'] ?? [];

        foreach ($known['fields'] ?? [] as $step => $said) {
            $fields[$step] = $said + ($fields[$step] ?? []);
        }

        return array_filter(['fields' => $fields, 'who' => ($known['who'] ?? []) + ($before['who'] ?? [])]) + $known + $before;
    }

    /** By which the same request is known again: who asked, the words, what they are about and the days. */
    private static function key(int $asker, string $request, PlanDraft $draft): string
    {
        [$said, $words] = [$draft->understood, mb_strtolower(Folded::text(trim(preg_replace('/\s+/u', ' ', $request) ?? $request)))];
        $inputs = $said['inputs'] ?? [];
        ksort($inputs);
        // The last 90 days are the same question tomorrow. Last month is another one next month.
        $period = $said['period'] ?? null;
        $time = $period === null ? null : [$period['range'] ?? null, preg_match('/^last_\d+_days$/D', $period['range'] ?? '') === 1 ? null : ($said['days']['from'] ?? null), isset($period['range']) ? null : $period['to']];

        return hash('sha256', json_encode([$asker, $words, $said['playbook'] ?? null, $inputs, $time], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}

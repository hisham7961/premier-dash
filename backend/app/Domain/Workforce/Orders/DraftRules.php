<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Playbooks;
use App\Domain\Workforce\Contracts\Projects;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Work\Methods;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** Whether a draft can be given as it is, by whoever asks, in this office. It writes nothing. */
final readonly class DraftRules
{
    /** Work that ends with the word of the person it was asked of, and with nothing somebody else makes. */
    private const ENDS_WITH_A_PERSON = [...Task::CLOSES_WITH_ITS_SUBJECT];

    public function __construct(
        private Capabilities $capabilities,
        private SkillCatalogue $skills,
        private Playbooks $playbooks,
        private Projects $projects,
        private WorkforceSwitch $switch,
        private EntityClock $clock,
    ) {}

    /**
     * Whether this giver may give this away at all. An employee gives within the work it does itself.
     */
    public function mayGive(OrderDraft $draft, ActingFor $by): Verdict
    {
        if (! $by->isAnEmployee()) {
            // Whoever has an assistant gives it work without giving work to anybody else.
            $isTheirAssistant = $draft->to?->employee?->isPersonal() === true && (int) $draft->to->employee->employee?->for_user_id === (int) $by->user->id && $draft->parent === null;

            return OfficesInReach::holdsFor($by->user, $isTheirAssistant ? Permissions::WORKFORCE_USE_AI : Permissions::WORKFORCE_ASSIGN, $by->office) ? Verdict::allowed() : Verdict::refused('not_yours_to_give');
        }

        if ($by->order === null ? $draft->cameFrom === null : $draft->parent?->id !== $by->order->id) {
            return Verdict::refused('an_employee_gives_within_its_own_work');
        }

        $isTheirOwn = $draft->to?->employee !== null && (int) $draft->to->employee->id === (int) $by->deployment->id;

        return $this->capabilities->of($by, $isTheirOwn ? 'open_task' : 'hand_over');
    }

    /** Whether this one may hand work on. Of a person the address asks, by `OrderRights`. */
    public function mayHandOn(ActingFor $by): Verdict
    {
        return $by->isAnEmployee() ? $this->capabilities->of($by, 'hand_over') : Verdict::allowed();
    }

    /**
     * Who would have it: the one that is named, or whoever leads the department it is given to.
     *
     * @return array{0: Assignee|null, 1: list<string>}
     */
    public function holder(OrderDraft $draft, WorkforceOffice $office): array
    {
        if ($draft->department === null) {
            return [$draft->to, []];
        }

        $department = WorkforceDepartment::query()->where('office_id', $office->id)->whereNull('archived_at')->find($draft->department);

        if ($department === null) {
            return [null, ['department_not_found']];
        }

        if ($draft->to !== null) {
            return [$draft->to, []];
        }

        $lead = $department->lead_deployment_id === null ? null : WorkforceDeployment::query()->find($department->lead_deployment_id);

        return $lead === null ? [null, $draft->begins ? ['the_department_has_nobody_to_give_it_to'] : []] : [Assignee::employee($lead), []];
    }

    /**
     * What keeps somebody from having work in this office.
     *
     * @param  list<string>  $needs  the permissions its reader has to hold beside the door
     * @return list<string>
     */
    public function keepsFrom(?Assignee $to, WorkforceOffice $office, array $needs = []): array
    {
        $employee = $to?->employee;

        return match (true) {
            $to === null => [],
            $employee === null => OfficesInReach::whyNot($to->person, (int) $office->id) === null
                && ($to->person->actsAsOwner() || array_diff($needs, OfficesInReach::heldAt($to->person, (int) $office->id)) === []) ? [] : ['this_person_cannot_have_it'],
            (int) $employee->office_id !== (int) $office->id => ['the_employee_works_in_another_office'],
            ! $employee->isAtWork() || $employee->version_id === null => [OrderStanding::NOT_AT_WORK],
            default => [],
        };
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<string>} what follows for the order, and what is wrong
     */
    public function read(OrderDraft $draft, ActingFor $by, ?Assignee $to): array
    {
        $office = $by->office;
        $version = $to?->employee?->version;
        [$limits, $overLimits] = OrderLimits::within($draft->limits, $version, $draft->parent);
        [$due, $wrongDays] = $this->days($draft->dueOn, $draft->lookOn, $office);
        $responsible = OrderStanding::person($draft->responsible ?? $to?->employee?->responsible_user_id ?? $draft->parent?->responsible_user_id ?? (int) $by->user->id, $office);
        [$reviewer, $wrongReviewer] = $this->reviewer($draft->risk, $draft->reviewer, $by->isAnEmployee() ? Assignee::employee($by->deployment) : Assignee::person($by->user), $to, $office);

        return [
            ['limits' => $limits, ...$due, 'responsible_user_id' => $responsible?->id, 'reviewer_user_id' => $reviewer?->person?->id, 'reviewer_deployment_id' => $reviewer?->employee?->id],
            [
                ...$this->words($draft), ...$this->content($draft->input, $draft->expects, $draft->sources),
                ...$overLimits, ...$wrongDays, ...$wrongReviewer,
                ...array_keys(array_filter([
                    'the_office_rests' => ! $this->switch->worksFor($office),
                    'responsible_person_not_found' => $responsible === null,
                    'project_not_found' => $draft->project !== null && ! $this->projects->takesWork($draft->project, $office),
                    'meeting_not_found' => $draft->meeting !== null && ! WorkforceMeeting::query()->where('office_id', $office->id)->whereKey($draft->meeting)->exists(),
                    'it_is_somebody_elses_assistant' => $to?->employee?->isPersonal() === true && (int) $to->employee->employee?->for_user_id !== (int) $by->user->id,
                    'nobody_has_it' => $to === null && $draft->begins,
                    'needs_more_than_you_have' => array_diff($draft->needs, OfficesInReach::heldAt($by->user, (int) $office->id)) !== [] && ! $by->user->actsAsOwner(),
                    'needs_what_is_no_permission' => array_diff($draft->needs, Permissions::all()) !== [],
                ])),
                ...$this->keepsFrom($to, $office, $draft->needs), ...$this->tools($draft, $version), ...$this->place($draft, $by, $to), ...$this->task($draft, $by),
            ],
        ];
    }

    /** @return list<string> */
    private function words(OrderDraft $draft): array
    {
        return array_keys(array_filter([
            'say_what_is_to_be_done' => $draft->task === null && (trim($draft->title) === '' || mb_strlen($draft->title) > 255),
            'say_what_it_is_for' => trim($draft->purpose) === '' || mb_strlen($draft->purpose) > 2000,
            'kind_not_known' => ! in_array($draft->kind, WorkforceOrder::KINDS, true),
            'priority_not_known' => ! in_array($draft->priority, WorkforceOrder::PRIORITIES, true),
            'risk_not_known' => ! in_array($draft->risk, WorkforceOrder::RISKS, true),
            'say_where_it_came_from' => in_array($draft->kind, ['scheduled', 'event'], true) !== ($draft->cameFrom !== null) || ($draft->cameFrom === null) !== ($draft->cameFromId === null),
        ]));
    }

    /** @return list<string> */
    public function content(array $input, array $expects, array $sources): array
    {
        $result = $expects['result'] ?? null;

        return array_keys(array_filter([
            'input_has_an_unknown_part' => array_diff(array_keys($input), OrderDraft::INPUT) !== [],
            'method_is_not_there' => isset($input['method']) && ! (is_string($input['method']) && isset(Methods::all()[$input['method']])),
            'input_is_too_large' => strlen((string) json_encode([$input, $expects], JSON_UNESCAPED_UNICODE)) > (int) config('premier.workforce.orders.input_bytes'),
            'say_what_is_to_come_out' => ! is_string($result) || trim($result) === '' || mb_strlen($result) > 1000,
            'result_has_an_unknown_part' => array_diff(array_keys($expects), OrderDraft::EXPECTS) !== [] || ! in_array($expects['form'] ?? 'answer', OrderDraft::FORMS, true),
            'sources_are_not_readable' => count($sources) > (int) config('premier.workforce.orders.sources') || ! array_is_list($sources)
                || array_any($sources, static fn (mixed $one): bool => ! is_array($one) || ! is_string($one['type'] ?? null) || ! (is_int($one['id'] ?? null) || is_string($one['id'] ?? null)) || array_diff(array_keys($one), ['type', 'id', 'version']) !== []),
        ]));
    }

    /**
     * A day is a day where the company is. It ends where the next one begins there.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public function days(?string $dueOn, ?string $lookOn, WorkforceOffice $office): array
    {
        $company = $office->isOfAGroup() ? null : $office->legalEntity;
        $zone = $company === null ? BusinessTime::zone() : $this->clock->zoneOf($company)['zone'];
        $today = CarbonImmutable::now($zone)->toDateString();
        $isADay = static fn (string $day): bool => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $of) === 1 && checkdate((int) $of[2], (int) $of[3], (int) $of[1]);
        $problems = array_keys(array_filter([
            'due_is_no_day' => $dueOn !== null && ! $isADay($dueOn),
            'due_is_over' => $dueOn !== null && $isADay($dueOn) && $dueOn < $today,
            'look_on_is_no_day' => $lookOn !== null && (! $isADay($lookOn) || $lookOn < $today),
        ]));

        return [$problems !== [] ? [] : [
            'due_on' => $dueOn, 'due_zone' => $dueOn === null ? null : $zone,
            'due_at' => $dueOn === null ? null : CarbonImmutable::parse($dueOn, $zone)->addDay()->startOfDay()->utc(),
            'look_on' => $lookOn,
        ], $problems];
    }

    /**
     * Who reviews work that goes to somebody else: whoever is named now, whoever reviewed it so far, or whoever reviews
     * the new holder where the risk asks for a review.
     *
     * @return array{0: Assignee|null, 1: list<string>}
     */
    public function reviewerOf(WorkforceOrder $order, ?Assignee $named, ?Assignee $to, WorkforceOffice $office): array
    {
        $person = User::query()->find($order->reviewer_user_id);
        $employee = $order->reviewer_deployment_id === null ? null : WorkforceDeployment::query()->find($order->reviewer_deployment_id);
        $sofar = match (true) {
            $person !== null => Assignee::person($person),
            $employee !== null => Assignee::employee($employee),
            default => null,
        };
        $asker = self::askerOf($order);
        $judged = $this->reviewer($order->risk, $named ?? $sofar, $asker, $to, $office);

        if ($judged[1] === [] || $named !== null || $sofar === null) {
            return $judged;
        }

        $theirs = $this->reviewer($order->risk, null, $asker, $to, $office);

        return $theirs[0] !== null && $theirs[1] === [] ? $theirs : $judged;
    }

    /**
     * Who reviews work that is given another aim, as if it were given now.
     *
     * @return array{0: Assignee|null, 1: list<string>}
     */
    public function reviewerAnew(WorkforceOrder $order, string $risk, ?Assignee $named, WorkforceOffice $office): array
    {
        return $this->reviewer($risk, $named, self::askerOf($order), $order->deployment === null ? null : Assignee::employee($order->deployment), $office);
    }

    private static function askerOf(WorkforceOrder $order): ?Assignee
    {
        $asked = $order->asked_by_deployment_id === null ? null : WorkforceDeployment::query()->find($order->asked_by_deployment_id);

        return match (true) {
            $asked !== null => Assignee::employee($asked),
            $order->asker !== null => Assignee::person($order->asker),
            default => null,
        };
    }

    /**
     * Whoever looks at a result neither made it nor asked for it.
     *
     * @return array{0: Assignee|null, 1: list<string>}
     */
    private function reviewer(string $risk, ?Assignee $chosen, ?Assignee $asker, ?Assignee $to, WorkforceOffice $office): array
    {
        $worker = $to?->employee;
        $asks = $risk === 'sensitive' ? 'person' : ($worker?->version?->terms['review'][$risk] ?? 'none');
        $theirs = $worker === null ? null : match (true) {
            $worker->reviewer_user_id !== null => ($person = OrderStanding::person((int) $worker->reviewer_user_id, $office)) === null ? null : Assignee::person($person),
            $worker->reviewer_deployment_id !== null => ($other = WorkforceDeployment::query()->find($worker->reviewer_deployment_id)) === null ? null : Assignee::employee($other),
            default => null,
        };

        return self::judge($chosen ?? ($asks === 'none' ? null : $theirs), $asks, $chosen !== null, $asker, $to, $office);
    }

    /** @return array{0: Assignee|null, 1: list<string>} */
    private static function judge(?Assignee $reviewer, string $asks, bool $isNamed, ?Assignee $asker, ?Assignee $to, WorkforceOffice $office): array
    {
        $problems = array_keys(array_filter([
            'the_reviewer_did_the_work' => $reviewer !== null && $to !== null && self::same($reviewer, $to),
            'the_reviewer_asked_for_it' => $reviewer !== null && $asker !== null && self::same($reviewer, $asker),
            'the_reviewer_cannot_review' => $reviewer?->person !== null && ! OfficesInReach::holdsFor($reviewer->person, Permissions::WORKFORCE_REVIEW, $office)
                || $reviewer?->employee !== null && ((int) $reviewer->employee->office_id !== (int) $office->id || ! $reviewer->employee->isAtWork()),
            // What a person did with their own hands is looked at by a person: it has no result an employee could check.
            'name_a_person_to_review_it' => $reviewer?->person === null && (in_array($asks, ['person', 'qualified'], true) || ($to?->person !== null && $reviewer !== null)),
        ]));

        // One that only stands with the employee and does not fit is left out where the risk asks for none.
        return $problems !== [] && ! $isNamed && ! in_array($asks, ['person', 'qualified'], true) ? [null, []] : [$reviewer, $problems];
    }

    private static function same(Assignee $one, Assignee $other): bool
    {
        return $one->person !== null ? $one->person->id === $other->person?->id : $one->employee?->id === $other->employee?->id;
    }

    /** @return list<string> */
    private function tools(OrderDraft $draft, ?WorkforceDeploymentVersion $version): array
    {
        $has = array_column($version?->terms['skills'] ?? [], 'key');

        return array_keys(array_filter([
            'skill_is_not_there' => $draft->skill !== null && $this->skills->get($draft->skill) === null,
            'the_employee_has_not_this_skill' => $draft->skill !== null && $version !== null && ! in_array($draft->skill, $has, true),
            'way_of_work_is_not_there' => $draft->playbook !== null && $this->playbooks->get($draft->playbook) === null,
        ]));
    }

    /** @return list<string> where it stands under another: how deep, how many, and that it is not handed back */
    private function place(OrderDraft $draft, ActingFor $by, ?Assignee $to): array
    {
        $parent = $draft->parent;

        if ($parent === null) {
            return [];
        }

        if ((int) $parent->office_id !== (int) $by->office->id) {
            return ['order_not_found'];
        }

        $isTheirOwn = $by->isAnEmployee() && $to?->employee !== null && (int) $to->employee->id === (int) $by->deployment->id;
        $deepest = min(array_filter([config('premier.workforce.ceilings.depth'), $parent->version?->terms['limits']['depth'] ?? null], is_numeric(...)));

        return array_keys(array_filter([
            'its_whole_is_finished' => $parent->stage->isSettled(),
            'too_many_steps_down' => $parent->depth + 1 > (int) $deepest,
            'handed_back_to_where_it_came_from' => $to !== null && OrderGraph::handsBack($parent, $to, $isTheirOwn),
        ]));
    }

    /** @return list<string> whether work that stands on the board already can be given like this */
    private function task(OrderDraft $draft, ActingFor $by): array
    {
        $task = $draft->task;

        if ($task === null) {
            return [];
        }

        // Whoever may give work here gives away what is of another center only where that center lets them.
        return array_keys(array_filter([
            'this_work_is_not_there' => WorkIsAbout::to($by->user)->isClosed($task),
            'not_yours_to_give' => ! WorkHolder::mayHandOn($by->user, (string) $task->kind),
            'this_work_is_finished' => $task->isSettled(),
            'this_work_ends_with_a_persons_word' => in_array($task->kind, self::ENDS_WITH_A_PERSON, true),
            // Work of one company is given in the office of that company. A group has its own.
            'this_work_is_of_another_office' => $by->office->isOfAGroup() || (int) $task->legal_entity_id !== (int) $by->office->legal_entity_id,
        ]));
    }

    /** @return list<string> whether one more fits: in the office, and under the work it is a part of */
    public function room(WorkforceOffice $office, ?WorkforceOrder $parent): array
    {
        $open = DB::table('workforce_orders')->where('office_id', $office->id)->whereNotIn('stage', Stage::settled())->count();
        // A plan has its own limit of steps, and what a former version of it finished or laid off takes no room from the next.
        $parts = $parent === null ? 0 : WorkforceOrder::query()->where('parent_id', $parent->id)->where(static fn (Builder $any): Builder => $any
            ->whereNotExists(static fn (QueryBuilder $step): QueryBuilder => $step->selectRaw('1')->from('workforce_plan_steps')->whereColumn('workforce_plan_steps.order_id', 'workforce_orders.id'))
            ->orWhere(static fn (Builder $goesOn): Builder => $goesOn->whereNotIn('stage', Stage::settled())->whereNot(static fn (Builder $ends): Builder => $ends->where('stage', Stage::Stopping)->where('stage_reason', 'to_cancel'))))->count();

        return array_keys(array_filter([
            'too_much_is_open' => $open >= (int) config('premier.workforce.orders.open'),
            'too_many_parts' => $parent !== null && $parts >= (int) ($parent->limits['children'] ?? config('premier.workforce.ceilings.children')),
        ]));
    }
}
